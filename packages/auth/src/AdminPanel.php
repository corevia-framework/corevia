<?php

declare(strict_types=1);

namespace Corevia\Auth;

use Corevia\Core\{ApplicationFiles, Corevia};
use Corevia\Http\{ApiResponse, Request, Response, ResourceFlash, Router, View};
use Corevia\Persistence\{DataValidation, SqlConnection};

/** Shared implementation behind an application-owned admin controller and views. */
class AdminPanel
{
    public function __construct(
        protected readonly Corevia $app,
        protected readonly AdminRepository $data,
        protected readonly IdentityStore $store,
        protected readonly AuthService $auth
    ) {}

    public static function services(Corevia $app, array $definition): void
    {
        if ($app->container->has(AdminRepository::class)) {
            return;
        }
        $db = AdminConnections::open($app->basePath, $definition);
        $repository = $definition['repository'] ?? AdminRepository::class;
        if ($repository !== AdminRepository::class) {
            ApplicationFiles::applicationClass($app->basePath, $repository);
        }
        $data = new $repository($db);
        if (!($data instanceof AdminRepository)) {
            throw new \LogicException('Admin data model must extend AdminRepository.');
        }
        $app->container->set(AdminRepository::class, $data);
        if (!$app->container->has(AuthService::class)) {
            if (is_file($app->basePath . '/config/auth.php')) {
                $settings = \Corevia\Core\ConfigRepository::applicationFile(
                    $app->basePath,
                    'auth.php'
                );
                $manager = $app->container->has(\Corevia\Persistence\DatabaseManager::class)
                    ? $app->container->get(\Corevia\Persistence\DatabaseManager::class)
                    : new \Corevia\Persistence\DatabaseManager($app->config->get('database', []));
                $store = AuthStores::configured($settings, $manager);
                $mfa =
                    $settings['mfa'] ?? false
                        ? new MfaService($store, SecretBox::fromFile($settings['key_file']))
                        : null;
                $auth = new AuthService(
                    $store,
                    $settings['url'],
                    $settings['registration'] ?? false,
                    mfa: $mfa,
                    rememberTtl: $settings['remember_ttl'] ?? 2592000
                );
            } else {
                $authDb = AdminConnections::open($app->basePath, $definition, true);
                $store = new SqlAuthStore($authDb, 'cv_admin_auth');
                $auth = new AuthService(
                    $store,
                    getenv('APP_URL') ?: 'http://localhost:8081',
                    false
                );
            }
            $app->container->set(IdentityStore::class, $store);
            $app->container->set(AuthStore::class, $store);
            $app->container->set(AuthService::class, $auth);
        }
        if (!$app->container->has(IdentityStore::class)) {
            throw new \LogicException('Admin requires an IdentityStore-compatible auth adapter.');
        }
        $roles = $data->roles();
        $settings = is_file($app->basePath . '/config/auth.php')
            ? \Corevia\Core\ConfigRepository::applicationFile($app->basePath, 'auth.php')
            : [];
        foreach ($settings['roles'] ?? [] as $name => $permissions) {
            if (isset($roles[$name]) && $name !== 'superadmin') {
                throw new \LogicException(
                    'Admin role conflicts with an existing application role.'
                );
            }
            $roles[$name] ??= $permissions;
        }
        $app->container->set(
            Gate::class,
            new Gate(
                $app->container->get(IdentityStore::class),
                $roles,
                static fn(): array => $data->roles() + ($settings['roles'] ?? [])
            )
        );
    }

    public static function register(Corevia $app, Router $router, array $definition): void
    {
        self::services($app, $definition);
        $class = ApplicationFiles::applicationClass(
            $app->basePath,
            $definition['controller'] ?? ''
        );
        if (!is_subclass_of($class, self::class)) {
            throw new \InvalidArgumentException('Admin controller must extend AdminPanel.');
        }
        $controller = $app->container->get($class);
        $app->container->set(self::class, $controller);
        $router->get('/admin/branding/logo', [$controller, 'branding']);
        $router->get(
            '/admin/assets/admin.js',
            static fn(): Response => new Response(
                (string) file_get_contents(dirname(__DIR__) . '/resources/admin-workspace.js'),
                200,
                [
                    'Content-Type' => 'text/javascript; charset=utf-8',
                    'X-Content-Type-Options' => 'nosniff'
                ]
            )
        );
        $router->get(
            '/admin/assets/admin.css',
            fn(): Response => new Response($controller->stylesheet(), 200, [
                'Content-Type' => 'text/css; charset=utf-8',
                'X-Content-Type-Options' => 'nosniff'
            ])
        );
        $asset = ApplicationFiles::path($app->basePath, $definition['asset'] ?? '', true);
        $router->get(
            '/admin/assets/framework.css',
            fn(): Response => new Response((string) file_get_contents($asset), 200, [
                'Content-Type' => 'text/css; charset=utf-8',
                'X-Content-Type-Options' => 'nosniff'
            ])
        );
        if ($app->container->has(View::class)) {
            $storage = getenv('COREVIA_STORAGE') ?: $app->basePath . '/storage';
            $secretFile = $storage . '/web-signing.secret';
            if (is_link($storage) || is_link($secretFile) || !is_file($secretFile)) {
                throw new \LogicException(
                    'A private web signing key is required before mounting admin forms.'
                );
            }
            $flash = new ResourceFlash(
                trim((string) file_get_contents($secretFile)),
                str_starts_with($app->container->get(AuthService::class)->origin, 'https://')
            );
            $router->group(
                '/admin',
                static function (Router $routes) use ($controller): void {
                    foreach (
                        [
                            ['GET', '/login', 'login'],
                            ['POST', '/login', 'login'],
                            ['POST', '/logout', 'logout'],
                            ['GET', '', 'dashboard'],
                            ['GET', '/profile', 'profile'],
                            ['POST', '/profile', 'profile'],
                            ['GET', '/users', 'users'],
                            ['GET', '/users/create', 'userForm'],
                            ['POST', '/users', 'saveUser'],
                            ['GET', '/users/{id}/edit', 'userForm'],
                            ['POST', '/users/{id}', 'saveUser'],
                            ['POST', '/users/{id}/delete', 'deleteUser'],
                            ['GET', '/roles', 'roles'],
                            ['POST', '/roles', 'saveRole'],
                            ['POST', '/roles/{id}/delete', 'deleteRole'],
                            ['GET', '/permissions', 'permissions'],
                            ['GET', '/settings', 'settings'],
                            ['POST', '/settings', 'settings'],
                            ['GET', '/audit', 'audit'],
                            ['POST', '/settings/logo', 'logo']
                        ]
                        as [$method, $path, $action]
                    ) {
                        $route = $routes->add($method, $path, [$controller, $action]);
                        $route->owner = 'admin';
                        $route->handlerName = $controller::class . '::' . $action;
                    }
                },
                [new SessionMiddleware($app->container->get(AuthService::class)), $flash]
            );
        }
        $router->resourceApiPrefix('/admin/api');
        $router->group(
            '/admin/api',
            static function (Router $routes) use ($controller): void {
                foreach (
                    [
                        ['GET', '/users', 'users'],
                        ['POST', '/users', 'saveUser'],
                        ['GET', '/users/{id}', 'userForm'],
                        ['PUT', '/users/{id}', 'saveUser'],
                        ['PATCH', '/users/{id}', 'saveUser'],
                        ['DELETE', '/users/{id}', 'deleteUser'],
                        ['GET', '/roles', 'roles'],
                        ['POST', '/roles', 'saveRole'],
                        ['PUT', '/roles/{id}', 'saveRole'],
                        ['DELETE', '/roles/{id}', 'deleteRole'],
                        ['GET', '/permissions', 'permissions'],
                        ['GET', '/settings', 'settings'],
                        ['PATCH', '/settings', 'settings'],
                        ['GET', '/audit', 'audit'],
                        ['POST', '/settings/logo', 'logo']
                    ]
                    as [$method, $path, $action]
                ) {
                    $route = $routes->add($method, $path, [$controller, $action]);
                    $route->owner = 'admin';
                    $route->handlerName = $controller::class . '::' . $action;
                    $route->api = true;
                }
            },
            [new SessionMiddleware($app->container->get(AuthService::class))]
        );
    }

