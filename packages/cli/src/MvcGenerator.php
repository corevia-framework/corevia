<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Core\ApplicationFiles;
use Corevia\Persistence\SchemaDefinition;

/** All aggregate generation delegates to these same individual generators. */
final class MvcGenerator
{
    private ScaffoldGenerator $generator;
    private array $scope;
    private array $options;
    private string $model;
    private string $slug;
    private string $base;
    private string $view;
    private array $fields;

    public function __construct(private readonly string $basePath) {}

    public function generate(string $kind, string $name, array $options): array
    {
        $admin = $kind === 'crud' && isset($options['admin']);
        if ($admin) {
            AdminCrudRegistration::installed($this->basePath, $options);
        } elseif (
            array_intersect(array_keys($options), [
                'admin-path',
                'menu-label',
                'menu-icon',
                'menu-order',
                'menu-group'
            ])
        ) {
            throw new \InvalidArgumentException('Menu options require make:crud --admin.');
        }
        $this->generator = new ScaffoldGenerator($this->basePath);
        $this->options = $options;
        if ($kind === 'crud') {
            $this->options['_crud'] = true;
        }
        if ($kind === 'route' && isset($options['resource'])) {
            $options['model'] = $options['resource'];
        }
        if (
            isset($options['module']) &&
            !isset($this->generator->declarations()['modules'][$options['module']])
        ) {
            $this->generator->stage('module', $options['module'], []);
        }
        $this->scope = $this->generator->scope($options['module'] ?? null);
        $this->model =
            ($kind === 'crud' ? null : $options['model'] ?? null) ??
            preg_replace(
                '/(Controller|Service|Resource|Policy|Factory|Seeder|Test|Request)$/',
                '',
                preg_replace('/^Store/', '', preg_replace('/ControllerTest$/', 'Test', $name))
            );
        if (!in_array($kind, ['view', 'component', 'route'], true)) {
            ApplicationFiles::identifier($name);
        }
        if (
            in_array($kind, ['view', 'component', 'layout', 'route'], true) &&
            !isset($options['model'])
        ) {
            $this->model = 'Record';
        }
        ApplicationFiles::identifier($this->model);
        $this->slug = $this->plural(ScaffoldGenerator::snake($this->model));
        $this->base =
            ($this->scope['module'] === null ? '' : '/' . strtolower($this->scope['module'])) .
            '/' .
            $this->slug;
        $this->view =
            ($this->scope['module'] === null
                ? ''
                : 'modules.' . strtolower($this->scope['module']) . '.') . $this->slug;
        if (
            isset($options['stack']) &&
            !in_array($options['stack'], ['bootstrap', 'tailwind', 'react'], true)
        ) {
            throw new \InvalidArgumentException('Use bootstrap, tailwind or react.');
        }
        if ($kind === 'crud' && ($options['stack'] ?? 'bootstrap') === 'react') {
            throw new \InvalidArgumentException(
                'React CRUD is not supported. Generate a React component with make:view --stack=react and consume the generated --api endpoint.'
            );
        }
        $known =
            $this->generator->declarations()['models'][$this->class('Models', $this->model)] ??
            null;
        $this->fields = isset($options['fields'])
            ? SchemaDefinition::parse($options['fields'])
            : $known['fields'] ?? SchemaDefinition::parse('name:string');
        if (($known['timestamps'] ?? false) === true) {
            $this->options['timestamps'] = 'true';
        }
        if ($known !== null && !isset($this->options['table'])) {
            $this->options['table'] = $known['table'];
        }

        $integrating = $admin && $known !== null;
        $adminEntry = null;
        if ($kind === 'crud') {
            foreach (
                ['model', 'controller', 'migration', 'requests', 'views', 'routes', 'tests']
                as $control
            ) {
                if (isset($options[$control], $options['no-' . $control])) {
                    throw new \InvalidArgumentException(
                        'Conflicting generation controls: ' . $control
                    );
                }
            }
        }
        if ($integrating) {
            if (
                (isset($options['fields']) && $this->fields !== $known['fields']) ||
                (isset($options['table']) && $options['table'] !== $known['table']) ||
                (isset($options['timestamps']) && !($known['timestamps'] ?? false))
            ) {
                throw new \LogicException(
                    'Existing resource schema is preserved; use explicit migrations to change fields/table/timestamps.'
                );
            }
        }
        if ($kind === 'crud' && $admin) {
            $entry = (new AdminCrudRegistration(
                $this->basePath,
                $this->generator,
                $this->scope,
                $this->model,
                $this->slug
            ))->stage($options, $integrating);
            $this->base = '/admin/' . $entry['path'];
            $adminEntry = $entry;
        }
        if ($kind === 'crud' && !$integrating) {
            if (isset($options['api']) && !isset($options['web'])) {
                $web = false;
            } else {
                $web = true;
            }
            foreach (
                [
                    'model',
                    'controller',
                    'request',
                    'policy',
                    'resource',
                    'factory',
                    'seeder',
                    'test'
                ]
                as $part
            ) {
                $partName = match ($part) {
                    'model' => $this->model,
                    'request' => 'Store' . $this->model . 'Request',
                    default => $this->model . ucfirst($part)
                };
                $control = match ($part) {
                    'request' => 'requests',
                    'test' => 'tests',
                    default => $part
                };
                if (isset($options['no-' . $control])) {
                    if (isset($options[$control])) {
                        throw new \InvalidArgumentException(
                            'Conflicting generation controls: ' . $control
                        );
                    }
                    if (in_array($part, ['model', 'controller', 'request'], true)) {
                        $group = match ($part) {
                            'model' => 'Models',
                            'controller' => 'Controllers',
                            default => 'Requests'
                        };
                        ApplicationFiles::path(
                            $this->basePath,
                            $this->path($group, $partName),
                            true
                        );
                    }
                    continue;
                }
                $this->individual($part, $partName);
            }
            if ($web && isset($options['no-views'])) {
                foreach (['index', 'show', 'create', 'edit'] as $page) {
                    ApplicationFiles::path(
                        $this->basePath,
                        $this->viewPath($this->slug . '/' . $page),
                        true
                    );
                }
            }
            if (!isset($options['no-migration'])) {
                $this->migration();
            }
            if (!$admin && $web && !isset($options['no-views'])) {
                $this->views();
            }
            if (!$admin && !isset($options['no-routes'])) {
                $this->route($this->slug, true, $web, isset($options['api']));
            }
        } elseif ($kind !== 'crud') {
            $this->individual($kind, $name);
        }
        $verify = in_array($kind, ['crud', 'route'], true)
            ? function () use ($admin, $adminEntry): void {
                $runtime = (new Console($this->basePath))->bootstrap();
                try {
                    if ($admin && !isset($runtime['router'])) {
                        throw new \LogicException(
                            'Admin CRUD requires an HTTP-capable runtime and active generated route provider.'
                        );
                    }
                    $routes = $runtime['router']->routes($admin);
                    if ($admin) {
                        foreach (
                            $runtime['app']->container->has(\Corevia\Http\View::class)
                                ? ['admin.', 'admin.api.']
                                : ['admin.api.']
                            as $prefix
                        ) {
                            $matches = array_values(
                                array_filter(
                                    $routes,
                                    static fn($route) => $route['name'] ===
                                        $prefix . $adminEntry['key'] . '.index'
                                )
                            );
                            if (
                                count($matches) !== 1 ||
                                !in_array(
                                    \Corevia\Auth\AdminResourceMiddleware::class,
                                    $matches[0]['middleware'] ?? [],
                                    true
                                )
                            ) {
                                throw new \LogicException(
                                    'The active route provider did not mount the protected admin resource. Delegate generated routes to Corevia\\Cli\\GeneratedRoutes and retry.'
                                );
                            }
                        }
                    }
                    if ($this->scope['module'] !== null) {
                        $entry = $this->scope['entry'];
                        if (
                            ($runtime['app']->registry->health()[$entry['id']]['status'] ??
                                null) !==
                            'healthy'
                        ) {
                            throw new \LogicException(
                                'Generated resource owner must boot healthy in the selected profile.'
                            );
                        }
                    }
                } finally {
                    $runtime['app']->shutdown();
                }
            }
            : null;
        $result = $this->generator->finish(isset($options['dry-run']), $verify);
        if ($admin) {
            $result['admin'] = [
                'web' => '/admin/' . $adminEntry['path'],
                'api' => '/admin/api/' . $adminEntry['path'],
                'permissions' => array_map(
                    static fn($action) => \Corevia\Auth\AdminResources::permission(
                        $adminEntry,
                        $action
                    ),
                    ['view', 'create', 'update', 'delete']
                ),
                'integrated_existing' => $integrating,
                'next' =>
                    'php corevia migrate' .
                    ($this->scope['module'] === null ? '' : ' --module=' . $this->scope['module'])
            ];
        }
        return $result;
    }

