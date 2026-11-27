<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Core\{ApplicationFiles, RuntimeProfile};
use Corevia\Persistence\SchemaDefinition;

final class ScaffoldGenerator
{
    private ScaffoldPlan $plan;
    private array $manifest;

    public function __construct(private readonly string $basePath)
    {
        $this->plan = new ScaffoldPlan($basePath);
        $this->manifest = ApplicationFiles::manifest($basePath);
    }

    public function generate(string $kind, string $name, array $options): array
    {
        $allowed = match ($kind) {
            'module' => ['disabled','depends','priority','profiles','dry-run'],
            'action' => ['module','dry-run'],
            'flow' => ['module','action','dry-run'],
            'migration' => ['module','create','table','fields','add','timestamps','dry-run'],
            default => throw new \InvalidArgumentException('Unsupported generator: ' . $kind),
        };
        if (array_diff(array_keys($options), $allowed)) { throw new \InvalidArgumentException('Unknown option for make:' . $kind); }
        ApplicationFiles::identifier($name);
        if ($kind === 'module') { $this->module($name, $options); }
        elseif ($kind === 'migration') { $this->migration($name, $options); }
        else { $this->moduleMember($kind, $name, $options); }
        $this->plan->json('config/scaffolds.json', $this->manifest);
        return $this->plan->apply(isset($options['dry-run']));
    }

    public static function snake(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    private function module(string $name, array $options): void
    {
        if (isset($this->manifest['modules'][$name])) { throw new \LogicException('Module is already registered: ' . $name); }
        $id = strtolower($name); $class = 'App\\' . $name . '\\' . $name . 'Module';
        foreach ($this->manifest['modules'] as $entry) {
            if ($entry['id'] === $id) { throw new \LogicException('Duplicate module ID: ' . $id); }
        }
        $priority = filter_var($options['priority'] ?? 0, FILTER_VALIDATE_INT);
        if ($priority === false || abs($priority) > 1000) { throw new \InvalidArgumentException('Module priority must be -1000..1000.'); }
        $profiles = explode(',', $options['profiles'] ?? 'web,api,full');
        foreach ($profiles as $profile) { RuntimeProfile::featuresFor($profile); }
        $dependencies = ($options['depends'] ?? '') === '' ? [] : array_map('strtolower', explode(',', $options['depends']));
        foreach ($dependencies as $dependency) {
            if (!preg_match('/^[a-z][a-z0-9_.-]{0,79}$/D', $dependency)) { throw new \InvalidArgumentException('Invalid module dependency.'); }
        }
        $file = 'app/' . $name . '/module.json';
        $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace App\\$name;\n\nfinal class {$name}Module extends \\Corevia\\Core\\GeneratedModule\n{\n    protected const MANIFEST = __DIR__ . '/module.json';\n}\n";
        $this->plan->create('app/' . $name . '/' . $name . 'Module.php', $source);
        $this->plan->create($file, json_encode(['id'=>$id,'dependencies'=>array_values(array_unique($dependencies)),'actions'=>new \stdClass(),'flows'=>new \stdClass()], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
        $this->manifest['modules'][$name] = ['id'=>$id,'class'=>$class,'manifest'=>$file,'enabled'=>!isset($options['disabled']),'priority'=>$priority,'profiles'=>array_values(array_unique($profiles))];
    }

    public function scope(?string $module): array
    {
        if ($module === null) { return ['directory'=>'app','namespace'=>'App','views'=>'resources/views','module'=>null]; }
        ApplicationFiles::identifier($module);
        $entry = $this->manifest['modules'][$module] ?? throw new \InvalidArgumentException('Unknown module: ' . $module . '. Run make:module first.');
        $file = ApplicationFiles::path($this->basePath, $entry['manifest'], true);
        return ['directory'=>str_replace('\\','/',dirname($entry['manifest'])),'namespace'=>substr($entry['class'],0,(int)strrpos($entry['class'],'\\')),
            'views'=>'resources/views/modules/' . strtolower($module),'module'=>$module,'file'=>$file,'relative'=>$entry['manifest'],'entry'=>$entry];
    }

    private function moduleMember(string $kind, string $name, array $options): void
    {
        $scope = $this->scope($options['module'] ?? null);
        if ($scope['module'] === null) { throw new \InvalidArgumentException('Choose --module for automatic action/flow registration; legacy unqualified generation remains available.'); }
        $data = ApplicationFiles::json($scope['file']);
        $public = $data['id'] . '.' . self::snake($name);
        if (strlen($public) > 128) { throw new \InvalidArgumentException('Public action/flow name exceeds 128 characters.'); }
        $group = $kind === 'action' ? 'Actions' : 'Flows';
        $class = $scope['namespace'] . '\\' . $group . '\\' . $name;
        if (isset($data[$kind === 'action' ? 'actions' : 'flows'][$public])) { throw new \LogicException('Duplicate public registration: ' . $public); }
        $namespace = $scope['namespace'] . '\\' . $group;
        if ($kind === 'action') {
            $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace $namespace;\n\nuse Corevia\\Core\\{Action, ExecutionContext, State};\n\nfinal class $name implements Action\n{\n    public function handle(State \$state, ExecutionContext \$context): State\n    {\n        // External effects must separately honor \$context->operationKey(self::class).\n        \$state->data['executed'][] = self::class;\n        return \$state;\n    }\n}\n";
            $data['actions'][$public] = $class;
        } else {
            $action = $options['action'] ?? array_key_last($data['actions']);
            if ($action === null || !isset($data['actions'][$action])) { throw new \InvalidArgumentException('Generate an owning action first, or choose its public name with --action.'); }
            $source = "<?php\n\ndeclare(strict_types=1);\n\nnamespace $namespace;\n\nuse Corevia\\Core\\Flow;\n\nfinal class $name\n{\n    public static function define(): Flow\n    {\n        return Flow::define(" . var_export($public, true) . ")->step(" . var_export($action, true) . ")->critical();\n    }\n}\n";
            $data['flows'][$public] = $class;
        }
        $this->plan->create($scope['directory'] . '/' . $group . '/' . $name . '.php', $source);
        $this->plan->json($scope['relative'], $data);
    }

    private function migration(string $name, array $options): void
    {
        $scope = $this->scope($options['module'] ?? null);
        $directory = $scope['module'] === null ? 'database/migrations' : $scope['directory'] . '/database/migrations';
        $table = $options['create'] ?? $options['table'] ?? null;
        if ($table === null && preg_match('/^Create(.+)Table$/D', $name, $match)) { $table = self::snake($match[1]); }
        if (!is_string($table)) { throw new \InvalidArgumentException('Provide --create=table or --table=table --add with explicit fields.'); }
        $schema = SchemaDefinition::parse($options['fields'] ?? 'name:string');
        $id = gmdate('YmdHis') . sprintf('%06d', (int)((microtime(true) - floor(microtime(true))) * 1000000)) . '_' . self::snake($name);
        $path = ApplicationFiles::path($this->basePath, $directory);
        foreach (is_dir($path) ? (glob($path . '/*.json') ?: []) : [] as $existing) {
            if (str_ends_with(basename($existing), '_' . self::snake($name) . '.json')) { throw new \LogicException('Migration name already exists: ' . $name); }
        }
        if (strlen($id) > 120) { throw new \InvalidArgumentException('Migration name exceeds the history ID bound.'); }
        $data = SchemaDefinition::migration($id, $table, $schema, isset($options['add']) ? 'add' : 'create', isset($options['timestamps']));
        $this->plan->create($directory . '/' . $id . '.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    }
}