    protected function context(Request $request): AuthContext
    {
        $auth = $request->attributes['auth'] ?? null;
        if (!($auth instanceof AuthContext)) {
            throw new AuthFailure('UNAUTHENTICATED', 'Sign in again.', 401);
        }
        return $auth;
    }

    protected function api(Request $request): bool
    {
        return str_starts_with($request->path, '/admin/api/');
    }

    protected function allow(Request $request, string $permission): AuthContext
    {
        $auth = $this->context($request);
        $member = $auth->user === null ? null : $this->data->member($auth->user['id']);
        if ($member === null || !$member['active']) {
            throw new AuthFailure('FORBIDDEN', 'An active administrator account is required.', 403);
        }
        $granted = false;
        $roles = $this->data->roles();
        foreach ($member['roles'] as $role) {
            if (in_array($permission, $roles[$role] ?? [], true)) {
                $granted = true;
            }
        }
        if (!$granted || !$this->app->container->get(Gate::class)->allows($auth, $permission)) {
            throw new AuthFailure('FORBIDDEN', 'This operation is not authorized.', 403);
        }
        return $auth;
    }

    protected function execute(Request $request, callable $work): Response
    {
        try {
            return $work();
        } catch (DataValidation $error) {
            if ($this->api($request)) {
                return ApiResponse::error('VALIDATION', 'Check these fields.', 422, $error->errors);
            }
            return $this->page(
                $request,
                'Check these fields',
                $this->errors($error->errors) . $this->retryForm($request),
                422
            );
        } catch (AuthFailure $error) {
            if ($this->api($request)) {
                return ApiResponse::error($error->errorCode, $error->getMessage(), $error->status);
            }
            if ($this->context($request)->user === null && $request->path !== '/admin/login') {
                return Response::redirect('/admin/login');
            }
            return $this->page(
                $request,
                'Request unavailable',
                '<p role="alert">' .
                    View::escape($error->getMessage()) .
                    '</p>' .
                    $this->retryForm($request),
                $error->status
            );
        } catch (\JsonException) {
            return ApiResponse::error('INVALID_JSON', 'Use a valid JSON object.', 400);
        } catch (\PDOException $error) {
            if (in_array($error->errorInfo[0] ?? '', ['23000', '23505'], true)) {
                return $this->api($request)
                    ? ApiResponse::error(
                        'CONFLICT',
                        'The record conflicts with existing data.',
                        409
                    )
                    : $this->page(
                        $request,
                        'Record conflict',
                        '<p>Check the unique email or role name.</p>',
                        409
                    );
            }
            throw $error;
        }
    }

    protected function input(Request $request, array $allowed): array
    {
        $input = $request->input();
        unset($input['_token'], $input['_method']);
        if (array_diff(array_keys($input), $allowed)) {
            throw new DataValidation(['form' => ['not_writable']]);
        }
        return $input;
    }

    private function csrf(Request $request): string
    {
        return '<input type="hidden" name="_token" value="' .
            View::escape($this->context($request)->csrf) .
            '">';
    }
    private function errors(array $errors): string
    {
        $copy = [
            'required' => 'This field is required.',
            'invalid' => 'Check this value and try again.',
            'unknown_role' => 'Choose an existing role.',
            'unknown_permission' => 'Choose a listed permission.',
            'invalid_name_email_active_or_roles' =>
                'Use a valid name and email address, an account status and existing roles.',
            'reserved_or_invalid' =>
                'Choose a unique role name using letters, numbers, underscores or hyphens. System roles are protected.',
            'not_writable' => 'This form contains a field that cannot be changed.',
            'use_png_jpeg_webp_max_32kib_1024px' =>
                'Choose a PNG, JPEG or WebP image up to 32 KiB and 1024 pixels per side.'
        ];
        $html = '<div role="alert"><strong>Please check your information</strong><ul>';
        foreach ($errors as $field => $messages) {
            foreach ($messages as $code) {
                $message = $copy[$code] ?? ucfirst(str_replace('_', ' ', $code)) . '.';
                $html .=
                    '<li data-error-code="' .
                    View::escape($code) .
                    '">' .
                    View::escape(ucfirst(str_replace('_', ' ', $field))) .
                    ': ' .
                    View::escape($message) .
                    '</li>';
            }
        }
        return $html . '</ul></div>';
    }
    private function field(
        string $key,
        string $label,
        mixed $value = '',
        string $type = 'text'
    ): string {
        return '<label><span>' .
            View::escape($label) .
            '</span><input name="' .
            View::escape($key) .
            '" type="' .
            View::escape($type) .
            '" value="' .
            View::escape(is_scalar($value) ? $value : '') .
            '"></label>';
    }
    private function select(string $key, string $label, array $choices, string $value): string
    {
        $html =
            '<div class="select-field"><label for="admin-' .
            View::escape($key) .
            '">' .
            View::escape($label) .
            '</label><select id="admin-' .
            View::escape($key) .
            '" name="' .
            View::escape($key) .
            '">';
        foreach ($choices as $choice) {
            $html .=
                '<option value="' .
                View::escape($choice) .
                '"' .
                ($choice === $value ? ' selected' : '') .
                '>' .
                View::escape(
                    $key === 'active' ? ($choice === '1' ? 'Enabled' : 'Disabled') : $choice
                ) .
                '</option>';
        }
        return $html . '</select></div>';
    }
    private function checks(string $key, array $choices, array $values): string
    {
        $html =
            '<fieldset><legend>' .
            View::escape(ucfirst($key)) .
            '</legend><div class="check-grid">';
        foreach ($choices as $choice) {
            $html .=
                '<label><input type="checkbox" name="' .
                View::escape($key) .
                '[]" value="' .
                View::escape($choice) .
                '"' .
                (in_array($choice, $values, true) ? ' checked' : '') .
                '> ' .
                View::escape($choice) .
                '</label>';
        }
        return $html . '</div></fieldset>';
    }