    private function key(string $name): string
    {
        $key =
            ($this->scope['module'] === null ? '' : strtolower($this->scope['module']) . '.') .
            ScaffoldGenerator::snake($name);
        if (strlen($key) > 128) {
            throw new \InvalidArgumentException('Scoped declaration name exceeds 128 characters.');
        }
        return $key;
    }

    private function plural(string $name): string
    {
        if (preg_match('/[^aeiou]y$/', $name)) {
            return substr($name, 0, -1) . 'ies';
        }
        return preg_match('/(s|x|z|ch|sh)$/', $name) ? $name . 'es' : $name . 's';
    }

    private function class(string $group, string $name): string
    {
        return $this->scope['namespace'] . '\\' . $group . '\\' . $name;
    }
    private function path(string $group, string $name): string
    {
        return $this->scope['directory'] . '/' . $group . '/' . $name . '.php';
    }
    private function source(string $group, string $name, string $body): void
    {
        $source =
            "<?php\n\ndeclare(strict_types=1);\n\nnamespace " .
            $this->scope['namespace'] .
            "\\$group;\n\n" .
            $body .
            "\n";
        token_get_all($source, TOKEN_PARSE);
        $this->generator->changes()->create($this->path($group, $name), $source);
    }

    private function individual(string $kind, string $name): void
    {
        switch ($kind) {
            case 'model':
                $table =
                    $this->options['table'] ??
                    ($this->scope['module'] === null
                        ? ''
                        : strtolower($this->scope['module']) . '_') .
                        $this->slug;
                SchemaDefinition::identifier($table);
                $this->source(
                    'Models',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name} extends \\Corevia\\Persistence\\DataModel
                    {
                        public const TABLE =
                    COREVIA_SOURCE
                    .
                        ' ' .
                        var_export($table, true) .
                        ";\n    public const FIELDS = " .
                        var_export($this->fields, true) .
                        ";\n    public const TIMESTAMPS = " .
                        (isset($this->options['timestamps']) ? 'true' : 'false') .
                        ";\n}"
                );
                $this->generator->declare('models', $this->class('Models', $name), [
                    'table' => $table,
                    'fields' => $this->fields,
                    'timestamps' => isset($this->options['timestamps']),
                    'module' => $this->scope['module']
                ]);
                if (isset($this->options['migration']) && !isset($this->options['_crud'])) {
                    $this->migration();
                }
                return;
            case 'controller':
                if (
                    !isset($this->options['resource']) &&
                    !isset($this->options['api']) &&
                    !isset($this->options['_crud'])
                ) {
                    $this->source(
                        'Controllers',
                        $name,
                        <<<COREVIA_SOURCE
                        final class {$name}
                        {
                            public function __invoke(\\Corevia\\Http\\Request \$request): \\Corevia\\Http\\Response
                            {
                                return \\Corevia\\Http\\ApiResponse::data([
                                    'method' => \$request->method,
                                    'path' => \$request->path
                                ]);
                            }
                        }
                        COREVIA_SOURCE
                    );
                    return;
                }
                $this->source(
                    'Controllers',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name} extends \\Corevia\\Auth\\ResourceController
                    {

                    COREVIA_SOURCE
                    .
                        '    public const MODEL = \\' .
                        $this->class('Models', $this->model) .
                        "::class;\n" .
                        '    public const REQUEST = \\' .
                        $this->class('Requests', 'Store' . $this->model . 'Request') .
                        "::class;\n" .
                        '    public const POLICY = \\' .
                        $this->class('Policies', $this->model . 'Policy') .
                        "::class;\n" .
                        '    public const RESOURCE = \\' .
                        $this->class('Resources', $this->model . 'Resource') .
                        "::class;\n" .
                        '    public const VIEWS = ' .
                        var_export($this->view, true) .
                        ";\n" .
                        '    public const BASE = ' .
                        var_export($this->base, true) .
                        ";\n}"
                );
                return;
            case 'request':
                $modelPath = $this->path('Models', $this->model);
                $hasModel =
                    is_file($this->basePath . '/' . $modelPath) ||
                    $this->generator->changes()->contains($modelPath);
                if (!$hasModel) {
                    $this->source(
                        'Requests',
                        $name,
                        <<<COREVIA_SOURCE
                        final class {$name} extends \\Corevia\\Auth\\FormRequest {}
                        COREVIA_SOURCE
                    );
                    return;
                }
                $this->source(
                    'Requests',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name} extends \\Corevia\\Auth\\FormRequest
                    {
                        public const MODEL = \\
                    COREVIA_SOURCE
                    .
                        $this->class('Models', $this->model) .
                        "::class;\n}"
                );
                return;
            case 'policy':
                $this->source(
                    'Policies',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name} extends \\Corevia\\Auth\\ResourcePolicy {}
                    COREVIA_SOURCE
                );
                return;
            case 'resource':
                $this->source(
                    'Resources',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name} extends \\Corevia\\Http\\ResourceSerializer
                    {
                        public const VISIBLE =
                    COREVIA_SOURCE
                    .
                        ' ' .
                        var_export(
                            [
                                'id',
                                ...array_keys($this->fields),
                                ...isset($this->options['timestamps'])
                                    ? ['created_at', 'updated_at']
                                    : []
                            ],
                            true
                        ) .
                        ";\n}"
                );
                return;
            case 'service':
                $class = $this->class('Models', $this->model);
                $this->source(
                    'Services',
                    $name,
                    <<<COREVIA_SOURCE
                    final readonly class {$name}
                    {
                        public function __construct(private \\{$class} \$model) {}
                        public function find(int \$id): ?array
                        {
                            return \$this->model->find(\$id);
                        }
                        public function create(array \$data): array
                        {
                            return \$this->model->create(\$data);
                        }
                        public function update(int \$id, array \$data): ?array
                        {
                            return \$this->model->update(\$id, \$data);
                        }
                        public function delete(int \$id): bool
                        {
                            return \$this->model->delete(\$id);
                        }
                        public function paginate(array \$query = []): array
                        {
                            return \$this->model->paginate(\$query);
                        }
                    }
                    COREVIA_SOURCE
                );
                return;
            case 'middleware':
                $this->source(
                    'Middleware',
                    $name,
                    <<<COREVIA_SOURCE
                    final readonly class {$name} implements \\Corevia\\Http\\Middleware
                    {
                        public function __construct(private \\Corevia\\Auth\\ResourcePolicy \$policy) {}
                        public function process(\\Corevia\\Http\\Request \$request, callable \$next): \\Corevia\\Http\\Response
                        {
                            if (!\$this->policy->allows(\$request, 'write')) {
                                return \\Corevia\\Http\\ApiResponse::error('FORBIDDEN', 'Permission required.', 403);
                            }
                            return \$next(\$request);
                        }
                    }
                    COREVIA_SOURCE
                );
                return;
            case 'command':
                $command =
                    ($this->scope['module'] === null
                        ? ''
                        : strtolower($this->scope['module']) . ':') .
                    str_replace('_', ':', ScaffoldGenerator::snake($name));
                if (strlen($command) > 80) {
                    throw new \InvalidArgumentException(
                        'Scoped command name exceeds 80 characters.'
                    );
                }
                $this->source(
                    'Commands',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name} implements \\Corevia\\Cli\\ApplicationCommand
                    {
                        public function run(\\Corevia\\Cli\\CommandInput \$input): array
                        {
                            return ['command'=>
                    COREVIA_SOURCE
                    .
                        var_export($command, true) .
                        ",'arguments'=>\$input->arguments,'limit'=>\$input->integer('limit',20,1,100)];\n    }\n}"
                );
                $this->generator->declare('commands', $command, [
                    'class' => $this->class('Commands', $name),
                    'description' => 'Inspect validated command input.',
                    'arguments' => ['min' => 0, 'max' => 1],
                    'options' => ['limit' => 'value']
                ]);
                return;
            case 'job':
                $this->source(
                    'Jobs',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name}
                    {
                        public function __invoke(
                            array \$input,
                            ?\\Corevia\\Core\\JobClaim \$claim = null,
                            ?\\Corevia\\Core\\ExecutionScope \$scope = null,
                            ?\\Corevia\\Core\\JobControl \$control = null
                        ): array {
                            \$control?->checkpoint();
                            // Pure deterministic transformation; external effects need their own operation key.
                            ksort(\$input);
                            return [
                                'digest' => hash('sha256', json_encode(\$input, JSON_THROW_ON_ERROR)),
                                'input' => \$input
                            ];
                        }
                    }
                    COREVIA_SOURCE
                );
                $this->generator->declare('jobs', $this->key($name), [
                    'class' => $this->class('Jobs', $name),
                    'module' => $this->scope['module'],
                    'idempotent' => true
                ]);
                return;
            case 'factory':
                $values = $this->sampleValues();
                $this->source(
                    'Factories',
                    $name,
                    <<<COREVIA_SOURCE
                    final class {$name}
                    {
                        public static function definition(array \$overrides = []): array
                        {
                            return array_replace(
                    COREVIA_SOURCE
                    .
                        var_export($values, true) .
                        ",\$overrides);\n    }\n}"
                );
                return;
            case 'seeder':
                $factory = $this->class('Factories', $this->model . 'Factory');
                $model = $this->class('Models', $this->model);
                $this->source(
                    'Seeders',
                    $name,
                    <<<COREVIA_SOURCE
                    final readonly class {$name}
                    {
                        public function __construct(private \\{$model} \$model) {}
                        public function run(): array
                        {
                            return \$this->model->create(\\{$factory}::definition());
                        }
                    }
                    COREVIA_SOURCE
                );
                $this->generator->declare('seeders', $this->key($name), [
                    'class' => $this->class('Seeders', $name),
                    'module' => $this->scope['module']
                ]);
                return;
            case 'test':
                $body = <<<'COREVIA_TEMPLATE'
                final class __TEST__
                {
                    public static function run(): void
                    {
                        $db = new \Corevia\Persistence\SqlConnection(new \PDO('sqlite::memory:'));
                        $definition = \Corevia\Persistence\SchemaDefinition::migration(
                            'generated_test',
                            \__MODEL__::TABLE,
                            \__MODEL__::FIELDS,
                            'create',
                            \__MODEL__::TIMESTAMPS
                        );
                        foreach ($definition['up']['sqlite'] as $sql) {
                            $db->execute($sql);
                        }
                        $model = new \__MODEL__($db);
                        $values = __VALUES__;
                        $row = $model->create($values);
                        if ($model->find($row['id']) === null || $model->paginate()['total'] !== 1) {
                            throw new \RuntimeException('Generated model create/find/list failed.');
                        }
                        if ($model->update($row['id'], $values) === null) {
                            throw new \RuntimeException('Generated model update failed.');
                        }
                        if (!$model->delete($row['id']) || $model->find($row['id']) !== null) {
                            throw new \RuntimeException('Generated model delete failed.');
                        }
                        try {
                            \__MODEL__::validate(['__unexpected' => true]);
                        } catch (\Corevia\Persistence\DataValidation) {
                            return;
                        }
                        throw new \RuntimeException('Mass assignment must be rejected.');
                    }
                }
                COREVIA_TEMPLATE;
                $this->source(
                    'Tests',
                    $name,
                    str_replace(
                        ['__TEST__', '__MODEL__', '__VALUES__'],
                        [
                            $name,
                            $this->class('Models', $this->model),
                            var_export($this->sampleValues(), true)
                        ],
                        $body
                    )
                );
                $this->generator->declare('tests', $this->key($name), [
                    'class' => $this->class('Tests', $name),
                    'module' => $this->scope['module']
                ]);
                return;
            case 'layout':
                $this->layout($name);
                return;
            case 'view':
                $this->viewFile($name);
                return;
            case 'component':
                $this->component($name);
                return;
            case 'route':
                if (isset($this->options['resource']) && !isset($this->options['api'])) {
                    $this->views(true);
                }
                $this->route(
                    $name,
                    isset($this->options['resource']),
                    !isset($this->options['api']),
                    isset($this->options['api'])
                );
                return;
            default:
                throw new \InvalidArgumentException('Unsupported MVC generator.');
        }
    }

    private function sampleValues(): array
    {
        $values = [];
        foreach ($this->fields as $key => $field) {
            $values[$key] = match ($field['type']) {
                'integer' => 1,
                'boolean' => true,
                'number' => 1.5,
                'email' => 'sample@example.test',
                'date' => '2026-01-01',
                'datetime' => '2026-01-01T00:00:00Z',
                'uuid' => '123e4567-e89b-42d3-a456-426614174000',
                'json' => ['sample' => true],
                default => str_starts_with($field['type'], 'decimal(') ? '0' : 'Sample ' . $key
            };
        }
        return $values;
    }

    private function migration(): void
    {
        $table =
            $this->options['table'] ??
            ($this->scope['module'] === null ? '' : strtolower($this->scope['module']) . '_') .
                $this->slug;
        $this->generator->stage(
            'migration',
            'Create' . str_replace('_', '', ucwords($table, '_')) . 'Table',
            array_filter(
                [
                    'module' => $this->scope['module'],
                    'create' => $table,
                    'fields' => $this->options['fields'] ?? 'name:string',
                    'timestamps' => isset($this->options['timestamps']) ? 'true' : null
                ],
                static fn($v) => $v !== null
            )
        );
    }

    private function fragment(string $key, array $definition): void
    {
        $file =
            'routes/generated/' . str_replace(['\\', ':', '/'], ['_', '_', '_'], $key) . '.json';
        $this->generator
            ->changes()
            ->create(
                $file,
                json_encode(
                    $definition,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
                ) . "\n"
            );
        $this->generator->declare('routes', $key, [
            'file' => $file,
            'module' => $this->scope['module']
        ]);
    }

    private function route(string $name, bool $resource, bool $web, bool $api): void
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,79}$/D', $name)) {
            throw new \InvalidArgumentException('Use a simple lowercase route name.');
        }
        $controller = $this->class('Controllers', $this->model . 'Controller');
        if (isset($this->options['controller']) && !isset($this->options['_crud'])) {
            ApplicationFiles::identifier($this->options['controller']);
            $controller = $this->class('Controllers', $this->options['controller']);
        }
        foreach ([false => $web, true => $api] as $apiMode => $enabled) {
            if (!$enabled) {
                continue;
            }
            $prefix =
                ($apiMode ? '/api' : '') .
                ($this->scope['module'] === null ? '' : '/' . strtolower($this->scope['module']));
            if (in_array($prefix . '/' . $name, ['/health', '/checkout', '/cvp'], true)) {
                throw new \InvalidArgumentException(
                    'This path belongs to the legacy protocol front controller. Choose a prefix or another route path.'
                );
            }
            $key =
                ($apiMode ? 'api.' : '') .
                ($this->scope['module'] === null ? '' : strtolower($this->scope['module']) . '.') .
                $name;
            $this->fragment($key, [
                'kind' => $resource ? 'resource' : 'route',
                'path' => '/' . $name,
                'prefix' => $this->options['prefix'] ?? $prefix,
                'name' => $this->options['name'] ?? $key,
                'controller' => $controller,
                'api' => (bool) $apiMode,
                'method' => strtoupper($this->options['method'] ?? 'GET'),
                'action' => $this->options['action'] ?? '__invoke',
                'middleware' => isset($this->options['middleware'])
                    ? array_map(
                        fn($n) => $this->class('Middleware', ApplicationFiles::identifier($n)),
                        explode(',', $this->options['middleware'])
                    )
                    : []
            ]);
        }
    }

