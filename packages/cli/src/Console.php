<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Realtime\{Server, SocketBroadcaster};
use Corevia\Core\{ConfigRepository, JobQueue, Version};
use Corevia\Core\{ApplicationArtifact, CanonicalJson, FrameworkResources};
use Corevia\Protocol\{ContractGenerator, ContractManifest};
use Corevia\Persistence\{DatabaseManager, SqlConnection, SqlRunStore};

final readonly class Console
{
    public function __construct(private string $basePath) {}

    /** Existing audited CLI composition boundary; callers must shut down the returned app. */
    public function bootstrap(): array
    {
        $path = \Corevia\Core\ApplicationFiles::path($this->basePath, 'config/runtime.php', true);
        $bootstrap = require $path;
        if (!is_callable($bootstrap)) {
            throw new \LogicException('Runtime configuration must return a bootstrap callable.');
        }
        return $bootstrap($this->basePath);
    }

    public function run(array $argv): int
    {
        $options = [];
        $authDiagnosis = null;
        $doctorDiagnosis = null;
        try {
            $frameworkVersion = in_array($argv[1] ?? '', ['--version', '-V'], true);
            [$arguments, $options] = CommandCatalog::parse($argv, $this->basePath);
            $command = array_shift($arguments);
            $argv = [$argv[0], $command, ...$arguments];
            if ($frameworkVersion) {
                echo 'Corevia ' . Version::VERSION . PHP_EOL;
                return 0;
            }
            if (
                in_array(
                    $command,
                    [
                        'admin:user:create',
                        'admin:user:list',
                        'admin:user:reset-password',
                        'admin:user:unlock',
                        'admin:user:status'
                    ],
                    true
                )
            ) {
                $this->print((new AdminUsers($this->basePath))->run($command, $options));
                return 0;
            }
            if (in_array($command, ['admin:install', 'starter:admin', 'admin:status'], true)) {
                $installer = new AdminInstaller($this->basePath);
                $this->print(
                    $command === 'admin:status'
                        ? $installer->status()
                        : $installer->install($options)
                );
                return 0;
            }
            if ($command === 'list' || $command === 'help') {
                echo CommandCatalog::help(
                    $this->basePath,
                    $command === 'help' ? $argv[2] ?? null : null
                );
                return 0;
            }
            $extension =
                \Corevia\Core\ApplicationFiles::manifest($this->basePath)['commands'][$command] ??
                null;
            if ($extension !== null) {
                $class = \Corevia\Core\ApplicationFiles::applicationClass(
                    $this->basePath,
                    $extension['class']
                );
                if (!is_subclass_of($class, ApplicationCommand::class)) {
                    throw new \InvalidArgumentException(
                        'Command class must implement ApplicationCommand.'
                    );
                }
                $bootstrap = require $this->basePath . '/config/runtime.php';
                $runtime = $bootstrap($this->basePath);
                $app = $runtime['app'];
                $output = $app->scope(
                    'cli',
                    fn() => $app->container
                        ->get($class)
                        ->run(new CommandInput($arguments, $options))
                );
                if (is_int($output)) {
                    return $output;
                }
                $this->print($output);
                return 0;
            }
            if (in_array($command, ['test:app', 'seed:run'], true)) {
                if (
                    $command === 'seed:run' &&
                    (getenv('APP_ENV') ?: 'development') === 'production'
                ) {
                    throw new \LogicException(
                        'Development seed examples cannot run in production.'
                    );
                }
                $bootstrap = require $this->basePath . '/config/runtime.php';
                $runtime = $bootstrap($this->basePath);
                $app = $runtime['app'];
                try {
                    \Corevia\Persistence\GeneratedData::bind($app);
                    $runtime['router']->routes();
                    $section = $command === 'test:app' ? 'tests' : 'seeders';
                    $entries = \Corevia\Core\ApplicationFiles::manifest($this->basePath)[$section];
                    if (isset($argv[2])) {
                        $entries = [
                            $argv[2] =>
                                $entries[$argv[2]] ??
                                throw new \InvalidArgumentException(
                                    'Unknown application declaration.'
                                )
                        ];
                    }
                    $results = [];
                    foreach ($entries as $name => $entry) {
                        $class = \Corevia\Core\ApplicationFiles::applicationClass(
                            $this->basePath,
                            $entry['class'] ?? ''
                        );
                        $results[$name] =
                            $command === 'test:app'
                                ? $class::run()
                                : $app->container->get($class)->run();
                    }
                    $this->print(['passed' => true, 'results' => $results]);
                    return 0;
                } finally {
                    $app->shutdown();
                }
            }
            if (in_array($command, ['migration:status', 'migration:up', 'migration:down'], true)) {
                $this->print(MigrationPaths::run($this->basePath, $command, $options));
                return 0;
            }
            if (
                in_array(
                    $command,
                    array_map(static fn($kind) => 'make:' . $kind, [
                        'controller',
                        'model',
                        'view',
                        'layout',
                        'request',
                        'middleware',
                        'route',
                        'service',
                        'job',
                        'command',
                        'test',
                        'seeder',
                        'factory',
                        'policy',
                        'resource',
                        'component',
                        'crud'
                    ]),
                    true
                )
            ) {
                $this->print(
                    (new MvcGenerator($this->basePath))->generate(
                        substr($command, 5),
                        $argv[2] ?? '',
                        $options
                    )
                );
                return 0;
            }
            if (
                in_array($command, ['make:module', 'make:migration'], true) ||
                (in_array($command, ['make:action', 'make:flow'], true) &&
                    isset($options['module']))
            ) {
                $this->print(
                    (new ScaffoldGenerator($this->basePath))->generate(
                        substr($command, 5),
                        $argv[2] ?? '',
                        $options
                    )
                );
                return 0;
            }
            if ($command === 'flow:validate') {
                $bootstrap = require $this->basePath . '/config/runtime.php';
                $runtime = $bootstrap($this->basePath);
                try {
                    $report = $runtime['app']->flowDiagnostics($argv[2] ?? null);
                    $this->print($report);
                    return $report['valid'] ? 0 : 1;
                } finally {
                    $runtime['app']->shutdown();
                }
            }
            if ($command === 'openapi:export') {
                $bootstrap = require $this->basePath . '/config/runtime.php';
                $runtime = $bootstrap($this->basePath);
                try {
                    $this->print(
                        \Corevia\Http\OpenApi::generate(
                            $runtime['router'],
                            $options['title'] ?? 'Application API',
                            $options['version'] ?? '1.0.0'
                        )
                    );
                    return 0;
                } finally {
                    $runtime['app']->shutdown();
                }
            }
            if ($command === 'app:upgrade') {
                if (
                    array_diff(array_keys($options), [
                        'from',
                        'output',
                        'runtime-path',
                        'offline',
                        'dry-run'
                    ])
                ) {
                    throw new \InvalidArgumentException('Unknown staged upgrade option.');
                }
                $this->print(
                    ApplicationUpgrade::stage(
                        $options['from'] ?? $this->basePath,
                        $options['output'] ??
                            throw new \InvalidArgumentException(
                                'Provide --output for a separate replacement.'
                            ),
                        $options['runtime-path'] ?? FrameworkResources::root(),
                        isset($options['offline']),
                        isset($options['dry-run'])
                    )
                );
                return 0;
            }
            if ($command === 'app:new') {
                if (
                    array_diff(array_keys($options), [
                        'features',
                        'stack',
                        'database',
                        'dry-run',
                        'runtime-path'
                    ])
                ) {
                    throw new \InvalidArgumentException('Unknown application installer option.');
                }
                $this->print(
                    ApplicationInstaller::create(
                        $argv[2] ??
                            throw new \InvalidArgumentException(
                                'Provide a new application directory.'
                            ),
                        explode(',', $options['features'] ?? 'web'),
                        $options['stack'] ?? 'bootstrap',
                        $options['database'] ?? 'json',
                        isset($options['dry-run']),
                        $options['runtime-path'] ?? null
                    )
                );
                return 0;
            }
            if ($command === 'extension:check') {
                $path =
                    $argv[2] ??
                    throw new \InvalidArgumentException('Provide an extension catalog JSON file.');
                $wire = file_get_contents($path, false, null, 0, 262145);
                if ($wire === false || strlen($wire) > 262144) {
                    throw new \InvalidArgumentException(
                        'Extension catalog exceeds its size limit.'
                    );
                }
                $catalog = json_decode($wire, true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($catalog)) {
                    throw new \InvalidArgumentException(
                        'Extension catalog must be an object keyed by ID.'
                    );
                }
                $this->print(
                    FeatureResolver::resolve(
                        isset($options['features'])
                            ? explode(',', $options['features'])
                            : array_keys($catalog),
                        $catalog
                    )
                );
                return 0;
            }
            if ($command === 'starter:upgrade') {
                if (array_diff(array_keys($options), ['path'])) {
                    throw new \InvalidArgumentException(
                        'Only --path is supported; starter upgrades are preview-only.'
                    );
                }
                $this->print(StarterUpgradePlanner::plan($options['path'] ?? $this->basePath));
                return 0;
            }
            if ($command === 'hosting:prepare') {
                if (array_diff(array_keys($options), ['target', 'output', 'dry-run'])) {
                    throw new \InvalidArgumentException('Unknown hosting recipe option.');
                }
                $this->print(
                    HostingPreset::prepare(
                        $this->basePath,
                        $options['target'] ?? 'shared',
                        $options['output'] ?? 'hosting-preview',
                        isset($options['dry-run'])
                    )
                );
                return 0;
            }
            if ($command === 'hosting:check') {
                if (array_diff(array_keys($options), ['target', 'requirements', 'public-path'])) {
                    throw new \InvalidArgumentException('Unknown hosting diagnostic option.');
                }
                $policy = [];
                if (isset($options['requirements'])) {
                    $path = $options['requirements'];
                    if (!is_file($path) || !is_readable($path) || filesize($path) > 65536) {
                        throw new \InvalidArgumentException(
                            'Hosting requirements must be a readable JSON file up to 64KiB.'
                        );
                    }
                    $wire = file_get_contents($path, false, null, 0, 65537);
                    if ($wire === false || strlen($wire) > 65536) {
                        throw new \InvalidArgumentException(
                            'Hosting requirements exceed the readable size limit.'
                        );
                    }
                    $value = json_decode($wire, false, 32, JSON_THROW_ON_ERROR);
                    if (!($value instanceof \stdClass)) {
                        throw new \InvalidArgumentException(
                            'Hosting requirements must be a JSON object.'
                        );
                    }
                    $policy = json_decode($wire, true, 32, JSON_THROW_ON_ERROR);
                }
                $report = HostingInspector::inspect(
                    $this->basePath,
                    $options['target'] ?? 'shared',
                    $policy,
                    $options['public-path'] ?? null
                );
                $this->print($report);
                return $report['blocked'] ? 1 : 0;
            }
            if ($command === 'starter:ai') {
                $this->print(
                    (new AiStarterInstaller(FrameworkResources::root()))->install(
                        $options['path'] ?? $this->basePath,
                        isset($options['dry-run'])
                    )
                );
                return 0;
            }
            if ($command === 'release:check') {
                $report = ReleaseReadiness::report($this->basePath);
                $this->print($report);
                return $report['ready'] ? 0 : 1;
            }
            if ($command === 'deploy:check') {
                $auth = is_file($this->basePath . '/config/auth.php')
                    ? require $this->basePath . '/config/auth.php'
                    : [];
                $ai = is_file($this->basePath . '/config/ai.php')
                    ? require $this->basePath . '/config/ai.php'
                    : [];
                $report = DeploymentInspector::inspect(
                    $this->basePath,
                    $auth,
                    $ai,
                    isset($options['multi-host'])
                );
                $this->print($report);
                return $report['ready'] ? 0 : 1;
            }
            if (
                in_array(
                    $command,
                    [
                        'coordination:migrate',
                        'queue:status',
                        'queue:dispatch',
                        'queue:work',
                        'queue:failed',
                        'queue:show',
                        'queue:retry',
                        'queue:cancel'
                    ],
                    true
                )
            ) {
                if (
                    $command === 'queue:work' &&
                    array_diff(array_keys($options), [
                        'once',
                        'max',
                        'budget-ms',
                        'lease',
                        'job-budget-ms'
                    ])
                ) {
                    throw new \InvalidArgumentException('Unknown queue worker option.');
                }
                $config = ConfigRepository::load(
                    $this->basePath . '/config/settings',
                    getenv('APP_ENV') ?: 'development'
                );
                $manager = new DatabaseManager($config->get('database', []));
                $connection = $config->get('queue.connection');
                if (
                    $connection === null &&
                    $config->get(
                        'database.connections.' .
                            $config->get('database.default', 'json') .
                            '.driver'
                    ) === 'json'
                ) {
                    $connection = 'sqlite';
                }
                $queue = new \Corevia\Persistence\SqlCoordinator(
                    $manager->sql($connection),
                    $config->get('queue.prefix', 'cv_work')
                );
                try {
                    if ($command === 'coordination:migrate') {
                        $queue->migrate();
                        $this->print(['migrated' => true]);
                    } elseif ($command === 'queue:status') {
                        $this->print($queue->status());
                    } elseif ($command === 'queue:failed') {
                        $input = new CommandInput([], $options);
                        $this->print($queue->inspect('dead', $input->integer('limit', 50, 1, 100)));
                    } elseif ($command === 'queue:show') {
                        $this->print(
                            $queue->describe($argv[2]) ??
                                throw new \OutOfBoundsException('Job not found.')
                        );
                    } elseif ($command === 'queue:retry') {
                        if (!$queue->retryDead($argv[2], $queue->clock())) {
                            throw new \LogicException('Only an unexpired dead job can be retried.');
                        }
                        $this->print([
                            'id' => $argv[2],
                            'retried' => true,
                            'operation_key_preserved' => true
                        ]);
                    } elseif ($command === 'queue:cancel') {
                        $result = $queue->cancel($argv[2], $queue->clock());
                        if ($result['status'] === 'not_found') {
                            throw new \OutOfBoundsException('Job not found.');
                        }
                        $this->print($result);
                    } elseif ($command === 'queue:dispatch') {
                        if (!isset($options['idempotent'])) {
                            throw new \InvalidArgumentException(
                                'Explicit --idempotent is required for automatic retry.'
                            );
                        }
                        $file =
                            $options['input'] ??
                            throw new \InvalidArgumentException(
                                'Provide --input=private-json-file.'
                            );
                        if (!is_file($file) || filesize($file) > 1048576) {
                            throw new \InvalidArgumentException(
                                'Input must be a JSON file <=1 MiB.'
                            );
                        }
                        $input = json_decode(
                            file_get_contents($file),
                            true,
                            64,
                            JSON_THROW_ON_ERROR
                        );
                        if (!is_array($input)) {
                            throw new \InvalidArgumentException(
                                'Input must be an object or array.'
                            );
                        }
                        $this->print([
                            'job_id' => $queue->dispatch(
                                $argv[2] ?? '',
                                $input,
                                true,
                                $queue->clock()
                            )
                        ]);
                    } else {
                        $runtime = null;
                        $scopes = new \Corevia\Core\ScopeManager();
                        try {
                            if (
                                \Corevia\Core\ApplicationFiles::manifest($this->basePath)[
                                    'jobs'
                                ] !== []
                            ) {
                                $bootstrap = require $this->basePath . '/config/runtime.php';
                                $runtime = $bootstrap($this->basePath);
                                $scopes = $runtime['app']->scopes;
                            }
                            $handlers = is_file($this->basePath . '/routes/jobs.php')
                                ? require $this->basePath . '/routes/jobs.php'
                                : [];
                            if (is_callable($handlers)) {
                                $handlers = $handlers($queue, $scopes);
                            }
                            if (!is_array($handlers)) {
                                throw new \LogicException(
                                    'Queue routes must return a handler map.'
                                );
                            }
                            if ($runtime !== null) {
                                $handlers = GeneratedJobs::handlers($runtime['app'], $handlers);
                            }
                            $input = new CommandInput([], $options);
                            $maximum = isset($options['once'])
                                ? 1
                                : $input->integer('max', 100, 1, 1000);
                            $lease = $input->integer('lease', 120, 10, 3600);
                            $jobBudget = isset($options['job-budget-ms'])
                                ? $input->integer('job-budget-ms', 1, 1, 3600000)
                                : null;
                            $budget = isset($options['budget-ms'])
                                ? $input->integer('budget-ms', 1, 1, 3600000)
                                : null;
                            $worker = new \Corevia\Core\JobWorker(
                                $queue,
                                $scopes,
                                $handlers,
                                $lease,
                                $jobBudget
                            );
                            $this->print(
                                WorkerLoop::run(fn() => $worker->once(), $maximum, $budget)
                            );
                        } finally {
                            if ($runtime !== null) {
                                $runtime['app']->shutdown();
                            }
                        }
                    }
                } finally {
                    $manager->disconnect();
                }
                return 0;
            }
            if (
                in_array($command, ['mail:work', 'mail:status', 'mail:migrate', 'auth:roles'], true)
            ) {
                $file = $this->basePath . '/config/auth.php';
                if (!is_file($file)) {
                    throw new \LogicException('Install an auth starter first.');
                }
                $settings = require $file;
                if ($command === 'auth:roles') {
                    if (!array_key_exists('set', $options)) {
                        throw new \InvalidArgumentException(
                            'Provide --set=role[,role] or an explicit empty --set= to revoke roles.'
                        );
                    }
                    $environment = getenv('APP_ENV') ?: 'development';
                    $configuration = ConfigRepository::load(
                        $this->basePath . '/config/settings',
                        $environment
                    );
                    $manager = new DatabaseManager($configuration->get('database', []));
                    try {
                        $store = \Corevia\Auth\AuthStores::configured($settings, $manager);
                        $email = strtolower(trim($options['email'] ?? ''));
                        $user =
                            $store->findUser($email) ??
                            throw new \InvalidArgumentException('Account not found.');
                        $roles =
                            ($options['set'] ?? '') === '' ? [] : explode(',', $options['set']);
                        (new \Corevia\Auth\Gate($store, $settings['roles']))->assign(
                            $user['id'],
                            $roles,
                            $options['tenant'] ?? null
                        );
                        $this->print(['updated' => true, 'sessions_revoked' => true]);
                    } finally {
                        $manager->disconnect();
                    }
                    return 0;
                }
                $delivery = $settings['delivery'] ?? null;
                if (!in_array($delivery, ['smtp', 'sqlsmtp'], true)) {
                    throw new \LogicException('Configure smtp or sqlsmtp delivery first.');
                }
                if ($delivery === 'sqlsmtp') {
                    $config = ConfigRepository::load(
                        $this->basePath . '/config/settings',
                        getenv('APP_ENV') ?: 'development'
                    );
                    $queue = \Corevia\Auth\SqlMailQueue::configured(
                        $settings,
                        new DatabaseManager($config->get('database', []))
                    );
                } else {
                    $queue = \Corevia\Auth\MailQueue::configured($settings);
                }
                if ($command === 'mail:migrate') {
                    if (!($queue instanceof \Corevia\Auth\SqlMailQueue)) {
                        throw new \LogicException('Only shared SQL mail requires migration.');
                    }
                    $queue->migrate();
                    $this->print(['migrated' => true]);
                    return 0;
                }
                if ($command === 'mail:status') {
                    $this->print($queue->status());
                    return 0;
                }
                $maximum = isset($options['once'])
                    ? 1
                    : filter_var($options['max'] ?? 100, FILTER_VALIDATE_INT);
                if ($maximum === false || $maximum < 1 || $maximum > 1000) {
                    throw new \InvalidArgumentException('Choose --max=1..1000 or --once.');
                }
                $results = [];
                for ($index = 0; $index < $maximum; $index++) {
                    $result = $queue->workOnce();
                    if ($result['status'] === 'empty') {
                        break;
                    }
                    $results[] = $result;
                }
                $this->print(['processed' => $results]);
                return 0;
            }
            if (in_array($command, ['auth:migrate', 'auth:outbox'], true)) {
                $file = $this->basePath . '/config/auth.php';
                if (!is_file($file)) {
                    throw new \LogicException('Install an auth starter first.');
                }
                $settings = require $file;
                if ($command === 'auth:migrate') {
                    if (in_array($settings['driver'] ?? 'json', ['json', 'mongodb'], true)) {
                        $this->print([
                            'store' => $settings['driver'] ?? 'json',
                            'migration_required' => false
                        ]);
                        return 0;
                    }
                    if ($settings['driver'] !== 'sql') {
                        throw new \LogicException('Choose json or sql auth storage.');
                    }
                    $environment = getenv('APP_ENV') ?: 'development';
                    $configuration = ConfigRepository::load(
                        $this->basePath . '/config/settings',
                        $environment
                    );
                    $manager = new DatabaseManager($configuration->get('database', []));
                    try {
                        (new \Corevia\Auth\SqlAuthStore(
                            $manager->sql($settings['connection'] ?? null),
                            $settings['prefix'] ?? 'cv_auth'
                        ))->migrate();
                    } finally {
                        $manager->disconnect();
                    }
                    $this->print(['store' => 'sql', 'migrated' => true]);
                    return 0;
                }
                if (
                    getenv('APP_ENV') === 'production' ||
                    ($settings['delivery'] ?? 'disabled') !== 'preview'
                ) {
                    throw new \LogicException(
                        'Private outbox inspection is only available for development preview delivery.'
                    );
                }
                $directory = $settings['outbox'];
                if (is_link($directory)) {
                    throw new \RuntimeException('Outbox inspection cannot follow a symlink.');
                }
                $records = [];
                foreach (glob($directory . '/*.json') ?: [] as $path) {
                    if (is_link($path) || filesize($path) > 8192) {
                        throw new \RuntimeException('Invalid outbox record.');
                    }
                    $data = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
                    $records[basename($path)] = [
                        'file' => basename($path),
                        'recipient' => $data['recipient'],
                        'purpose' => $data['purpose'],
                        'expires' => $data['expires']
                    ];
                }
                if (isset($options['show'])) {
                    $name = $options['show'];
                    if (!preg_match('/^[a-f0-9]{32}\.json$/D', $name) || !isset($records[$name])) {
                        throw new \InvalidArgumentException('Choose a file listed by auth:outbox.');
                    }
                    $data = json_decode(
                        file_get_contents($directory . '/' . $name),
                        true,
                        32,
                        JSON_THROW_ON_ERROR
                    );
                    if ($data['expires'] <= time()) {
                        throw new \LogicException(
                            'This preview link has expired. Request another link.'
                        );
                    }
                    $this->print($data);
                } else {
                    $this->print(array_values($records));
                }
                return 0;
            }
            if ($command === 'starter:auth') {
                $this->print(
                    (new StarterInstaller(FrameworkResources::root()))->install(
                        $options['stack'] ?? 'bootstrap',
                        $options['path'] ?? $this->basePath,
                        isset($options['dry-run']),
                        isset($options['check'])
                    )
                );
                return 0;
            }
            if ($command === 'profile:list') {
                $this->print(\Corevia\Core\RuntimeProfile::presets());
                return 0;
            }
            if ($command === 'profile:show') {
                $bootstrap = require $this->basePath . '/config/runtime.php';
                $runtime = $bootstrap($this->basePath);
                $app = $runtime['app'];
                $this->print($app->runtimeProfile());
                return 0;
            }
            if ($command === 'contract:compile') {
                $manifest = ContractManifest::load(
                    $argv[2] ?? throw new \InvalidArgumentException('Provide a contract manifest.')
                );
                $output = $options['output'] ?? $this->basePath . '/contracts/generated';
                (new ContractGenerator($manifest))->write($output, isset($options['check']));
                $this->print([
                    'contract' => $manifest->data()['name'],
                    'fingerprint' => $manifest->fingerprint(),
                    'output' => $output,
                    'checked' => isset($options['check'])
                ]);
                return 0;
            }
            if (
                in_array($command, ['app:graph', 'app:compile', 'app:verify', 'app:inspect'], true)
            ) {
                $environment = getenv('APP_ENV') ?: 'development';
                $storage = getenv('COREVIA_STORAGE') ?: $this->basePath . '/storage';
                if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
                    throw new \RuntimeException('Cannot create private storage.');
                }
                $keyPath = $options['key-file'] ?? $storage . '/build-signing.key';
                $path = $options['output'] ?? $storage . '/application.build.json';
                if ($command !== 'app:graph') {
                    if ($path === $keyPath) {
                        throw new \InvalidArgumentException(
                            'Store the signing key separately from the artifact.'
                        );
                    }
                    if (!is_file($keyPath) && $command === 'app:compile') {
                        $file = fopen($keyPath, 'x+b');
                        if ($file === false) {
                            throw new \RuntimeException('Cannot create private build key.');
                        }
                        try {
                            if (
                                !chmod($keyPath, 0600) ||
                                fwrite($file, bin2hex(random_bytes(32))) !== 64
                            ) {
                                throw new \RuntimeException('Cannot save private build key.');
                            }
                        } finally {
                            fclose($file);
                        }
                    }
                    if (!is_file($keyPath)) {
                        throw new \InvalidArgumentException('Build key is missing.');
                    }
                    $key = file_get_contents($keyPath);
                    if (
                        $command === 'app:compile' &&
                        !is_dir(dirname($path)) &&
                        !mkdir(dirname($path), 0700, true) &&
                        !is_dir(dirname($path))
                    ) {
                        throw new \RuntimeException('Cannot create artifact directory.');
                    }
                    if (
                        realpath($path) !== false &&
                        strcasecmp(realpath($path), realpath($keyPath)) === 0
                    ) {
                        throw new \InvalidArgumentException(
                            'Store the signing key separately from the artifact.'
                        );
                    }
                }
                if ($command === 'app:inspect') {
                    $this->print(ApplicationArtifact::load($path, $key, $environment)->summary());
                    return 0;
                }
                $bootstrap = require $this->basePath . '/config/runtime.php';
                $runtime = $bootstrap($this->basePath, true);
                $app = $runtime['app'];
                if ($command === 'app:graph') {
                    echo CanonicalJson::encode($app->graph()) . PHP_EOL;
                    return 0;
                }
                $sources = ApplicationArtifact::defaultSources($this->basePath);
                if ($command === 'app:compile') {
                    $artifact = ApplicationArtifact::build($app, $environment, $sources, $key);
                    $artifact->write($path);
                } else {
                    $artifact = ApplicationArtifact::load($path, $key, $environment);
                    $artifact->verify($app, $sources, $key);
                }
                $this->print($artifact->summary());
                return 0;
            }
            if (in_array($command, ['route:list', 'db:status', 'db:check', 'db:migrate'], true)) {
                if ($command === 'route:list') {
                    $bootstrap = require $this->basePath .
                        (getenv('COREVIA_PROFILE') || getenv('COREVIA_BUILD_ARTIFACT')
                            ? '/config/runtime.php'
                            : '/config/web.php');
                    $runtime = $bootstrap($this->basePath);
                    $app = $runtime['app'];
                    $app->requireFeature('http');
                    try {
                        $routes = $runtime['router']->routes(true);
                        foreach (['method', 'module', 'name', 'path'] as $filter) {
                            if (!isset($options[$filter])) {
                                continue;
                            }
                            $key = $filter === 'module' ? 'owner' : $filter;
                            $routes = array_values(
                                array_filter(
                                    $routes,
                                    static fn($route) => $filter === 'method'
                                        ? strtoupper($options[$filter]) === $route[$key]
                                        : str_contains(
                                            (string) ($route[$key] ?? ''),
                                            $options[$filter]
                                        )
                                )
                            );
                        }
                        $this->print($routes);
                        return 0;
                    } finally {
                        $app->shutdown();
                    }
                }
                $environment = getenv('APP_ENV') ?: 'development';
                $storage = getenv('COREVIA_STORAGE') ?: $this->basePath . '/storage';
                $configuration = ConfigRepository::load(
                    $this->basePath . '/config/settings',
                    $environment,
                    $storage . '/config-' . $environment . '.json'
                );
                $database = new DatabaseManager($configuration->get('database', []));
                if ($command === 'db:status') {
                    $this->print([
                        'configured' => $database->configured(),
                        'pdo_drivers' => class_exists(\PDO::class)
                            ? \PDO::getAvailableDrivers()
                            : [],
                        'mongodb_extension' => extension_loaded('mongodb')
                    ]);
                    return 0;
                }
                $name = $argv[2] ?? null;
                if ($command === 'db:migrate') {
                    $store = new SqlRunStore($database->sql($name));
                    $store->migrate();
                    echo "Framework run-store tables are ready.\n";
                    return 0;
                }
                $connection = $database->connection($name);
                if ($connection instanceof SqlConnection) {
                    $connection->select('SELECT 1');
                } else {
                    $connection->find('corevia_connection_check', [], 1);
                }
                $this->print(['connected' => true, 'connection' => $name ?? 'default']);
                return 0;
            }
            if ($command === 'about') {
                $this->print([
                    'framework' => 'Corevia',
                    'version' => Version::VERSION,
                    'protocols' => ['1.0', '2.0'],
                    'php' => PHP_VERSION,
                    'database' =>
                        'PDO MySQL/PostgreSQL/SQLite; MongoDB and JSON documents; optional'
                ]);
                return 0;
            }
            if ($command === 'upgrade:check') {
                $report = (new UpgradeScanner())->scan($this->basePath);
                $this->print($report);
                return $report['compatible'] ? 0 : 1;
            }
            if (in_array($command, ['config:cache', 'cache:clear'], true)) {
                $environment = $options['env'] ?? (getenv('APP_ENV') ?: 'development');
                if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $environment)) {
                    throw new \InvalidArgumentException('Invalid environment.');
                }
                $storage = getenv('COREVIA_STORAGE') ?: $this->basePath . '/storage';
                if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
                    throw new \RuntimeException('Cannot create storage.');
                }
                $path = $storage . '/config-' . $environment . '.json';
                if ($command === 'config:cache') {
                    ConfigRepository::load(
                        $this->basePath . '/config/settings',
                        $environment
                    )->cache($path, $environment);
                    echo "Configuration cached for $environment.\n";
                } elseif (is_file($path)) {
                    if (!unlink($path)) {
                        throw new \RuntimeException('Cannot remove config cache.');
                    }
                    echo "Configuration cache cleared for $environment.\n";
                }
                return 0;
            }
            if ($command === 'test') {
                $status = 0;
                $found = false;
                foreach (
                    [
                        'tests/run.php',
                        'tests/v2/kernel.php',
                        'tests/v2/flows.php',
                        'tests/v2/protocol.php',
                        'tests/v2/tooling.php',
                        'tests/v2/upgrade.php',
                        'tests/v2/diagnostics.php',
                        'tests/v2/security.php',
                        'tests/features/databases.php',
                        'tests/features/web.php',
                        'tests/v3/composition.php',
                        'tests/v3/scopes.php',
                        'tests/v3/units.php',
                        'tests/v3/artifact-boot.php',
                        'tests/v3/contracts.php',
                        'tests/v3/profiles.php',
                        'tests/v3/auth.php',
                        'tests/v3/auth-storage.php',
                        'tests/v3/auth-recovery.php',
                        'tests/v3/identity.php',
                        'tests/v3/mail.php',
                        'tests/v3/adapters.php',
                        'tests/v3/distributed.php',
                        'tests/v3/ai.php',
                        'tests/v3/services.php',
                        'tests/v3/release.php',
                        'tests/v3/operations.php',
                        'tests/v4/hosting-presets.php',
                        'tests/v4/workers.php',
                        'tests/v4/data.php',
                        'tests/v4/application-toolkit.php',
                        'tests/v4/api.php',
                        'tests/v4/catalog.php',
                        'tests/v4/tenants.php',
                        'tests/v4/reliability.php',
                        'tests/v4/webhooks.php',
                        'tests/v4/error-privacy.php',
                        'tests/v4/observability.php',
                        'tests/v4/cancellation.php',
                        'tests/v4/scheduler.php',
                        'tests/v4/resilience.php',
                        'tests/v4/connected.php',
                        'tests/v4/sync.php',
                        'tests/v4/ai-platform.php',
                        'tests/v4/knowledge.php',
                        'tests/v4/tools.php',
                        'tests/v4/human-tool-review.php',
                        'tests/v4/audit.php',
                        'tests/v4/service-accounts.php',
                        'tests/v4/account-lifecycle.php',
                        'tests/v4/organization-sso.php',
                        'tests/v4/passkey-storage.php',
                        'tests/v402/data-views.php',
                        'tests/v402/flow-validation.php',
                        'tests/v402/branching.php',
                        'tests/v402/queue.php',
                        'tests/v402/admin-storage.php',
                        'tests/v402/errors.php',
                        'tests/v403/origin.php',
                        'tests/v403/accounts.php',
                        'tests/v403/reliability.php',
                        'tests/v403/privacy.php',
                        'tests/v403/admin-crud.php',
                        'tests/v404/logging.php',
                        'tests/v404/doctor.php',
                        'tests/v404/cli.php',
                        'tests/v404/data.php',
                        'tests/v404/process.php',
                        'tests/v404/passkey-lifecycle.php'
                    ]
                    as $test
                ) {
                    if (!is_file($this->basePath . '/' . $test)) {
                        if (is_dir($this->basePath . '/packages/core/src')) {
                            throw new \LogicException(
                                'Missing framework test entry point: ' . $test
                            );
                        }
                        continue;
                    }
                    $found = true;
                    $code = $this->nativePhp([$this->basePath . '/' . $test]);
                    if ($code !== 0) {
                        $status = 1;
                    }
                }
                if (\Corevia\Core\ApplicationFiles::manifest($this->basePath)['tests'] !== []) {
                    $found = true;
                    if ($this->run([$argv[0], 'test:app']) !== 0) {
                        $status = 1;
                    }
                }
                if (!$found) {
                    throw new \LogicException(
                        'No test entry point found. Add tests/run.php to your application.'
                    );
                }
                return $status;
            }
            if ($command === 'update:check') {
                if (isset($options['offline'])) {
                    $this->print([
                        'current' => Version::VERSION,
                        'available' => null,
                        'checked' => false,
                        'message' =>
                            'Offline mode; use Composer to review and install updates explicitly.'
                    ]);
                    return 0;
                }
                passthru(
                    'composer outdated --direct --format=json --working-dir=' .
                        escapeshellarg($this->basePath),
                    $code
                );
                return $code;
            }
            if (str_starts_with($command, 'make:')) {
                return $this->generate(
                    substr($command, 5),
                    $argv[2] ?? '',
                    isset($options['dry-run'])
                );
            }
            if ($command === 'serve') {
                $profile = getenv('COREVIA_PROFILE') ?: null;
                if (!$profile && ($artifactPath = getenv('COREVIA_BUILD_ARTIFACT'))) {
                    $keyPath = getenv('COREVIA_BUILD_KEY_FILE');
                    if (!$keyPath || !is_file($keyPath)) {
                        throw new \RuntimeException('A separate build key file is required.');
                    }
                    $profile = ApplicationArtifact::load(
                        $artifactPath,
                        file_get_contents($keyPath),
                        getenv('APP_ENV') ?: 'development'
                    )
                        ->configuration()
                        ->get('runtime.profile');
                }
                if (
                    $profile &&
                    !in_array('http', \Corevia\Core\RuntimeProfile::featuresFor($profile), true)
                ) {
                    throw new \LogicException(
                        'Runtime profile ' . $profile . ' does not enable http.'
                    );
                }
                $host = $options['host'] ?? '127.0.0.1';
                if (!filter_var($host, FILTER_VALIDATE_IP) && $host !== 'localhost') {
                    throw new \InvalidArgumentException('Host must be an IP address or localhost.');
                }
                $port = $this->port($options['port'] ?? '8081');
                $configured = getenv('APP_URL');
                $origin = \Corevia\Http\WebOrigin::forServe(
                    $host,
                    $port,
                    $configured === false ? null : $configured
                );
                if (
                    AuthDiagnostics::inspect($this->basePath)['installed'] &&
                    strtolower(getenv('APP_ENV') ?: 'development') === 'production' &&
                    (!is_string($configured) ||
                        $configured === '' ||
                        !str_starts_with($origin, 'https://'))
                ) {
                    throw new \LogicException(
                        'Set an explicit HTTPS APP_URL for production. php corevia serve is a development server.'
                    );
                }
                \Corevia\Http\TrustedProxy::configured();
                $previous = getenv('APP_URL');
                putenv('APP_URL=' . $origin);
                fwrite(
                    STDERR,
                    'Corevia browser origin: ' .
                        $origin .
                        ' (APP_URL); use this exact address for session/CSRF forms.' .
                        PHP_EOL
                );
                $listener = (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;
                try {
                    $status = $this->nativePhp([
                        '-S',
                        $listener,
                        '-t',
                        $this->basePath . '/public',
                        $this->basePath . '/public/index.php'
                    ]);
                } finally {
                    putenv($previous === false ? 'APP_URL' : 'APP_URL=' . $previous);
                }
                return $status;
            }
            if ($command === 'doctor') {
                $authDiagnosis = AuthDiagnostics::inspect($this->basePath);
                $doctorDiagnosis = DoctorDiagnostics::inspect($this->basePath, $authDiagnosis);
                if (!$authDiagnosis['healthy'] || !$doctorDiagnosis['healthy']) {
                    $this->print([
                        'healthy' => false,
                        'authentication' => $authDiagnosis,
                        'diagnostics' => $doctorDiagnosis
                    ]);
                    return 1;
                }
            }
            $bootstrap = require $this->basePath .
                (getenv('COREVIA_PROFILE') || getenv('COREVIA_BUILD_ARTIFACT')
                    ? '/config/runtime.php'
                    : '/config/bootstrap.php');
            $runtime = $bootstrap($this->basePath);
            $app = $runtime['app'];
            if (in_array($command, ['realtime:start', 'realtime:stop'], true)) {
                $app->requireFeature('websocket');
                $runtime = $this->realtimeRuntime($runtime, $command === 'realtime:start');
            }
            $execute = function () use (
                $command,
                $runtime,
                $app,
                $argv,
                $options,
                $authDiagnosis,
                $doctorDiagnosis
            ): int {
                switch ($command) {
                    case 'routes':
                        $app->requireFeature('http');
                        $this->print($runtime['router']->routes());
                        break;
                    case 'modules':
                        $this->print($app->registry->health());
                        break;
                    case 'flow:list':
                        $this->print(array_keys($app->flows()));
                        break;
                    case 'flow:run':
                        $file =
                            $options['input'] ??
                            throw new \InvalidArgumentException('--input=file.json is required.');
                        $raw = file_get_contents($file);
                        if ($raw === false) {
                            throw new \InvalidArgumentException('Cannot read input file.');
                        }
                        $input = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
                        $result = $app->run($argv[2] ?? '', $input, $options['key'] ?? null);
                        $this->print($result);
                        return $result->status() === 'failed' ? 1 : 0;
                    case 'flow:show':
                    case 'flow:inspect':
                        $this->print(
                            $app->store->get($argv[2] ?? '') ??
                                throw new \OutOfBoundsException('Run not found.')
                        );
                        break;
                    case 'flow:resume':
                        $result = $app->resume($argv[2] ?? '', $options['event'] ?? null);
                        $this->print($result);
                        return $result->status() === 'failed' ? 1 : 0;
                    case 'worker:dispatch':
                        $file =
                            $options['input'] ??
                            throw new \InvalidArgumentException('--input is required.');
                        $delay = $options['delay'] ?? '0';
                        if (preg_match('/^[0-9]+$/D', $delay) !== 1 || (int) $delay > 31536000) {
                            throw new \InvalidArgumentException('Invalid delay.');
                        }
                        $input = json_decode(
                            file_get_contents($file),
                            true,
                            64,
                            JSON_THROW_ON_ERROR
                        );
                        $flow = $argv[2] ?? '';
                        $app->flow($flow);
                        $id = (new JobQueue($runtime['storage'] . '/jobs'))->dispatch(
                            $flow,
                            $input,
                            time() + (int) $delay
                        );
                        $this->print(['job_id' => $id]);
                        break;
                    case 'worker:start':
                        $queue = new JobQueue($runtime['storage'] . '/jobs');
                        $running = true;
                        if (function_exists('pcntl_async_signals')) {
                            pcntl_async_signals(true);
                            pcntl_signal(SIGTERM, function () use (&$running): void {
                                $running = false;
                            });
                            pcntl_signal(SIGINT, function () use (&$running): void {
                                $running = false;
                            });
                        }
                        do {
                            $worked = $queue->work($app);
                            if (!isset($options['once']) && !$worked) {
                                usleep(250000);
                            }
                        } while (!isset($options['once']) && $running);
                        break;
                    case 'flow:retry':
                        if (!isset($argv[3]) || preg_match('/^[0-9]+$/D', $argv[3]) !== 1) {
                            throw new \InvalidArgumentException(
                                'A zero-based numeric step index is required.'
                            );
                        }
                        $result = $app->retry($argv[2] ?? '', (int) $argv[3]);
                        $this->print($result);
                        return $result->status() === 'completed' ? 0 : 1;
                    case 'realtime:start':
                        $privateToken = getenv('COREVIA_PRIVATE_TOKEN');
                        $authorize = $privateToken
                            ? static fn(string $channel, mixed $token): bool => is_string($token) &&
                                hash_equals($privateToken, $token)
                            : null;
                        (new Server(
                            $app->logger,
                            $runtime['secret'],
                            $options['host'] ?? '127.0.0.1',
                            $this->port($options['port'] ?? '8080'),
                            $runtime['controlPort'],
                            $runtime['origins'],
                            $authorize,
                            scopes: $app->scopes,
                            app: $app
                        ))->run();
                        break;
                    case 'realtime:stop':
                        (new SocketBroadcaster(
                            $runtime['secret'],
                            $runtime['controlPort']
                        ))->command(['command' => 'stop']);
                        echo "Realtime stop acknowledged.\n";
                        break;
                    case 'doctor':
                        if (
                            ($profile = $app->runtimeProfile()) !== null ||
                            !class_exists(\PDO::class) ||
                            !in_array('sqlite', \PDO::getAvailableDrivers(), true)
                        ) {
                            $ok =
                                PHP_VERSION_ID >= 80200 &&
                                extension_loaded('json') &&
                                is_writable($runtime['storage']);
                            foreach ($app->registry->health() as $health) {
                                $ok =
                                    $ok &&
                                    in_array($health['status'], ['healthy', 'disabled'], true);
                            }
                            $this->print([
                                'profile' => $profile?->name ?? 'web',
                                'features' => $profile?->features ?? ['http', 'views'],
                                'healthy' => $ok,
                                'authentication' => $authDiagnosis ?? null,
                                'diagnostics' => $doctorDiagnosis,
                                'run_store' => $app->config->get('runtime.run_store', 'json'),
                                'modules' => DoctorDiagnostics::moduleHealth(
                                    $app->registry->health()
                                )
                            ]);
                            return $ok ? 0 : 1;
                        }
                        $ok = true;
                        foreach ($doctorDiagnosis['checks'] ?? [] as $diagnostic) {
                            echo $diagnostic['status'] .
                                ' ' .
                                $diagnostic['id'] .
                                ': ' .
                                $diagnostic['message'] .
                                PHP_EOL;
                            if ($diagnostic['status'] !== 'PASS') {
                                echo $diagnostic['remediation'] . PHP_EOL;
                            }
                        }
                        echo 'PHP version                  ' .
                            PHP_VERSION .
                            (PHP_VERSION_ID >= 80200 ? ' OK' : ' FAIL') .
                            PHP_EOL;
                        foreach (['json', 'PDO', 'pdo_sqlite'] as $extension) {
                            $loaded = extension_loaded($extension);
                            $ok = $ok && $loaded;
                            echo str_pad('Extension ' . $extension, 29) .
                                ($loaded ? 'OK' : 'FAIL') .
                                PHP_EOL;
                        }
                        $writable = is_writable($runtime['storage']);
                        $ok = $ok && $writable;
                        echo 'Writable storage             ' .
                            ($writable ? 'OK' : 'FAIL') .
                            PHP_EOL;
                        echo 'Database                     OK (SQLite)' . PHP_EOL;
                        echo 'Authentication URL           ' .
                            ($authDiagnosis['status'] ?? 'not checked') .
                            PHP_EOL;
                        foreach ($authDiagnosis['messages'] ?? [] as $message) {
                            echo $message . PHP_EOL;
                        }
                        $probe = @stream_socket_server(
                            'tcp://127.0.0.1:' . ($options['port'] ?? '8080'),
                            $errno,
                            $error
                        );
                        echo 'Realtime port                ' .
                            ($probe ? 'available' : 'in use; check realtime process') .
                            PHP_EOL;
                        if ($probe) {
                            fclose($probe);
                        }
                        echo "Protocol version             1.0 (also supports 2.0)\n";
                        echo 'Fraud runtime                ' .
                            (getenv('COREVIA_FRAUD_URL')
                                ? 'remote HTTP (start Python worker)'
                                : 'local demo rule') .
                            PHP_EOL;
                        foreach ($app->registry->health() as $name => $health) {
                            $ok = $ok && in_array($health['status'], ['healthy', 'disabled'], true);
                            echo str_pad('Module ' . $name, 29) . $health['status'] . PHP_EOL;
                        }
                        return $ok ? 0 : 1;
                    default:
                        throw new \InvalidArgumentException('Unknown command: ' . $command);
                }
                return 0;
            };
            return in_array($command, ['worker:start', 'realtime:start'], true)
                ? $execute()
                : $app->scope('cli', $execute);
        } catch (\Throwable $exception) {
            if (($command ?? ($argv[1] ?? null)) === 'doctor') {
                $this->print([
                    'healthy' => false,
                    'authentication' => $authDiagnosis,
                    'diagnostics' => $doctorDiagnosis,
                    'error' => [
                        'code' => 'DIAGNOSIS_FAILED',
                        'message' =>
                            'Runtime diagnosis failed. Inspect private configuration, selected drivers and module setup without printing credentials.'
                    ]
                ]);
                return 1;
            }
            fwrite(STDERR, 'Corevia: ' . $exception->getMessage() . PHP_EOL);
            return 1;
        } finally {
            if (isset($app)) {
                $app->shutdown();
            }
        }
    }

    private function nativePhp(array $arguments): int
    {
        if (!function_exists('proc_open')) {
            throw new \RuntimeException(
                'This development command requires proc_open. Deploy normal PHP pages through your web server when process execution is disabled.'
            );
        }
        $process = proc_open(
            [PHP_BINARY, ...$arguments],
            [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes,
            $this->basePath,
            null,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start the PHP development process.');
        }
        try {
            while (!feof($pipes[1])) {
                $chunk = fread($pipes[1], 8192);
                if ($chunk === false) {
                    throw new \RuntimeException('Cannot read the PHP process output.');
                }
                echo $chunk;
            }
            fclose($pipes[1]);
            $status = proc_close($process);
            return $status < 0 ? 1 : $status;
        } finally {
            if (is_resource($pipes[1])) {
                fclose($pipes[1]);
            }
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }
    }

    private function realtimeRuntime(array $runtime, bool $create): array
    {
        if (isset($runtime['secret'])) {
            return $runtime;
        }
        $path = $runtime['storage'] . '/realtime.secret';
        $lock = fopen($path . '.lock', 'c+b');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock realtime secret.');
        }
        try {
            if (!is_file($path)) {
                if (!$create) {
                    throw new \RuntimeException(
                        'Start the realtime server before requesting a stop.'
                    );
                }
                if (
                    file_put_contents($path, bin2hex(random_bytes(32)), LOCK_EX) === false ||
                    !chmod($path, 0600)
                ) {
                    throw new \RuntimeException('Cannot save realtime secret.');
                }
            }
            $secret = trim(file_get_contents($path));
            if (strlen($secret) < 32) {
                throw new \RuntimeException('Invalid realtime secret.');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $runtime + [
            'secret' => $secret,
            'controlPort' => $this->port(getenv('COREVIA_CONTROL_PORT') ?: '8082'),
            'origins' => array_filter(
                explode(
                    ',',
                    getenv('COREVIA_ORIGINS') ?: 'http://localhost:8081,http://127.0.0.1:8081'
                )
            )
        ];
    }
    private function port(string $value): int
    {
        if (preg_match('/^[0-9]+$/D', $value) !== 1 || (int) $value < 1 || (int) $value > 65535) {
            throw new \InvalidArgumentException('Invalid port.');
        }
        return (int) $value;
    }

    private function print(mixed $value): void
    {
        echo json_encode($value, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) .
            PHP_EOL;
    }

    private function generate(string $kind, string $name, bool $preview = false): int
    {
        if (!preg_match('/^[A-Z][A-Za-z0-9]*$/D', $name)) {
            throw new \InvalidArgumentException('Use a PascalCase name.');
        }
        $header = "<?php\n\ndeclare(strict_types=1);\n\n";
        [$file, $source] = match ($kind) {
            'module' => [
                "app/$name/{$name}Module.php",
                $header .
                "namespace App\\$name;\n\nuse Corevia\\Core\\{Module, ModuleContext};\n\nfinal class {$name}Module implements Module\n{\n    public function name(): string { return '" .
                strtolower($name) .
                "'; }\n    public function dependencies(): array { return []; }\n    public function register(ModuleContext \$context): void\n    {\n        \$context->flows([\\Corevia\\Core\\Flow::define('" .
                strtolower($name) .
                "')]);\n    }\n}\n"
            ],
            'action' => [
                "app/Generated/Actions/$name.php",
                $header .
                "namespace App\\Generated\\Actions;\n\nuse Corevia\\Core\\{Action, ExecutionContext, State};\n\nfinal class $name implements Action\n{\n    public function handle(State \$state, ExecutionContext \$context): State\n    {\n        \$state->data['executed'][] = self::class;\n        return \$state;\n    }\n}\n"
            ],
            'flow' => [
                "app/Generated/Flows/$name.php",
                $header .
                "namespace App\\Generated\\Flows;\n\nuse Corevia\\Core\\Flow;\n\nfinal class $name\n{\n    public static function define(): Flow\n    {\n        return Flow::define('" .
                strtolower($name) .
                "');\n    }\n}\n"
            ],
            'event' => [
                "app/Generated/Events/$name.php",
                $header .
                "namespace App\\Generated\\Events;\n\nfinal readonly class $name implements \\JsonSerializable\n{\n    public function __construct(public array \$payload) {}\n    public function jsonSerialize(): array { return \$this->payload; }\n}\n"
            ],
            default => throw new \InvalidArgumentException('Unknown generator.')
        };
        $plan = new ScaffoldPlan($this->basePath);
        $plan->create($file, $source);
        $report = $plan->apply($preview);
        if ($preview) {
            $this->print($report);
        } else {
            echo 'Created ' .
                $file .
                '. Register it explicitly in your module/bootstrap.' .
                PHP_EOL;
        }
        return 0;
    }
}