    protected function page(
        Request $request,
        string $title,
        string $content,
        int $status = 200
    ): Response {
        $settings = $this->data->settings();
        $auth = $this->context($request);
        $view = $this->app->container->get(View::class);
        $template = 'admin.page';
        if ($request->path === '/admin/login') {
            $template = 'admin.login';
            $custom = ApplicationFiles::path(
                $this->app->basePath,
                'resources/views/admin/login.php'
            );
            if (!is_file($custom)) {
                $view = new View(dirname(__DIR__) . '/resources/views');
            }
        }
        $menu = $this->app->container->has(AdminResources::class)
            ? $this->app->container->get(AdminResources::class)->menu($request)
            : '';
        $html = $view->render($template, [
            'title' => $title,
            'settings' => $settings,
            'admin_body' => new \Corevia\Http\TrustedHtml($content),
            'auth' => $auth,
            'current_path' => $request->path,
            'notice' => $request->attributes['resource_notice'] ?? null,
            'admin_resource_menu' => new \Corevia\Http\TrustedHtml($menu)
        ]);
        return Response::html(
            $request->path === '/admin/login' ? $html : AdminResources::injectMenu($html, $menu),
            $status
        );
    }

    public function resourcePage(
        Request $request,
        string $title,
        string $content,
        int $status = 200
    ): Response {
        return $this->page($request, $title, $content, $status);
    }

    private function redirect(Request $request, string $path, string $code = 'updated'): Response
    {
        $response = Response::redirect($path, 303);
        $flash = $request->attributes['resource_flash'] ?? null;
        return $flash instanceof ResourceFlash ? $flash->set($response, $code) : $response;
    }