    private function viewPath(string $name): string
    {
        if (!preg_match('~^[A-Za-z][A-Za-z0-9_/-]*$~D', $name) || str_contains($name, '..')) {
            throw new \InvalidArgumentException('Use a relative view path.');
        }
        return $this->scope['views'] . '/' . $name . '.php';
    }

    private function layout(string $name): void
    {
        ApplicationFiles::identifier($name);
        if (($this->options['stack'] ?? 'bootstrap') === 'react') {
            $this->generator
                ->changes()
                ->create(
                    'frontend/generated/' . $name . '.jsx',
                    "export default function $name({ title = 'Corevia', children }) {\n  return <><header><a href='/'>Corevia</a></header><main aria-label={title}>{children}</main></>;\n}\n"
                );
            return;
        }
        $preset = $this->options['preset'] ?? 'sidebar';
        if (!in_array($preset, ['sidebar', 'topnav'], true)) {
            throw new \InvalidArgumentException('Layout preset must be sidebar or topnav.');
        }
        $asset =
            'generated-' .
            ($this->scope['module'] === null ? 'app' : strtolower($this->scope['module'])) .
            '-' .
            strtolower($name);
        $stack = $this->options['stack'] ?? 'bootstrap';
        $framework = (string) file_get_contents(
            \Corevia\Core\FrameworkResources::root() .
                '/starters/auth/assets/' .
                $stack .
                '/auth.css'
        );
        foreach (
            [
                $asset . '.css' =>
                    ($preset === 'sidebar'
                        ? <<<'COREVIA_TEMPLATE'
                        @media (min-width: 900px) {
                          body {
                            padding-left: 14rem;
                          }
                          body > nav {
                            position: fixed;
                            left: 0;
                            top: 0;
                            bottom: 0;
                            width: 14rem;
                          }
                        }
                        COREVIA_TEMPLATE

                        : '') .
                    <<<'COREVIA_TEMPLATE'
                    body {
                      margin: 0;
                      font: 1rem system-ui;
                      color: #173042;
                      background: #f4f7fa;
                    }
                    nav {
                      padding: 1rem;
                      background: #0f766e;
                      color: white;
                    }
                    main {
                      max-width: 72rem;
                      margin: auto;
                      padding: 1.5rem;
                    }
                    a {
                      color: #075985;
                    }
                    nav a {
                      color: white;
                    }
                    table {
                      width: 100%;
                      border-collapse: collapse;
                    }
                    td,
                    th {
                      padding: 0.6rem;
                      text-align: left;
                      border-bottom: 1px solid #ccd;
                    }
                    label {
                      display: block;
                      margin: 0.7rem 0;
                    }
                    input,
                    button,
                    select,
                    textarea {
                      font: inherit;
                      padding: 0.5rem;
                      max-width: 100%;
                      box-sizing: border-box;
                    }
                    button {
                      cursor: pointer;
                    }
                    form {
                      margin: 0.5rem 0;
                    }
                    .error {
                      color: #a11;
                    }
                    article {
                      padding: 1rem;
                      background: white;
                      border-radius: 0.5rem;
                    }
                    :focus-visible {
                      outline: 3px solid #0891b2;
                    }
                    @media (max-width: 600px) {
                      main {
                        padding: 0.5rem;
                      }
                      table {
                        display: block;
                        overflow: auto;
                      }
                    }
                    COREVIA_TEMPLATE
                    ,
                $asset . '-framework.css' => $framework
            ]
            as $filename => $bytes
        ) {
            $this->generator->changes()->create('public/assets/' . $filename, $bytes);
            $this->fragment('asset.' . $filename, [
                'kind' => 'asset',
                'path' => '/assets/' . $filename,
                'file' => 'public/assets/' . $filename
            ]);
        }
        $this->generator
            ->changes()
            ->create(
                'public/assets/' . $asset . '-LICENSES.txt',
                (string) file_get_contents(
                    \Corevia\Core\FrameworkResources::root() .
                        '/starters/auth/assets/' .
                        $stack .
                        '/auth-LICENSES.txt'
                )
            );
        $this->generator->changes()->create(
            $this->viewPath('layouts/' . $name),
            str_replace(
                ['__FRAMEWORK_ASSET__', '__LAYOUT_ASSET__'],
                ['/assets/' . $asset . '-framework.css', '/assets/' . $asset . '.css'],
                <<<'COREVIA_TEMPLATE'
                <!doctype html>
                <html lang="en">
                    <head>
                        <meta charset="utf-8" />
                        <meta name="viewport" content="width=device-width,initial-scale=1" />
                        <title><?= $__layout->yield('title', 'Corevia') ?></title>
                        <link rel="stylesheet" href="__FRAMEWORK_ASSET__" />
                        <link rel="stylesheet" href="__LAYOUT_ASSET__" />
                    </head>
                    <body>
                        <a href="#content">Skip to content</a>
                        <nav aria-label="Main"><a href="/">Corevia</a></nav>
                        <main id="content"><?= $__layout->yield('content') ?></main>
                    </body>
                </html>

                COREVIA_TEMPLATE
            )
        );
    }

