<?php
declare(strict_types=1);
namespace Corevia\Auth;

use Corevia\Core\{ApplicationFiles, Corevia};
use Corevia\Http\{Request, Response, View, TrustedHtml};

/** Per-application catalog built from explicit resource declarations; never writes schema or grants. */
final readonly class AdminResources
{
    public const ICONS = [
        'table' => 'M3 3h18v18H3z M3 9h18 M9 9v12',
        'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8',
        'briefcase' => 'M3 7h18v14H3z M8 7V3h8v4 M3 12h18 M10 12v3h4v-3',
        'box' => 'M3 7l9-4 9 4v10l-9 4-9-4z M3 7l9 4 9-4 M12 11v10',
        'folder' => 'M3 6h7l2 3h9v12H3z',
        'chart' => 'M4 19h16 M6 15V9 M12 15V5 M18 15v-4',
        'file' => 'M5 3h10l4 4v14H5z M14 3v5h5 M8 12h8 M8 16h8'
    ];

    public function __construct(private Corevia $app, public array $entries) {}

    public static function metadata(array $value): array
    {
        if (
            array_diff(array_keys($value), ['key', 'path', 'label', 'icon', 'order', 'group']) ||
            !is_string($value['key'] ?? null) ||
            !preg_match('/^[a-z][a-z0-9_.-]{0,127}$/D', $value['key']) ||
            !is_string($value['path'] ?? null) ||
            !preg_match('/^[a-z][a-z0-9_-]{0,79}$/D', $value['path']) ||
            in_array(
                $value['path'],
                [
                    'api',
                    'users',
                    'roles',
                    'permissions',
                    'settings',
                    'audit',
                    'profile',
                    'login',
                    'logout',
                    'branding',
                    'assets'
                ],
                true
            ) ||
            !is_string($value['icon'] ?? null) ||
            !isset(self::ICONS[$value['icon']]) ||
            !is_int($value['order'] ?? null) ||
            abs($value['order']) > 1000
        ) {
            throw new \InvalidArgumentException(
                'Use a unique admin resource key/path, a listed menu icon and menu order -1000..1000. Built-in admin paths are reserved.'
            );
        }
        foreach (['label' => 100, 'group' => 80] as $key => $max) {
            if (
                !is_string($value[$key] ?? null) ||
                trim($value[$key]) === '' ||
                strlen($value[$key]) > $max ||
                preg_match('//u', $value[$key]) !== 1 ||
                preg_match('/[\x00-\x1f\x7f]/', $value[$key])
            ) {
                throw new \InvalidArgumentException(
                    'Admin menu labels/groups must be bounded, nonempty UTF-8 text without control characters.'
                );
            }
        }
        return $value;
    }

    public static function permission(array $entry, string $action): string
    {
        if (!in_array($action, ['view', 'create', 'update', 'delete'], true)) {
            throw new \InvalidArgumentException('Unknown admin resource action.');
        }
        return 'admin.resources.' . $entry['key'] . '.' . $action;
    }

    public static function configure(Corevia $app): void
    {
        $manifest = ApplicationFiles::manifest($app->basePath);
        $entries = [];
        $paths = [];
        $adminDeclared = false;
        foreach ($manifest['routes'] as $reference) {
            $definition = ApplicationFiles::json(
                ApplicationFiles::path($app->basePath, $reference['file'], true),
                131072
            );
            if (($definition['kind'] ?? null) === 'admin') {
                $adminDeclared = true;
            }
            $owner = $reference['module'] ?? null;
            if ($owner !== null) {
                $module =
                    $manifest['modules'][$owner] ??
                    throw new \LogicException('Unknown resource owner.');
                if (($app->registry->health()[$module['id']]['status'] ?? null) !== 'healthy') {
                    continue;
                }
            }
            if (!isset($definition['admin'])) {
                continue;
            }
            $entry = self::metadata($definition['admin']);
            if (
                ($definition['kind'] ?? null) !== 'resource' ||
                !is_bool($definition['api'] ?? null) ||
                ($definition['path'] ?? null) !== '/' . $entry['path'] ||
                ($definition['prefix'] ?? null) !==
                    ($definition['api'] ?? false ? '/admin/api' : '/admin')
            ) {
                throw new \LogicException(
                    'Admin resources require canonical /admin and /admin/api resource routes.'
                );
            }
            if (isset($paths[$entry['path']]) && $paths[$entry['path']] !== $entry['key']) {
                throw new \LogicException('Duplicate admin resource path.');
            }
            $paths[$entry['path']] = $entry['key'];
            if (isset($entries[$entry['key']]) && $entries[$entry['key']] !== $entry) {
                throw new \LogicException('Conflicting admin resource menu declarations.');
            }
            $entries[$entry['key']] = $entry;
        }
        if ($entries !== [] && !$app->container->has(AdminRepository::class)) {
            if (!$adminDeclared) {
                throw new \LogicException(
                    'Admin resources require an installed, enabled admin panel. Run php corevia admin:status and admin:install.'
                );
            }
            $entries = [];
        }
        $catalog = new self($app, $entries);
        $app->container->set(self::class, $catalog);
        if ($app->container->has(AdminRepository::class)) {
            $permissions = [];
            foreach ($entries as $entry) {
                foreach (['view', 'create', 'update', 'delete'] as $action) {
                    $permissions[] = self::permission($entry, $action);
                }
            }
            $app->container->get(AdminRepository::class)->registerResourcePermissions($permissions);
        }
    }

    public function allows(
        Request $request,
        array $entry,
        string $action,
        ?ResourceIdentity $record = null,
        bool $owned = false
    ): bool {
        if (!isset($this->entries[$entry['key']]) || $this->entries[$entry['key']] !== $entry) {
            return false;
        }
        $context = $request->attributes['auth'] ?? null;
        if (!($context instanceof AuthContext) || $context->user === null) {
            return false;
        }
        $data = $this->app->container->get(AdminRepository::class);
        $member = $data->member($context->user['id']);
        if ($member === null || !$member['active']) {
            return false;
        }
        $permission = self::permission($entry, $action);
        $roles = $data->roles();
        $granted = false;
        foreach ($member['roles'] as $role) {
            if (in_array($permission, $roles[$role] ?? [], true)) {
                $granted = true;
                break;
            }
        }
        return $granted &&
            $this->app->container->get(Gate::class)->allows($context, $permission, $record, $owned);
    }

    public function menu(Request $request): string
    {
        $entries = array_values(
            array_filter($this->entries, fn($entry) => $this->allows($request, $entry, 'view'))
        );
        usort(
            $entries,
            static fn($a, $b) => [$a['order'], $a['group'], $a['label'], $a['key']] <=> [
                $b['order'],
                $b['group'],
                $b['label'],
                $b['key']
            ]
        );
        if ($entries === []) {
            return '';
        }
        $groups = [];
        foreach ($entries as $entry) {
            $groups[$entry['group']][] = $entry;
        }
        $html = '<div class="admin-resource-menu" data-admin-resource-menu>';
        foreach ($groups as $group => $items) {
            $html .= '<p class="nav-caption">' . View::escape($group) . '</p>';
            foreach ($items as $entry) {
                $url = '/admin/' . $entry['path'];
                $active = $request->path === $url || str_starts_with($request->path, $url . '/');
                $html .=
                    '<a href="' .
                    View::escape($url) .
                    '"' .
                    ($active ? ' aria-current="page"' : '') .
                    '><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="' .
                    self::ICONS[$entry['icon']] .
                    '"/></svg><span>' .
                    View::escape($entry['label']) .
                    '</span></a>';
            }
        }
        return $html . '</div>';
    }

    /** Stock pre-integration layouts get the same slot without rewriting their PHP. */
    public static function injectMenu(string $html, string $menu): string
    {
        if ($menu === '' || str_contains($html, 'data-admin-resource-menu')) {
            return $html;
        }
        return preg_replace_callback(
            '~<div\b[^>]*\bclass=(["\'])[^"\']*\badmin-nav-links\b[^"\']*\1[^>]*>~i',
            static fn($m) => $m[0] . $menu,
            $html,
            1
        ) ?? $html;
    }

    public function page(Request $request, string $page, array $values, int $status): Response
    {
        $entry = $request->attributes['admin_resource'];
        $allowed = [];
        foreach (['view', 'create', 'update', 'delete'] as $action) {
            $allowed[$action] = $this->allows($request, $entry, $action);
        }
        $view = is_file(
            ApplicationFiles::path($this->app->basePath, 'resources/views/admin/resource.php')
        )
            ? $this->app->container->get(View::class)
            : new View(dirname(__DIR__) . '/resources/views');
        $content = $view->render('admin.resource', [
            'resource_page' => $page,
            'entry' => $entry,
            'allowed' => $allowed,
            'query' => $request->attributes['query'] ?? [],
            'auth' => $request->attributes['auth'] ?? null,
            'settings' => $this->app->container->get(AdminRepository::class)->settings(),
            ...$values
        ]);
        return $this->app->container
            ->get(AdminPanel::class)
            ->resourcePage($request, $entry['label'], $content, $status);
    }
}
