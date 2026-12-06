<?php
declare(strict_types=1);
namespace Corevia\Cli;
use Corevia\Auth\AdminResources;
use Corevia\Core\ApplicationFiles;

/** Only declarative route/menu metadata is updated when integrating an existing resource. */
final readonly class AdminCrudRegistration
{
    public function __construct(
        private string $base,
        private ScaffoldGenerator $generator,
        private array $scope,
        private string $model,
        private string $slug
    ) {}

    public static function installed(string $base, array $options): void
    {
        $status = (new AdminInstaller($base))->status();
        if (!$status['installed'] || ($status['missing_files'] ?? []) !== []) {
            throw new \LogicException(
                'Admin CRUD requires a complete admin installation. Run php corevia admin:status, then php corevia admin:install with private administrator credentials.'
            );
        }
        $manifest = ApplicationFiles::manifest($base);
        $owner = $manifest['routes']['admin']['module'] ?? null;
        if ($owner !== null && ($manifest['modules'][$owner]['enabled'] ?? true) !== true) {
            throw new \LogicException(
                'The installed admin module is disabled. Enable its existing declaration in config/scaffolds.json before generating admin CRUD.'
            );
        }
        $profile = getenv('COREVIA_PROFILE');
        if (
            $profile &&
            !in_array('http', \Corevia\Core\RuntimeProfile::featuresFor($profile), true)
        ) {
            throw new \LogicException(
                'Admin CRUD requires an HTTP-capable web/api/full runtime profile.'
            );
        }
        foreach (['stack', 'layout', 'prefix', 'no-views', 'no-routes'] as $key) {
            if (isset($options[$key])) {
                throw new \InvalidArgumentException(
                    '--admin inherits the installed layout/stack and mounts web/API routes. Remove --' .
                        $key .
                        '.'
                );
            }
        }
    }

    public function stage(array $options, bool $existing): array
    {
        $key =
            ($this->scope['module'] === null ? '' : strtolower($this->scope['module']) . '.') .
            $this->slug;
        $controller = $this->scope['namespace'] . '\\Controllers\\' . $this->model . 'Controller';
        if ($existing) {
            foreach (
                [
                    'Models/' . $this->model,
                    'Controllers/' . $this->model . 'Controller',
                    'Requests/Store' . $this->model . 'Request'
                ]
                as $part
            ) {
                ApplicationFiles::path(
                    $this->base,
                    $this->scope['directory'] . '/' . $part . '.php',
                    true
                );
            }
        }
        $manifest = $this->generator->declarations();
        $prior = null;
        foreach (['admin.' . $key, 'admin.api.' . $key] as $name) {
            if (!isset($manifest['routes'][$name])) {
                continue;
            }
            $ref = $manifest['routes'][$name];
            if (($ref['file'] ?? null) !== 'routes/generated/' . $name . '.json') {
                throw new \LogicException(
                    'Safe admin regeneration only updates its own canonical JSON declarations; custom paths and PHP are never overwritten.'
                );
            }
            if (($ref['module'] ?? null) !== $this->scope['module']) {
                throw new \LogicException('An admin route declaration belongs to another owner.');
            }
            $definition = ApplicationFiles::json(
                ApplicationFiles::path($this->base, $ref['file'], true)
            );
            $entry = AdminResources::metadata($definition['admin'] ?? []);
            $original =
                $manifest['routes'][($definition['api'] ?? false ? 'api.' : '') . $key] ?? null;
            $expectedController =
                $original === null
                    ? $controller
                    : ApplicationFiles::json(
                            ApplicationFiles::path($this->base, $original['file'], true)
                        )['controller'] ?? $controller;
            if (
                $entry['key'] !== $key ||
                ($definition['kind'] ?? null) !== 'resource' ||
                ($definition['controller'] ?? null) !== $expectedController ||
                ($definition['path'] ?? null) !== '/' . $entry['path'] ||
                ($definition['prefix'] ?? null) !==
                    ($definition['api'] ?? false ? '/admin/api' : '/admin')
            ) {
                throw new \LogicException(
                    'Refusing to replace customized admin route behavior. Review the existing declaration.'
                );
            }
            if ($prior !== null && $entry !== $prior) {
                throw new \LogicException('Admin web/API menu declarations disagree.');
            }
            $prior = $entry;
        }
        $order = isset($options['menu-order'])
            ? filter_var($options['menu-order'], FILTER_VALIDATE_INT)
            : $prior['order'] ?? 0;
        $entry = AdminResources::metadata([
            'key' => $key,
            'path' => $options['admin-path'] ?? ($prior['path'] ?? $this->slug),
            'label' =>
                $options['menu-label'] ??
                ($prior['label'] ?? ucwords(str_replace('_', ' ', $this->slug))),
            'icon' => $options['menu-icon'] ?? ($prior['icon'] ?? 'table'),
            'order' => $order,
            'group' => $options['menu-group'] ?? ($prior['group'] ?? 'Resources')
        ]);
        if ($prior !== null && $entry['path'] !== $prior['path']) {
            throw new \LogicException(
                'Safe regeneration cannot change an existing admin resource URL. Review routes explicitly.'
            );
        }
        foreach ($manifest['routes'] as $name => $ref) {
            if (in_array($name, ['admin.' . $key, 'admin.api.' . $key], true)) {
                continue;
            }
            $definition = ApplicationFiles::json(
                ApplicationFiles::path($this->base, $ref['file'], true)
            );
            $base =
                rtrim($definition['prefix'] ?? '', '/') .
                '/' .
                trim($definition['path'] ?? '', '/');
            if (
                in_array($base, ['/admin/' . $entry['path'], '/admin/api/' . $entry['path']], true)
            ) {
                throw new \LogicException(
                    'Admin resource URL is already registered. Choose a unique --admin-path.'
                );
            }
        }
        foreach ([false, true] as $api) {
            $name = ($api ? 'admin.api.' : 'admin.') . $key;
            $legacy = $manifest['routes'][($api ? 'api.' : '') . $key] ?? null;
            $middleware = [];
            $selectedController = $controller;
            if ($existing && $legacy !== null) {
                $source = ApplicationFiles::json(
                    ApplicationFiles::path($this->base, $legacy['file'], true)
                );
                if (
                    ($source['kind'] ?? null) !== 'resource' ||
                    (($source['api'] ?? false) === true) !== $api
                ) {
                    throw new \LogicException(
                        'The original resource route is customized; review its source declaration before admin integration.'
                    );
                }
                $selectedController = $source['controller'] ?? $controller;
                ApplicationFiles::applicationClass($this->base, $selectedController);
                $middleware = $source['middleware'] ?? [];
            }
            if (isset($manifest['routes'][$name])) {
                $ref = $manifest['routes'][$name];
                $definition = ApplicationFiles::json(
                    ApplicationFiles::path($this->base, $ref['file'], true)
                );
                $definition['admin'] = $entry;
                $this->generator->changes()->json($ref['file'], $definition);
            } else {
                $file = 'routes/generated/' . $name . '.json';
                $this->generator->changes()->create(
                    $file,
                    json_encode(
                        [
                            'kind' => 'resource',
                            'path' => '/' . $entry['path'],
                            'prefix' => $api ? '/admin/api' : '/admin',
                            'name' => $name,
                            'controller' => $selectedController,
                            'model' => $this->scope['namespace'] . '\\Models\\' . $this->model,
                            'api' => $api,
                            'middleware' => $middleware,
                            'admin' => $entry
                        ],
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
                    ) . "\n"
                );
                $this->generator->declare('routes', $name, [
                    'file' => $file,
                    'module' => $this->scope['module']
                ]);
            }
        }
        return $entry;
    }
}