    private function viewFile(string $name): void
    {
        $layout = $this->options['layout'] ?? null;
        if (($this->options['stack'] ?? 'bootstrap') === 'react') {
            $component = ApplicationFiles::identifier(
                str_replace(' ', '', ucwords(str_replace(['/', '_', '-'], ' ', $name)))
            );
            $this->generator
                ->changes()
                ->create(
                    'frontend/generated/' . $component . '.jsx',
                    "export default function $component({ title = 'Corevia', children }) {\n  return <section aria-label={title}><h1>{title}</h1>{children}</section>;\n}\n"
                );
            return;
        }
        $prefix =
            $this->scope['module'] === null
                ? ''
                : 'modules.' . strtolower($this->scope['module']) . '.';
        if ($layout !== null) {
            ApplicationFiles::identifier($layout);
            $relative = $this->viewPath('layouts/' . $layout);
            if (
                !is_file($this->basePath . '/' . $relative) &&
                !$this->generator->changes()->contains($relative)
            ) {
                if (!is_file($this->basePath . '/resources/views/layouts/' . $layout . '.php')) {
                    throw new \InvalidArgumentException('Generate the selected layout first.');
                }
                $prefix = '';
            }
        }
        $source =
            $layout === null
                ? ''
                : "<?php \$__layout->extend(" .
                    var_export($prefix . 'layouts.' . $layout, true) .
                    "); ?>\n";
        $source .=
            <<<'COREVIA_TEMPLATE'
            <article>
                <h1><?= $e($title ?? 'Corevia') ?></h1>
                <p><?= $e($message ?? 'Your application view is ready.') ?></p>
            </article>
            COREVIA_TEMPLATE
            . "\n";
        $this->generator->changes()->create($this->viewPath($name), $source);
    }