    public function login(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            if ($request->method === 'POST') {
                $next = $this->auth->login($request, $this->context($request));
                $member = $this->data->member($next->user['id']);
                if ($member === null || !$member['active']) {
                    $this->auth->logout($next);
                    throw new AuthFailure(
                        'CREDENTIALS',
                        'Account is not authorized for administration.',
                        403
                    );
                }
                $this->data->audit($next->user['id'], 'auth.login', $next->user['id']);
                return Response::redirect('/admin', 303)->withCookie($next->cookie());
            }
            return $this->page($request, 'Administrator sign in', $this->loginForm($request));
        });
    }
    private function loginForm(Request $request): string
    {
        return '<form class="auth-form" method="post" action="/admin/login">' .
            $this->csrf($request) .
            '<div class="auth-field"><label for="admin-login-email">Email</label><input id="admin-login-email" name="email" type="email" placeholder="you@example.com" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" required></div>' .
            '<div class="auth-field"><label for="admin-login-password">Password</label><input id="admin-login-password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required></div>' .
            '<details class="auth-mfa"><summary>Two-factor authentication <span aria-hidden="true">+</span></summary><div class="auth-field"><label for="admin-login-code">Authenticator or recovery code</label><input id="admin-login-code" name="code" type="text" autocomplete="one-time-code" autocapitalize="none" spellcheck="false"><p>Only needed if you have enabled two-factor authentication.</p></div></details>' .
            '<button class="auth-submit" type="submit">Sign in <span aria-hidden="true">&#8594;</span></button></form>';
    }
    public function logout(Request $request): Response
    {
        return Response::redirect('/admin/login', 303)->withCookie(
            $this->auth->logout($this->context($request))
        );
    }

    public function dashboard(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->allow($request, 'admin.dashboard');
            $html = '<section class="metrics" aria-label="Database totals">';
            $counts = $this->data->counts();
            if ($this->store instanceof IdentityDirectory) {
                $counts = array_replace($counts, $this->store->directorySummary());
            }
            $labels = [
                'users' => ['Total users', 'Registered accounts'],
                'active_users' => ['Active users', 'Accounts with access'],
                'roles' => ['Access roles', 'Defined in your workspace'],
                'audit_events' => ['Audit events', 'Recorded workspace actions']
            ];
            foreach ($counts as $label => $count) {
                [$name, $caption] = $labels[$label] ?? [
                    ucfirst(str_replace('_', ' ', $label)),
                    'Workspace total'
                ];
                $html .=
                    '<article class="metric-card"><div class="metric-label">' .
                    View::escape($name) .
                    '</div><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 19h16 M6 15V9 M12 15V5 M18 15v-4"/></svg></span><p class="metric-value">' .
                    View::escape($count) .
                    '</p><span class="metric-caption">' .
                    View::escape($caption) .
                    '</span></article>';
            }
            $gate = $this->app->container->get(Gate::class);
            $context = $this->context($request);
            $canAudit = $gate->allows($context, 'admin.audit.read');
            $html .=
                '</section><div class="dashboard-grid"><section class="panel"><div class="panel-heading"><h2>Recent activity</h2>';
            if ($canAudit) {
                $html .= '<a href="/admin/audit">View audit log &#8599;</a>';
            }
            $html .= '</div>';
            $events = $canAudit ? array_slice($this->data->events([])['data'], 0, 5) : [];
            if (!$events) {
                $html .=
                    '<p class="empty-state">' .
                    ($canAudit
                        ? 'No activity recorded yet.'
                        : 'Audit access is required to view workspace activity.') .
                    '</p>';
            } else {
                $html .= '<ul class="activity-list">';
                foreach ($events as $event) {
                    $html .=
                        '<li><span class="activity-dot" aria-hidden="true">&#8635;</span><div><strong>' .
                        View::escape($event['action']) .
                        '</strong><time>' .
                        View::escape($this->eventTime((int) $event['created'])) .
                        '</time></div></li>';
                }
                $html .= '</ul>';
            }
            $html .=
                '</section><section class="panel"><div class="panel-heading"><h2>Workspace shortcuts</h2></div>';
            foreach (
                [
                    [
                        'admin.users.read',
                        '/admin/users',
                        'Manage users',
                        'People and account access'
                    ],
                    [
                        'admin.roles.read',
                        '/admin/roles',
                        'Access control',
                        'Roles and assigned permissions'
                    ],
                    [
                        'admin.settings.read',
                        '/admin/settings',
                        'Workspace settings',
                        'Branding, appearance and preferences'
                    ],
                    [
                        'admin.profile',
                        '/admin/profile',
                        'Your profile',
                        'Account details and password'
                    ]
                ]
                as [$permission, $url, $label, $caption]
            ) {
                if ($gate->allows($context, $permission)) {
                    $html .=
                        '<a class="quick-link" href="' .
                        $url .
                        '"><span><strong>' .
                        $label .
                        '</strong><small>' .
                        $caption .
                        '</small></span><span aria-hidden="true">&#8599;</span></a>';
                }
            }
            return $this->page($request, 'Dashboard', $html . '</section></div>');
        });
    }

    private function userFields(Request $request, array $row = []): string
    {
        return '<div class="form-grid">' .
            $this->field('name', 'Name', $row['name'] ?? '') .
            $this->field('email', 'Email', $row['email'] ?? '', 'email') .
            $this->field(
                'password',
                'New password (12+ characters; blank preserves existing)',
                '',
                'password'
            ) .
            $this->select(
                'active',
                'Account access',
                ['1', '0'],
                isset($row['active']) ? (string) (int) $row['active'] : '1'
            ) .
            '</div>' .
            $this->checks('roles', array_keys($this->data->roles()), $row['roles'] ?? []);
    }

    private function user(string $id): array
    {
        $identity =
            $this->store->userById($id) ??
            throw new AuthFailure('NOT_FOUND', 'User not found.', 404);
        $security = $this->store->state('user:' . $id);
        $member = $this->data->member($id);
        return [
            'id' => $id,
            'name' => $identity['name'],
            'email' => $identity['email'],
            'active' =>
                !($security['disabled'] ?? false) &&
                !isset($security['lifecycle_deletion']) &&
                ($member['active'] ?? true),
            'roles' => $member['roles'] ?? []
        ];
    }

    private function directory(array $query): array
    {
        // Reuse the established bounded query validation and directory adapter boundary.
        $validated = $this->data->users($query);
        if (!($this->store instanceof IdentityDirectory)) {
            throw new \LogicException('The identity adapter must implement IdentityDirectory.');
        }
        $page = $this->store->directory(
            $validated['page'],
            $validated['per_page'],
            $query['q'] ?? ''
        );
        foreach ($page['data'] as &$row) {
            $member = $this->data->member($row['id']);
            $row['roles'] = $member['roles'] ?? [];
            $row['active'] = $row['active'] && ($member['active'] ?? true);
        }
        return $page;
    }

    public function users(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->allow($request, 'admin.users.read');
            $page = $this->directory($request->attributes['query'] ?? []);
            if ($this->api($request)) {
                $data = $page['data'];
                unset($page['data']);
                return ApiResponse::data($data, 200, $page);
            }
            $html =
                '<form class="toolbar" method="get">' .
                $this->field('q', 'Search email', $request->attributes['query']['q'] ?? '') .
                '<button>Search</button><a class="button-link" href="/admin/users/create">Create user</a></form><div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Active</th><th>Roles</th><th>Actions</th></tr></thead><tbody>';
            if ($page['data'] === []) {
                $html .=
                    '<tr><td colspan="5" class="empty-state">No users match your search. <a href="/admin/users">Clear search</a> or create a user.</td></tr>';
            }
            foreach ($page['data'] as $user) {
                $id = View::escape($user['id']);
                $html .=
                    '<tr><td>' .
                    View::escape($user['name']) .
                    '</td><td>' .
                    View::escape($user['email']) .
                    '</td><td>' .
                    ('<span class="status-badge' .
                        ($user['active'] ? ' is-active' : '') .
                        '">' .
                        ($user['active'] ? 'Active' : 'Inactive') .
                        '</span>') .
                    '</td><td>' .
                    implode(
                        ' ',
                        array_map(
                            static fn($role) => '<span class="role-tag">' .
                                View::escape($role) .
                                '</span>',
                            $user['roles']
                        )
                    ) .
                    '</td><td><div class="row-actions"><a href="/admin/users/' .
                    $id .
                    '/edit">Edit</a><form method="post" data-confirm="Delete this user? This action cannot be undone." action="/admin/users/' .
                    $id .
                    '/delete">' .
                    $this->csrf($request) .
                    '<button>Delete user</button></form></div></td></tr>';
            }
            return $this->page(
                $request,
                'Users',
                $html .
                    '</tbody></table></div>' .
                    $this->pagination('/admin/users', $page, $request->attributes['query'] ?? [])
            );
        });
    }

    public function userForm(Request $request, ?string $id = null): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $this->allow($request, $this->api($request) ? 'admin.users.read' : 'admin.users.write');
            $row = $id === null ? [] : $this->user($id);
            if ($this->api($request)) {
                return ApiResponse::data($row);
            }
            return $this->page(
                $request,
                $id === null ? 'Create user' : 'Edit user',
                '<form method="post" action="/admin/users' .
                    ($id === null ? '' : '/' . View::escape($id)) .
                    '">' .
                    $this->csrf($request) .
                    $this->userFields($request, $row) .
                    '<button>Save user</button></form>'
            );
        });
    }

    public function saveUser(Request $request, ?string $id = null): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $actor = $this->allow($request, 'admin.users.write')->user['id'];
            $input = $this->input($request, ['name', 'email', 'password', 'active', 'roles']);
            $before = $id === null ? [] : $this->user($id);
            $name = $input['name'] ?? ($before['name'] ?? '');
            $email = $input['email'] ?? ($before['email'] ?? '');
            if (!is_string($email)) {
                throw new DataValidation(['email' => ['invalid']]);
            }
            $email = strtolower(trim($email));
            $active = $input['active'] ?? ($before['active'] ?? true);
            $roles =
                $input['roles'] ?? ($request->method === 'PATCH' ? $before['roles'] ?? [] : []);
            if (
                !is_string($name) ||
                preg_match('//u', $name) !== 1 ||
                trim($name) === '' ||
                strlen($name) > 320 ||
                preg_match('/[\x00-\x1f\x7f]/', $name) ||
                strlen($email) > 254 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                !in_array($active, [true, false, 0, 1, '0', '1'], true) ||
                !is_array($roles) ||
                !array_is_list($roles) ||
                count(array_filter($roles, 'is_string')) !== count($roles) ||
                array_diff($roles, array_keys($this->data->roles()))
            ) {
                throw new DataValidation(['user' => ['invalid_name_email_active_or_roles']]);
            }
            if ($roles !== ($before['roles'] ?? [])) {
                $this->allow($request, 'admin.roles.write');
            }
            $password = $input['password'] ?? '';
            $hash = $password === '' ? null : AuthService::passwordHash($password, $password);
            if ($id === null && $hash === null) {
                throw new DataValidation(['password' => ['required']]);
            }
            $user = $this->data->locked(function () use (
                $actor,
                $id,
                $name,
                $email,
                $active,
                $roles,
                $hash
            ): array {
                if ($id !== null) {
                    if ($this->data->member($id) === null) {
                        $existing = $this->user($id);
                        $this->data->saveMember($existing, [], $existing['active']);
                    }
                    $this->data->protect($actor, $id, $roles, (bool) $active);
                }
                if ($id === null) {
                    $user =
                        $this->store->createUser($email, trim($name), $hash) ??
                        throw new AuthFailure('CONFLICT', 'Email is already registered.', 409);
                } else {
                    $adminRoles = array_keys($this->data->roles());
                    $old =
                        $this->store->userById($id) ??
                        throw new AuthFailure('NOT_FOUND', 'Identity not found.', 404);
                    $change = $this->store->changeIdentity(
                        $id,
                        $old['auth_version'],
                        static function (array &$user, array &$state) use (
                            $name,
                            $email,
                            $hash,
                            $roles,
                            $active,
                            $adminRoles
                        ): IdentityChange {
                            $user['name'] = trim($name);
                            $user['email'] = $email;
                            if ($hash !== null) {
                                $user['password_hash'] = $hash;
                            }
                            $state['roles'] = array_values(
                                array_unique([
                                    ...array_diff($state['roles'] ?? [], $adminRoles),
                                    ...$roles
                                ])
                            );
                            $state['disabled'] = !(bool) $active;
                            return new IdentityChange(null, true);
                        }
                    );
                    $user = $change['user'];
                }
                if ($id === null) {
                    (new Gate($this->store, $this->data->roles()))->assign($user['id'], $roles);
                    if (!(bool) $active) {
                        $fresh = $this->store->userById($user['id']);
                        $this->store->changeIdentity(
                            $user['id'],
                            $fresh['auth_version'],
                            static function (array &$row, array &$state): IdentityChange {
                                $state['disabled'] = true;
                                return new IdentityChange(null, true);
                            }
                        );
                    }
                }
                $this->data->saveMember($user, $roles, (bool) $active);
                $this->data->audit(
                    $actor,
                    $id === null ? 'users.create' : 'users.update',
                    $user['id']
                );
                return $this->data->member($user['id']);
            });
            return $this->api($request)
                ? ApiResponse::data($user, $id === null ? 201 : 200)
                : $this->redirect($request, '/admin/users');
        });
    }

    public function deleteUser(Request $request, string $id): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $actor = $this->allow($request, 'admin.users.write')->user['id'];
            $this->data->locked(function () use ($actor, $id): void {
                $existing = $this->user($id);
                if (
                    $this->app->container->has(AccountLifecycle::class) ||
                    (is_file($this->app->basePath . '/config/auth.php') &&
                        (\Corevia\Core\ConfigRepository::applicationFile(
                            $this->app->basePath,
                            'auth.php'
                        )['lifecycle_service'] ??
                            null) !==
                            null) ||
                    isset($this->store->state('user:' . $id)['lifecycle_deletion'])
                ) {
                    throw new AuthFailure(
                        'LIFECYCLE_REQUIRED',
                        'Use the configured account lifecycle service to delete this account safely.',
                        409
                    );
                }
                if ($this->data->member($id) === null) {
                    $this->data->saveMember($existing, [], $existing['active']);
                }
                $this->data->protect($actor, $id, [], false, true);
                $user =
                    $this->store->userById($id) ??
                    throw new AuthFailure('NOT_FOUND', 'Identity not found.', 404);
                $this->store->changeIdentity(
                    $id,
                    $user['auth_version'],
                    static fn(array &$row, array &$state): IdentityChange => new IdentityChange(
                        null,
                        true,
                        true
                    )
                );
                $this->data->db->table('cv_admin_users')->where('id', $id)->delete();
                $this->data->audit($actor, 'users.delete', $id);
            });
            return $this->api($request)
                ? new Response('', 204)
                : $this->redirect($request, '/admin/users');
        });
    }

    public function roles(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->allow($request, 'admin.roles.read');
            $roles = $this->data->roles();
            if ($this->api($request)) {
                return ApiResponse::data($roles);
            }
            $html = '';
            foreach ($roles as $name => $permissions) {
                $html .= '<article><h2>' . View::escape($name) . '</h2>';
                if ($name === 'superadmin') {
                    $html .=
                        '<p class="helper-text">Protected system role</p><span class="role-tag">Full administrative access</span></article>';
                    continue;
                }
                $html .=
                    '<form method="post" action="/admin/roles">' .
                    $this->csrf($request) .
                    $this->field('name', 'Role name', $name) .
                    $this->checks('permissions', $this->data->permissions(), $permissions) .
                    '<button>Save permissions</button></form><form method="post" data-confirm="Delete this role? This action cannot be undone." action="/admin/roles/' .
                    View::escape($name) .
                    '/delete">' .
                    $this->csrf($request) .
                    '<button>Delete role</button></form></article>';
            }
            $html .=
                '<h2>Create role</h2><form method="post" action="/admin/roles">' .
                $this->csrf($request) .
                $this->field('name', 'Role name') .
                $this->checks('permissions', $this->data->permissions(), []) .
                '<button>Create role</button></form>';
            return $this->page($request, 'Roles', $html);
        });
    }

    public function saveRole(Request $request, ?string $id = null): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $actor = $this->allow($request, 'admin.roles.write')->user['id'];
            $input = $this->input($request, ['name', 'permissions']);
            $name = $id ?? ($input['name'] ?? '');
            if (is_file($this->app->basePath . '/config/auth.php')) {
                $legacy = \Corevia\Core\ConfigRepository::applicationFile(
                    $this->app->basePath,
                    'auth.php'
                );
                if (is_string($name) && isset($legacy['roles'][$name])) {
                    throw new DataValidation(['name' => ['reserved_application_role']]);
                }
            }
            $permissions = $input['permissions'] ?? [];
            if (!is_string($name) || !is_array($permissions)) {
                throw new DataValidation(['role' => ['invalid']]);
            }
            $this->data->locked(function () use ($actor, $name, $permissions): void {
                $this->data->role($name, $permissions);
                $this->data->audit($actor, 'roles.save', $name);
            });
            return $this->api($request)
                ? ApiResponse::data(['name' => $name, 'permissions' => $permissions])
                : $this->redirect($request, '/admin/roles');
        });
    }

    public function deleteRole(Request $request, string $id): Response
    {
        return $this->execute($request, function () use ($request, $id): Response {
            $actor = $this->allow($request, 'admin.roles.write')->user['id'];
            $this->data->locked(function () use ($actor, $id): void {
                $this->data->role($id, [], true);
                $this->data->audit($actor, 'roles.delete', $id);
            });
            return $this->api($request)
                ? new Response('', 204)
                : $this->redirect($request, '/admin/roles');
        });
    }

    public function permissions(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->allow($request, 'admin.roles.read');
            if ($this->api($request)) {
                return ApiResponse::data($this->data->permissions());
            }
            return $this->page(
                $request,
                'Known permissions',
                '<ul class="permission-grid">' .
                    implode(
                        '',
                        array_map(
                            static fn($p) => '<li>' . View::escape($p) . '</li>',
                            $this->data->permissions()
                        )
                    ) .
                    '</ul><p>Assign these explicit permissions through Roles.</p>'
            );
        });
    }

    public function settings(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $write = !in_array($request->method, ['GET', 'HEAD'], true);
            $actor = $this->allow($request, $write ? 'admin.settings.write' : 'admin.settings.read')
                ->user['id'];
            if ($write) {
                $input = $this->input($request, [
                    'app_name',
                    'theme',
                    'layout',
                    'primary',
                    'secondary',
                    'timezone',
                    'contact_email',
                    'seo_description',
                    'sender_name',
                    'sender_email',
                    'apply_theme'
                ]);
                if (array_key_exists('apply_theme', $input)) {
                    if (!in_array($input['apply_theme'], ['1', true, 1], true)) {
                        throw new DataValidation(['apply_theme' => ['invalid']]);
                    }
                    unset($input['apply_theme']);
                    $theme = $input['theme'] ?? $this->data->settings()['theme'];
                    if (!is_string($theme) || !in_array($theme, AdminThemes::names(), true)) {
                        throw new DataValidation(['theme' => ['invalid']]);
                    }
                    $palette = AdminThemes::palette($theme);
                    $input['primary'] = $palette['primary'];
                    $input['secondary'] = $palette['secondary'];
                }
                $this->data->locked(function () use ($actor, $input): void {
                    $this->data->saveSettings($input);
                    $this->data->audit($actor, 'settings.update', 'application');
                });
                if (!$this->api($request)) {
                    return $this->redirect($request, '/admin/settings');
                }
            }
            $settings = $this->data->settings();
            if ($this->api($request)) {
                return ApiResponse::data($settings);
            }
            return $this->page($request, 'Settings', $this->settingsForm($request, $settings));
        });
    }

    private function settingsForm(Request $request, array $settings): string
    {
        $html = '<form method="post" action="/admin/settings">' . $this->csrf($request);
        $html .=
            '<section class="form-section"><h2>General information</h2><p>Your application identity and contact details.</p><div class="form-grid">';
        foreach (
            [
                'app_name' => 'Application name',
                'timezone' => 'Timezone',
                'contact_email' => 'Contact email',
                'seo_description' => 'SEO description'
            ]
            as $key => $label
        ) {
            $html .= $this->field($key, $label, $settings[$key] ?? '');
        }
        $html .=
            '</div></section><section class="form-section"><h2>Appearance</h2><p>Choose a palette and navigation layout, or set your own brand colors.</p><div class="form-grid">';
        $html .=
            $this->select('theme', 'Theme', AdminThemes::names(), $settings['theme'] ?? 'teal') .
            $this->select(
                'layout',
                'Navigation',
                ['sidebar', 'topnav'],
                $settings['layout'] ?? 'sidebar'
            ) .
            $this->field('primary', 'Primary color', $settings['primary'] ?? '#0f766e', 'color') .
            $this->field(
                'secondary',
                'Secondary color',
                $settings['secondary'] ?? '#263238',
                'color'
            );
        $html .=
            '</div><p class="helper-text">Apply preset loads the selected theme colors. Save settings preserves your custom colors.</p></section>';
        $html .=
            '<section class="form-section"><h2>Mail identity</h2><p>SMTP credentials belong in private environment variables.</p><div class="form-grid">';
        foreach (
            ['sender_name' => 'Mail sender display name', 'sender_email' => 'Mail sender address']
            as $key => $label
        ) {
            $html .= $this->field($key, $label, $settings[$key] ?? '');
        }
        return $html .
            '</div></section><div class="form-actions"><button>Save settings</button><button name="apply_theme" value="1">Apply preset</button></div></form><form method="post" action="/admin/settings/logo" enctype="multipart/form-data"><h2>Application logo</h2><p class="helper-text">Use a clear, square image for your workspace brand.</p>' .
            $this->csrf($request) .
            '<label>Logo (PNG/JPEG/WebP, 32KiB, 1024px maximum)<input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required></label><button>Upload logo</button></form>';
    }

    public function profile(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $context = $this->allow($request, 'admin.profile');
            $user = $this->store->userById($context->user['id']);
            if ($request->method === 'POST') {
                $this->auth->confirm($request, $context);
                $input = $this->input($request, [
                    'name',
                    'current_password',
                    'password',
                    'password_confirmation',
                    'code'
                ]);
                $name = $input['name'] ?? $user['name'];
                if (
                    !is_string($name) ||
                    preg_match('//u', $name) !== 1 ||
                    trim($name) === '' ||
                    strlen($name) > 320 ||
                    preg_match('/[\x00-\x1f\x7f]/', $name)
                ) {
                    throw new DataValidation(['name' => ['invalid']]);
                }
                $hash =
                    ($input['password'] ?? '') === ''
                        ? null
                        : AuthService::passwordHash(
                            $input['password'],
                            $input['password_confirmation'] ?? null
                        );
                $result = $this->store->changeIdentity(
                    $user['id'],
                    $user['auth_version'],
                    static function (array &$row, array &$state) use (
                        $name,
                        $hash
                    ): IdentityChange {
                        $row['name'] = trim($name);
                        if ($hash !== null) {
                            $row['password_hash'] = $hash;
                        }
                        return new IdentityChange(null, true);
                    }
                );
                $member = $this->data->member($user['id']);
                $this->data->saveMember($result['user'], $member['roles'], $member['active']);
                $this->data->audit($user['id'], 'profile.update', $user['id']);
                $next = $this->auth->replaceSession($context, $result['user'], true);
                return $this->redirect($request, '/admin/profile')->withCookie($next->cookie());
            }
            return $this->page(
                $request,
                'My profile',
                '<form method="post" action="/admin/profile"><h2>Account details</h2><p class="helper-text">Update your display name and confirm changes with your current password.</p>' .
                    $this->csrf($request) .
                    $this->field('name', 'Name', $user['name']) .
                    $this->field('current_password', 'Current password', '', 'password') .
                    $this->field('password', 'New password', '', 'password') .
                    $this->field('password_confirmation', 'Confirm new password', '', 'password') .
                    $this->field('code', 'Authenticator code (if configured)') .
                    '<button>Save profile</button></form>'
            );
        });
    }

    public function audit(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $this->allow($request, 'admin.audit.read');
            $page = $this->data->events($request->attributes['query'] ?? []);
            if ($this->api($request)) {
                $data = $page['data'];
                unset($page['data']);
                return ApiResponse::data($data, 200, $page);
            }
            $html =
                '<div class="table-wrap"><table><thead><tr><th>Time (' .
                View::escape($this->data->settings()['timezone']) .
                ')</th><th>Actor</th><th>Action</th><th>Target</th></tr></thead><tbody>';
            if ($page['data'] === []) {
                $html .=
                    '<tr><td colspan="4" class="empty-state">No activity has been recorded yet.</td></tr>';
            }
            foreach ($page['data'] as $row) {
                $html .=
                    '<tr><td>' .
                    View::escape($this->eventTime((int) $row['created'])) .
                    '</td><td>' .
                    View::escape($row['actor']) .
                    '</td><td>' .
                    View::escape($row['action']) .
                    '</td><td>' .
                    View::escape($row['target']) .
                    '</td></tr>';
            }
            return $this->page(
                $request,
                'Audit log',
                $html . '</tbody></table></div>' . $this->pagination('/admin/audit', $page, [])
            );
        });
    }

    private function pagination(string $path, array $page, array $query): string
    {
        $html =
            '<nav aria-label="Pagination"><p>Page ' .
            View::escape($page['page']) .
            ' of ' .
            View::escape($page['last_page']) .
            '; ' .
            View::escape($page['total']) .
            ' records</p>';
        foreach ([-1 => 'Previous', 1 => 'Next'] as $step => $label) {
            $next = $page['page'] + $step;
            if ($next < 1 || $next > $page['last_page']) {
                $html .= '<span class="page-disabled" aria-disabled="true">' . $label . '</span>';
                continue;
            }
            $html .=
                '<a href="' .
                View::escape($path . '?' . http_build_query([...$query, 'page' => $next])) .
                '">' .
                $label .
                '</a> ';
        }
        return $html . '</nav>';
    }

    private function retryForm(Request $request): string
    {
        if (in_array($request->method, ['GET', 'HEAD'], true)) {
            return '';
        }
        if ($request->path === '/admin/login') {
            return $this->loginForm($request);
        }
        $input = $request->input();
        $safe = [];
        foreach ($input as $key => $value) {
            if (
                in_array(
                    $key,
                    [
                        'name',
                        'email',
                        'active',
                        'app_name',
                        'theme',
                        'layout',
                        'primary',
                        'secondary',
                        'timezone',
                        'contact_email',
                        'seo_description',
                        'sender_name',
                        'sender_email'
                    ],
                    true
                ) &&
                is_string($value)
            ) {
                $safe[$key] = substr($value, 0, 500);
            }
        }
        if (isset($input['roles']) && is_array($input['roles'])) {
            $safe['roles'] = array_values(
                array_intersect(
                    array_filter($input['roles'], 'is_string'),
                    array_keys($this->data->roles())
                )
            );
        }
        $input = $safe;
        if ($request->path === '/admin/settings') {
            return $this->settingsForm($request, [
                ...$this->data->settings(),
                ...array_intersect_key($input, $this->data->settings())
            ]);
        }
        if (preg_match('~^/admin/users(?:/[a-f0-9]{32})?$~D', $request->path)) {
            return '<form method="post" action="' .
                View::escape($request->path) .
                '">' .
                $this->csrf($request) .
                $this->userFields($request, $input) .
                '<button>Save user</button></form>';
        }
        return '<p><a href="/admin">Back to dashboard</a></p>';
    }

    public function logo(Request $request): Response
    {
        return $this->execute($request, function () use ($request): Response {
            $actor = $this->allow($request, 'admin.settings.write')->user['id'];
            $file = $request->attributes['uploads']['logo'] ?? null;
            if (!($file instanceof \Corevia\Http\UploadedFile)) {
                throw new DataValidation(['logo' => ['required']]);
            }
            $directory = ApplicationFiles::path($this->app->basePath, 'storage/admin/branding');
            try {
                $name = $file->image($directory);
            } catch (\InvalidArgumentException) {
                throw new DataValidation(['logo' => ['use_png_jpeg_webp_max_32kib_1024px']]);
            }
            $old = $this->data->settings()['logo'];
            try {
                $this->data->locked(function () use ($actor, $name): void {
                    $settings = $this->data->settings();
                    $settings['logo'] = $name;
                    $this->data->db
                        ->table('cv_admin_settings')
                        ->where('id', 1)
                        ->update(['payload' => json_encode($settings, JSON_THROW_ON_ERROR)]);
                    $this->data->audit($actor, 'branding.update', 'application');
                });
            } catch (\Throwable $error) {
                unlink($directory . '/' . $name);
                throw $error;
            }
            if (is_string($old) && preg_match('/^[a-f0-9]{32}\\.(png|jpg|webp)$/D', $old)) {
                $path = ApplicationFiles::path(
                    $this->app->basePath,
                    'storage/admin/branding/' . $old
                );
                if (is_file($path)) {
                    unlink($path);
                }
            }
            return $this->redirect($request, '/admin/settings');
        });
    }

    public function branding(): Response
    {
        $name = $this->data->settings()['logo'];
        if (!is_string($name) || !preg_match('/^[a-f0-9]{32}\\.(png|jpg|webp)$/D', $name)) {
            return new Response('', 404);
        }
        $path = ApplicationFiles::path($this->app->basePath, 'storage/admin/branding/' . $name);
        if (!is_file($path)) {
            return new Response('', 404);
        }
        $type = match (pathinfo($name, PATHINFO_EXTENSION)) {
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            default => 'image/webp'
        };
        return new Response((string) file_get_contents($path), 200, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300'
        ]);
    }

    private function eventTime(int $timestamp): string
    {
        return (new \DateTimeImmutable('@' . $timestamp))
            ->setTimezone(new \DateTimeZone($this->data->settings()['timezone']))
            ->format('Y-m-d H:i:s T');
    }

    public function stylesheet(): string
    {
        $s = $this->data->settings();
        $palette = AdminThemes::palette($s['theme']);
        $dark = $palette['dark'];
        $primary = $s['primary'];
        $secondary = $s['secondary'];
        $rgb = sscanf($primary, '#%02x%02x%02x');
        $luminance = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $index => $weight) {
            $channel = $rgb[$index] / 255;
            $luminance +=
                $weight *
                ($channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4);
        }
        $foreground =
            1.05 / ($luminance + 0.05) >= ($luminance + 0.05) / 0.05 ? '#ffffff' : '#000000';
        $link = $dark ? $palette['link'] : ($luminance > 0.183 ? '#075985' : $primary);
        $bg = $palette['background'];
        $surface = $palette['surface'];
        $text = $palette['text'];
        $css = ":root{--primary:$primary;--bg:$bg;--surface:$surface;--text:$text;--secondary:$secondary;--on-primary:$foreground;--link:$link}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:16px system-ui}header,nav{padding:1rem;background:var(--primary);color:var(--on-primary)}a{color:var(--link)}nav a,header a{color:var(--on-primary);display:inline-block;padding:.5rem}main{padding:1.5rem;max-width:80rem;margin:auto}article,form,fieldset{padding:1rem;background:var(--surface);border-radius:.5rem}label{display:block;margin:.7rem 0}input,select,button{font:inherit;padding:.5rem;max-width:100%}input,select,textarea{background:var(--surface);color:var(--text);border:1px solid #94a3b8}button{cursor:pointer;background:var(--primary);color:var(--on-primary);border:1px solid}table{width:100%;border-collapse:collapse}td,th{padding:.5rem;text-align:left;border-bottom:1px solid #94a3b8}.metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr));gap:1rem}:focus-visible{outline:3px solid #f59e0b}.skip{position:absolute;left:-9999px}.skip:focus{position:static}footer{padding:1rem;border-top:2px solid var(--secondary)}fieldset label{display:inline-block;margin:.4rem}input[type=checkbox]{width:auto}@media(max-width:700px){main{padding:.5rem}table{display:block;overflow:auto}}";
        if ($s['layout'] === 'sidebar') {
            $css .=
                '@media(min-width:900px){body{padding-left:15rem}body>nav{position:fixed;left:0;top:0;bottom:0;width:15rem}nav a{display:block}}';
        }

        $muted = $dark ? '#a9b7ca' : '#5f6d80';
        $border = $dark ? '#334155' : '#dce3ec';
        $errorBg = $dark ? '#4c0519' : '#fff1f2';
        $errorText = $dark ? '#fecdd3' : '#9f1239';
        $css .= ":root{--auth-muted:$muted;--auth-border:$border;--auth-error-bg:$errorBg;--auth-error-text:$errorText}";
        $css .= <<<'CSS'
        body.auth-page{padding:0;min-height:100vh;min-height:100svh;display:flex;flex-direction:column;background:linear-gradient(135deg,var(--bg),var(--surface));font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.5;position:relative;isolation:isolate}
        .auth-page::before{content:"";position:fixed;width:540px;height:540px;right:-220px;top:-280px;border-radius:50%;background:var(--primary);opacity:.07;pointer-events:none;z-index:-1}
        .auth-page .auth-main{display:grid;place-items:center;flex:1;width:100%;max-width:none;margin:0;padding:56px 24px}
        .auth-page .auth-shell{width:100%;max-width:460px;min-width:0}
        .auth-page .auth-brand{display:flex;align-items:center;justify-content:center;gap:12px;margin:0 0 28px;text-decoration:none;color:var(--text);font-size:17px;font-weight:750;letter-spacing:-.3px}
        .auth-brand>span:last-child{min-width:0;overflow-wrap:anywhere}.auth-mark,.auth-logo{flex-shrink:0}
        .auth-brand small{display:block;color:var(--auth-muted);font-size:12px;font-weight:500;letter-spacing:.25px}
        .auth-mark{display:grid;place-items:center;width:44px;height:44px;border-radius:13px;background:var(--primary);color:var(--on-primary);font-size:25px;font-weight:800;box-shadow:0 5px 12px #0f172a12}
        .auth-logo{width:44px;height:44px;object-fit:contain;border-radius:10px}
        .auth-page .auth-card{padding:36px;border:1px solid var(--auth-border);border-radius:22px;background:var(--surface);box-shadow:0 18px 60px #0f172a0d}
        .auth-card .auth-eyebrow{margin:0 0 10px;font-size:10px;font-weight:750;letter-spacing:1.7px;color:var(--auth-muted)}
        .auth-card h1{margin:0 0 8px;font-size:30px;line-height:1.2;font-weight:750;letter-spacing:-.9px;color:var(--text)}
        .auth-card .auth-intro{margin:0 0 28px;font-size:14px;color:var(--auth-muted)}
        .auth-page .auth-form{padding:0;margin:0;background:transparent;border:0;border-radius:0}
        .auth-form .auth-field{margin:0 0 20px}
        .auth-form label{display:block;margin:0 0 8px;font-size:13px;font-weight:650;color:var(--text)}
        .auth-form input{display:block;width:100%;max-width:100%;height:48px;padding:11px 14px;border:1px solid var(--auth-border);border-radius:10px;background:var(--surface);color:var(--text);font:inherit;font-size:14px;box-shadow:0 1px 2px #0f172a03}
        .auth-form input::placeholder{color:var(--auth-muted);opacity:1}
        .auth-form input:focus-visible,.auth-form button:focus-visible,.auth-mfa summary:focus-visible{outline:3px solid var(--link);outline-offset:3px}
        .auth-form .auth-mfa{margin:0 0 24px;padding:0;border:0}
        .auth-mfa summary{display:flex;align-items:center;justify-content:space-between;gap:12px;list-style:none;cursor:pointer;font-size:12px;font-weight:600;color:var(--auth-muted);padding:3px 0}
        .auth-mfa summary::-webkit-details-marker{display:none}
        .auth-mfa summary span{font-size:18px;line-height:1;font-weight:400}
        .auth-mfa[open] summary span{transform:rotate(45deg)}
        .auth-mfa .auth-field{margin:16px 0 0}
        .auth-mfa p{margin:8px 0 0;font-size:12px;color:var(--auth-muted)}
        .auth-form .auth-submit{display:flex;align-items:center;justify-content:center;gap:12px;width:100%;height:48px;padding:10px 18px;border:1px solid transparent;border-radius:10px;background:var(--primary);color:var(--on-primary);font:inherit;font-size:14px;font-weight:650;cursor:pointer;box-shadow:0 3px 7px #0f172a0d}
        .auth-submit:hover{filter:brightness(.94)}
        .auth-card .auth-access{display:flex;justify-content:center;align-items:center;gap:8px;margin-top:25px;padding-top:22px;border-top:1px solid var(--auth-border);color:var(--auth-muted);font-size:11px}
        .auth-access span{font-size:18px}
        .auth-page .auth-return{text-align:center;margin:24px 0 0;font-size:12px}
        .auth-return a{color:var(--auth-muted);text-decoration:none}
        .auth-return a:hover{text-decoration:underline}
        .auth-page .auth-footer{border:0;background:transparent;color:var(--auth-muted);text-align:center;padding:0 24px 24px;font-size:11px;letter-spacing:.1px}
        .auth-footer strong{font-weight:650;color:var(--text)}
        .auth-card [role=alert]{padding:12px 14px;margin:0 0 20px;border-radius:10px;background:var(--auth-error-bg);color:var(--auth-error-text);font-size:13px}
        .auth-card .auth-notice{padding:12px;margin:0 0 20px;border:1px solid var(--auth-border);border-radius:10px;font-size:13px}
        @media(max-width:520px){.auth-page .auth-main{padding:32px 20px}.auth-page .auth-card{padding:26px 22px;border-radius:18px}.auth-card h1{font-size:27px}.auth-page .auth-brand{margin-bottom:24px}}
        @media(min-width:521px) and (max-height:780px){.auth-page .auth-main{padding:24px}.auth-page .auth-brand{margin-bottom:20px}.auth-page .auth-card{padding:28px 32px}.auth-card .auth-intro{margin-bottom:22px}.auth-form .auth-field{margin-bottom:16px}.auth-form .auth-mfa{margin-bottom:18px}.auth-card .auth-access{margin-top:18px;padding-top:18px}.auth-page .auth-return{margin-top:16px}.auth-page .auth-footer{padding-bottom:16px}}
        @media(prefers-reduced-motion:no-preference){.auth-form input,.auth-submit{transition:border-color .15s,filter .15s}}
        CSS;
        $css .= (string) file_get_contents(dirname(__DIR__) . '/resources/admin-workspace.css');
        if ($dark) {
            $css .= 'body.admin-shell{--admin-canvas:var(--bg);--text:#e2e8f0}';
        }
        return $css;
    }
}
