<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Auth\{
    AdminConnections,
    AdminPanel,
    AdminRepository,
    AdminThemes,
    AuthService,
    AuthStore,
    Gate,
    IdentityStore,
    SqlAuthStore
};
use Corevia\Core\{ApplicationFiles, FrameworkResources};
use Corevia\Persistence\{MigrationRunner, SqlConnection};

/** Explicit local installation only; HTTP/bootstrap never creates schema or accounts. */
final class AdminInstaller
{
    public function __construct(private readonly string $basePath) {}

    private function receiptPath(): string
    {
        return ApplicationFiles::path($this->basePath, 'storage/admin-installation.json');
    }

    public function status(): array
    {
        $path = $this->receiptPath();
        if (!is_file($path)) {
            return ['installed' => false, 'stage' => 'not_installed'];
        }
        $receipt = ApplicationFiles::json($path);
        $changed = [];
        $missing = [];
        foreach ($receipt['files'] ?? [] as $file => $hash) {
            $path = ApplicationFiles::path($this->basePath, $file);
            if (!is_file($path)) {
                $missing[] = $file;
            } elseif (!hash_equals($hash, hash_file('sha256', $path))) {
                $changed[] = $file;
            }
        }
        return [
            'installed' => ($receipt['stage'] ?? null) === 'complete',
            'stage' => $receipt['stage'] ?? 'unknown',
            'changed_files' => $changed,
            'missing_files' => $missing,
            'login_path' => '/admin/login',
            'first_admin_id' => $receipt['first_admin_id'] ?? null
        ];
    }