    private function component(string $name): void
    {
        $this->generator->changes()->create(
            $this->viewPath('components/' . $name),
            <<<'COREVIA_TEMPLATE'
            <section aria-label="<?= $e($title ?? 'Panel') ?>">
                <h2><?= $e($title ?? 'Panel') ?></h2>
                <p><?= $e($text ?? '') ?></p>
            </section>
            COREVIA_TEMPLATE. "\n"
        );
    }

    private function views(bool $preserve = false): void
    {
        $layout =
            $this->scope['module'] === null
                ? 'layouts.Dashboard'
                : 'modules.' . strtolower($this->scope['module']) . '.layouts.Dashboard';
        $file = $this->viewPath('layouts/Dashboard');
        if (
            !is_file($this->basePath . '/' . $file) &&
            is_file($this->basePath . '/resources/views/layouts/Dashboard.php')
        ) {
            $layout = 'layouts.Dashboard';
            $file = 'resources/views/layouts/Dashboard.php';
        }
        $write = function (string $file, string $source) use ($preserve): void {
            if ($preserve && is_file($this->basePath . '/' . $file)) {
                return;
            }
            $this->generator->changes()->create($file, $source);
        };
        if (
            !is_file($this->basePath . '/' . $file) &&
            !$this->generator->changes()->contains($file)
        ) {
            $this->layout('Dashboard');
        }
        $head =
            "<?php \$__layout->extend(" .
            var_export($layout, true) .
            "); ?>\n" .
            <<<'COREVIA_TEMPLATE'
            <?php if ($notice): ?>
            <p role="status"><?= $e($notice) ?></p>
            <?php endif; ?>
            COREVIA_TEMPLATE;
        $index =
            $head .
            <<<'COREVIA_TEMPLATE'
            <article>
                <h1>Records</h1>
                <a href="<?= $e($base) ?>/create">Create record</a>
                <form method="get">
                    <label>
                        Search
                        <input name="q" maxlength="200" />
                    </label>
                    <button>Search</button>
                </form>
                <table>
                    <thead>
                        <tr>
                            <?php foreach (['id', ...array_keys($fields)] as $key): ?>
                            <th scope="col"><?= $e($key) ?></th>
                            <?php endforeach; ?>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($page['data'] as $record): ?>
                        <tr>
                            <?php foreach (['id', ...array_keys($fields)] as $key): ?>
                            <td><?= $e(is_array($record[$key] ?? null) ? json_encode($record[$key]) : $record[$key] ?? '') ?></td>
                            <?php endforeach; ?>
                            <td>
                                <a href="<?= $e($base . '/' . $record['id']) ?>">View</a>
                                <a href="<?= $e($base . '/' . $record['id'] . '/edit') ?>">Edit</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p>
                    Page <?= $e($page['page']) ?> of <?= $e($page['last_page']) ?>; <?= $e($page['total']) ?> records
                </p>
                <?php if ($page['page'] > 1): ?>
                <a rel="prev" href="?page=<?= $e($page['page'] - 1) ?>">Previous</a>
                <?php endif; ?>
                <?php if ($page['page'] < $page['last_page']): ?>
                <a rel="next" href="?page=<?= $e($page['page'] + 1) ?>">Next</a>
                <?php endif; ?>
            </article>

            COREVIA_TEMPLATE;
        $write($this->viewPath($this->slug . '/index'), $index);
        $form = <<<'COREVIA_TEMPLATE'
        <article>
            <h1><?= $record_id === null ? 'Create' : 'Edit' ?> record</h1>
            <?php if ($errors): ?>
            <div role="alert" class="error">
                <h2>Check these fields</h2>
                <ul>
                    <?php foreach ($errors as $key => $messages): ?>
                    <li><?= $e($key . ': ' . implode(', ', $messages)) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <form method="post" action="<?= $e($base . ($record_id === null ? '' : '/' . $record_id)) ?>">
                <input type="hidden" name="_token" value="<?= $e($csrf) ?>" />
                <?php if ($record_id !== null): ?>
                <input type="hidden" name="_method" value="PUT" />
                <?php endif; ?>
                <?php foreach ($fields as $key => $field):
                    if (in_array($key, ['owner_id', 'tenant_id'], true)) {
                        continue;
                    } ?>
                <label>
                    <?= $e($key) ?>
                    <?php if (in_array($field['type'], ['bool', 'boolean'], true)): ?>
                    <input type="hidden" name="<?= $e($key) ?>" value="0" />
                    <input
                        type="checkbox"
                        name="<?= $e($key) ?>"
                        value="1"
                        <?= !empty($row[$key]) ? 'checked' : '' ?>
                    />
                    <?php else: ?>
                    <input
                        name="<?= $e($key) ?>"
                        value="<?= $e(is_array($row[$key] ?? null) ? json_encode($row[$key]) : $row[$key] ?? '') ?>"
                        <?= $field['nullable'] ?? false ? '' : 'required' ?>
                    />
                    <?php endif; ?>
                </label>
                <?php
                endforeach; ?>
                <button>Save record</button>
            </form>
            <a href="<?= $e($base) ?>">Back to records</a>
        </article>

        COREVIA_TEMPLATE;
        foreach (['create', 'edit'] as $name) {
            $write($this->viewPath($this->slug . '/' . $name), $head . $form);
        }
        $show =
            $head .
            <<<'COREVIA_TEMPLATE'
            <article>
                <h1>Record <?= $e($record_id) ?></h1>
                <dl>
                    <?php foreach ($row as $key => $value): ?>
                    <dt><?= $e($key) ?></dt>
                    <dd><?= $e(is_array($value) ? json_encode($value) : $value) ?></dd>
                    <?php endforeach; ?>
                </dl>
                <a href="<?= $e($base . '/' . $record_id . '/edit') ?>">Edit</a>
                <form method="post" action="<?= $e($base . '/' . $record_id) ?>">
                    <input type="hidden" name="_token" value="<?= $e($csrf) ?>" />
                    <input type="hidden" name="_method" value="DELETE" />
                    <button>Delete record</button>
                </form>
                <a href="<?= $e($base) ?>">Back to records</a>
            </article>

            COREVIA_TEMPLATE;
        $write($this->viewPath($this->slug . '/show'), $show);
    }
}