    public function install(array $options): array
    {
        if (
            array_diff(array_keys($options), [
                'stack',
                'connection',
                'layout',
                'theme',
                'primary-color',
                'secondary-color',
                'credentials-file',
                'credentials-stdin',
                'dry-run'
            ])
        ) {
            throw new \InvalidArgumentException(
                'Unknown admin installer option. Passwords are never accepted as CLI arguments.'
            );
        }
        $prior = is_file($this->receiptPath())
            ? ApplicationFiles::json($this->receiptPath())
            : null;
        $stack = $options['stack'] ?? ($prior['configuration']['stack'] ?? 'bootstrap');
        if (!in_array($stack, ['bootstrap', 'tailwind'], true)) {
            throw new \InvalidArgumentException(
                'Admin supports prebuilt Bootstrap or Tailwind without Node. React admin is not yet supported; use the authenticated admin API with a separately built React client.'
            );
        }

        $appearance = [];
        foreach (
            [
                'layout' => 'layout',
                'theme' => 'theme',
                'primary-color' => 'primary',
                'secondary-color' => 'secondary'
            ]
            as $option => $field
        ) {
            if (isset($options[$option])) {
                $appearance[$field] = $options[$option];
            }
        }
        if (
            (isset($appearance['layout']) &&
                !in_array($appearance['layout'], ['sidebar', 'topnav'], true)) ||
            (isset($appearance['theme']) &&
                !in_array($appearance['theme'], AdminThemes::names(), true)) ||
            (isset($appearance['primary']) &&
                !preg_match('/^#[a-fA-F0-9]{6}$/D', $appearance['primary'])) ||
            (isset($appearance['secondary']) &&
                !preg_match('/^#[a-fA-F0-9]{6}$/D', $appearance['secondary']))
        ) {
            throw new \InvalidArgumentException(
                'Use sidebar/topnav, one of ' .
                    implode(', ', AdminThemes::names()) .
                    ', and six-digit hexadecimal theme colors.'
            );
        }
        $status = $this->status();
        if (
            ($status['changed_files'] ?? []) ||
            (($status['installed'] ?? false) && ($status['missing_files'] ?? []))
        ) {
            throw new \LogicException(
                'Refusing to overwrite edited admin files: ' .
                    implode(', ', $status['changed_files'])
            );
        }
        if ($status['installed']) {
            return [...$status, 'already_installed' => true, 'credentials_changed' => false];
        }
        $selection = isset($prior['configuration'])
            ? array_intersect_key(
                $prior['configuration'],
                array_flip(['metadata_driver', 'metadata_connection'])
            )
            : AdminConnections::selection($this->basePath, $options['connection'] ?? null);
        if (
            isset($prior['configuration'], $options['connection']) &&
            ($selection['metadata_connection'] ?? null) !== $options['connection']
        ) {
            throw new \LogicException(
                'Resume the existing admin connection; moving its data requires an explicit migration.'
            );
        }
        if (
            isset($prior['configuration']['stack']) &&
            $stack !== $prior['configuration']['stack']
        ) {
            throw new \LogicException(
                'Resume the same admin stack; customized sources are never replaced.'
            );
        }
        $preview = isset($options['dry-run']);
        $credentials = $preview ? null : $this->credentials($options);
        if (is_file($this->basePath . '/config/auth.php') && !is_file($this->receiptPath())) {
            $settings = \Corevia\Core\ConfigRepository::applicationFile(
                $this->basePath,
                'auth.php'
            );
            if (isset($settings['roles']['superadmin'])) {
                throw new \LogicException(
                    'The existing superadmin role must be explicitly mapped before installing the admin panel; it will not be overwritten.'
                );
            }
        }
        $previous = is_file($this->receiptPath())
            ? ApplicationFiles::json($this->receiptPath())
            : null;
        $generator = new ScaffoldGenerator($this->basePath);
        $registered = $generator->declarations()['modules']['Admin'] ?? null;
        if (
            $registered !== null &&
            ($previous === null ||
                ($registered['class'] ?? '') !== 'App' . '\\Admin\\AdminModule' ||
                ($registered['manifest'] ?? '') !== 'app/Admin/module.json')
        ) {
            throw new \LogicException('An existing Admin module must not be overwritten.');
        }
        if ($registered === null) {
            $generator->stage('module', 'Admin', []);
        }
        $plan = $generator->changes();
        $create = static function (string $file, string $content) use ($plan, $previous): void {
            if (isset($previous['files'][$file])) {
                $plan->reuse($file, $content, $previous['files'][$file]);
            } else {
                $plan->create($file, $content);
            }
        };
        $scope = $generator->scope('Admin');
        $definition = [
            'kind' => 'admin',
            'controller' => $scope['namespace'] . '\\Controllers\\AdminController',
            'repository' => $scope['namespace'] . '\\Models\\AdminData',
            'database' => 'storage/admin/metadata.sqlite',
            'identity_database' => 'storage/admin/identity.sqlite',
            'asset' => 'public/assets/admin-framework.css',
            'stack' => $stack,
            ...$selection
        ];
        $create(
            'app/Admin/Controllers/AdminController.php',
            <<<'COREVIA_TEMPLATE'
            <?php

            declare(strict_types=1);
            namespace App\Admin\Controllers;
            final class AdminController extends \Corevia\Auth\AdminPanel {}

            COREVIA_TEMPLATE
        );
        $create(
            'app/Admin/Models/AdminData.php',
            <<<'COREVIA_TEMPLATE'
            <?php

            declare(strict_types=1);
            namespace App\Admin\Models;
            final class AdminData extends \Corevia\Auth\AdminRepository {}

            COREVIA_TEMPLATE
        );
        $create('resources/views/admin/page.php', self::page());
        $create(
            'resources/views/admin/login.php',
            (string) file_get_contents(
                FrameworkResources::root() . '/packages/auth/resources/views/admin/login.php'
            )
        );
        foreach (
            ['auth.css' => 'admin-framework.css', 'auth-LICENSES.txt' => 'admin-LICENSES.txt']
            as $source => $destination
        ) {
            $path = FrameworkResources::root() . '/starters/auth/assets/' . $stack . '/' . $source;
            $create('public/assets/' . $destination, (string) file_get_contents($path));
        }
        $create(
            'app/Admin/database/admin-migrations/0001_admin_metadata.json',
            json_encode(
                [
                    'id' => '0001_admin_metadata',
                    'up' => array_combine(
                        ['sqlite', 'mysql', 'pgsql'],
                        array_map(AdminRepository::schema(...), ['sqlite', 'mysql', 'pgsql'])
                    ),
                    'down' => array_fill_keys(
                        ['sqlite', 'mysql', 'pgsql'],
                        array_map(static fn($table) => 'DROP TABLE ' . $table, [
                            'cv_admin_audit',
                            'cv_admin_settings',
                            'cv_admin_roles',
                            'cv_admin_users',
                            'cv_admin_mutex'
                        ])
                    )
                ],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ) . "\n"
        );
        $create(
            'routes/generated/admin.json',
            json_encode(
                $definition,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ) . "\n"
        );
        $routeReference = ['file' => 'routes/generated/admin.json', 'module' => 'Admin'];
        $oldReference = $generator->declarations()['routes']['admin'] ?? null;
        if ($oldReference === null) {
            $generator->declare('routes', 'admin', $routeReference);
        } elseif ($previous === null || $oldReference !== $routeReference) {
            throw new \LogicException(
                'An existing admin route declaration must not be overwritten.'
            );
        }
        // Check the existing application before writing any owned files or opening databases.
        if (!$preview && $previous === null) {
            $runtime = (new Console($this->basePath))->bootstrap();
            try {
                foreach ($runtime['router']->routes() as $route) {
                    if (
                        $previous === null &&
                        ($route['path'] === '/admin' || str_starts_with($route['path'], '/admin/'))
                    ) {
                        throw new \LogicException('The /admin route namespace is already in use.');
                    }
                }
            } finally {
                $runtime['app']->shutdown();
            }
        }
        if ($preview) {
            return $generator->finish(true);
        }
        foreach (['storage/admin/metadata.sqlite', 'storage/admin/identity.sqlite'] as $relative) {
            $path = ApplicationFiles::path($this->basePath, $relative);
            if (is_file($path) && !is_file($this->receiptPath())) {
                throw new \LogicException(
                    'An existing private admin database has no installation receipt; refusing to adopt it.'
                );
            }
        }
        if ($definition['metadata_connection'] !== null && $previous === null) {
            AdminConnections::refuseExisting(AdminConnections::open($this->basePath, $definition));
            if (!is_file($this->basePath . '/config/auth.php')) {
                AdminConnections::refuseExisting(
                    AdminConnections::open($this->basePath, $definition, true),
                    true
                );
            }
        }
        $loginOrigin = null;
        $receipt = [
            'format' => 1,
            'stage' => 'prepared',
            'files' => $previous['files'] ?? [],
            'configuration' => ['stack' => $stack, ...$selection]
        ];
        try {
            $result = $generator->finish(false, function () use (
                $credentials,
                $definition,
                $appearance,
                &$receipt,
                $plan,
                &$loginOrigin
            ): void {
                foreach ($plan->apply(true)['files'] as $file) {
                    if ($file !== 'config/scaffolds.json') {
                        $receipt['files'][$file] = hash_file(
                            'sha256',
                            ApplicationFiles::path($this->basePath, $file, true)
                        );
                    }
                }
                $this->save($receipt);
                $directory = ApplicationFiles::path($this->basePath, 'storage/admin');
                if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                    throw new \RuntimeException('Cannot create private admin storage.');
                }
                $db = AdminConnections::open($this->basePath, $definition, create: true);
                (new MigrationRunner($db, 'cv_admin_migrations'))->up(
                    $this->basePath . '/app/Admin/database/admin-migrations'
                );
                $metadataStore = new AdminRepository($db);
                $metadataStore->initialize();
                if ($appearance !== []) {
                    $metadataStore->saveSettings($appearance);
                }
                $receipt['stage'] = 'schema_ready';
                $this->save($receipt);
                if (!is_file($this->basePath . '/config/auth.php')) {
                    $store = new SqlAuthStore(
                        AdminConnections::open($this->basePath, $definition, true, true),
                        'cv_admin_auth'
                    );
                    $store->migrate();
                }
                $runtime = (new Console($this->basePath))->bootstrap();
                try {
                    $routes = $runtime['router']->routes();
                    if (!in_array('/admin/login', array_column($routes, 'path'), true)) {
                        throw new \LogicException(
                            'Admin routes did not boot in the selected profile.'
                        );
                    }
                    $app = $runtime['app'];
                    $loginOrigin = $app->container->get(AuthService::class)->origin;
                    $store = $app->container->get(IdentityStore::class);
                    if (!($store instanceof \Corevia\Auth\IdentityDirectory)) {
                        throw new \LogicException(
                            'The existing identity adapter must implement IdentityDirectory before admin installation.'
                        );
                    }
                    $data = $app->container->get(AdminRepository::class);
                    if ($store instanceof SqlAuthStore) {
                        $store->migrate();
                    }
                    $existing = $store->findUser($credentials['email']);
                    if (
                        $existing !== null &&
                        !password_verify($credentials['password'], $existing['password_hash'])
                    ) {
                        throw new \LogicException(
                            'This email belongs to an existing account. Supply its current password to adopt it; credentials will not be overwritten.'
                        );
                    }
                    $user =
                        $existing ??
                        ($store->createUser(
                            $credentials['email'],
                            $credentials['name'],
                            AuthService::passwordHash(
                                $credentials['password'],
                                $credentials['password']
                            )
                        ) ??
                            throw new \RuntimeException(
                                'Unable to create the first administrator.'
                            ));
                    $receipt['first_admin_id'] = $user['id'];
                    $receipt['stage'] = 'account_created';
                    $this->save($receipt);
                    if (($store->state('user:' . $user['id'])['disabled'] ?? false) === true) {
                        throw new \LogicException(
                            'An existing disabled account cannot be promoted by installation. Re-enable it through its existing administrative policy first.'
                        );
                    }
                    $current = $store->state('user:' . $user['id'])['roles'] ?? [];
                    $app->container
                        ->get(Gate::class)
                        ->assign(
                            $user['id'],
                            array_values(array_unique([...$current, 'superadmin']))
                        );
                    $data->locked(function () use ($data, $user): void {
                        $data->saveMember($user, ['superadmin'], true);
                        $data->audit($user['id'], 'admin.install', $user['id']);
                    });
                    $receipt['stage'] = 'complete';
                    $this->save($receipt);
                } finally {
                    $runtime['app']->shutdown();
                }
            });
        } catch (\Throwable $error) {
            $stage = $receipt['stage'] ?? 'preflight';
            $reason = '';
            foreach (
                [
                    'This email belongs to an existing account.',
                    'An existing disabled account cannot be promoted',
                    'The existing identity adapter must implement IdentityDirectory'
                ]
                as $prefix
            ) {
                if (str_starts_with($error->getMessage(), $prefix)) {
                    $reason = ' ' . $error->getMessage();
                    break;
                }
            }
            throw new \RuntimeException(
                'Admin installation stopped at stage ' .
                    $stage .
                    '. Owned source changes were rolled back where unchanged. Private database/identity state is retained; inspect admin:status and resume with verified credentials.' .
                    $reason,
                0,
                $error
            );
        }
        return [
            ...$result,
            'installed' => true,
            'stage' => 'complete',
            'login_path' => '/admin/login',
            'login_url' => $loginOrigin . '/admin/login',
            'stack' => $stack,
            'metadata_driver' => $selection['metadata_driver'],
            'credentials_in_output' => false,
            'schema_applied' => true,
            'existing_auth_preserved' => is_file($this->basePath . '/config/auth.php')
        ];
    }

    private function save(array $receipt): void
    {
        $path = $this->receiptPath();
        $temporary = $path . '.' . bin2hex(random_bytes(8));
        if (
            file_put_contents(
                $temporary,
                json_encode(
                    $receipt,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
                ) . "\n",
                LOCK_EX
            ) === false ||
            !chmod($temporary, 0600) ||
            !rename($temporary, $path)
        ) {
            if (is_file($temporary)) {
                unlink($temporary);
            }
            throw new \RuntimeException('Cannot write the private installation receipt.');
        }
    }

    private function credentials(array $options): array
    {
        $input = PrivateInput::read($options, [
            'name' => 'Administrator name',
            'email' => 'Administrator email',
            'password' => 'Administrator password'
        ]);
        if (
            !is_array($input) ||
            array_diff(array_keys($input), ['name', 'email', 'password']) ||
            !is_string($input['name'] ?? null) ||
            preg_match('//u', $input['name']) !== 1 ||
            trim($input['name']) === '' ||
            strlen($input['name']) > 320 ||
            preg_match('/[\x00-\x1f\x7f]/', $input['name']) ||
            !is_string($input['email'] ?? null) ||
            strlen($input['email']) > 254 ||
            !filter_var($input['email'], FILTER_VALIDATE_EMAIL)
        ) {
            throw new \InvalidArgumentException(
                'Provide a valid administrator name, email and password using private input.'
            );
        }
        AuthService::passwordHash($input['password'] ?? null, $input['password'] ?? null);
        $input['name'] = trim($input['name']);
        $input['email'] = strtolower(trim($input['email']));
        return $input;
    }

    private static function page(): string
    {
        return (string) file_get_contents(
            FrameworkResources::root() . '/packages/auth/resources/views/admin/page.php'
        );
    }
}
