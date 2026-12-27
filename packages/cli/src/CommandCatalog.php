<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Core\ApplicationFiles;

final class CommandCatalog
{
    public const ALIASES = [
        'migrate' => 'migration:up',
        'migrate:status' => 'migration:status',
        'migrate:rollback' => 'migration:down'
    ];

    public static function entries(string $base): array
    {
        $names = explode(
            ' ',
            'about help list serve routes modules doctor test upgrade:check update:check config:cache cache:clear flow:list flow:run flow:show flow:inspect flow:retry flow:resume realtime:start realtime:stop worker:start worker:dispatch app:new app:upgrade app:graph app:compile app:verify app:inspect extension:check starter:auth starter:ai starter:upgrade hosting:prepare hosting:check deploy:check release:check openapi:export contract:compile db:status db:check db:migrate migration:status migration:up migration:down auth:migrate auth:outbox auth:roles mail:work mail:status mail:migrate coordination:migrate queue:status queue:dispatch queue:work'
        );
        $names = [
            ...$names,
            'profile:list',
            'profile:show',
            'route:list',
            'test:app',
            'seed:run',
            'admin:install',
            'starter:admin',
            'admin:status',
            'admin:user:create',
            'admin:user:list',
            'admin:user:reset-password',
            'admin:user:unlock',
            'admin:user:status',
            'flow:validate',
            'queue:failed',
            'queue:show',
            'queue:retry',
            'queue:cancel'
        ];
        foreach (
            [
                'module',
                'action',
                'flow',
                'event',
                'migration',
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
            ]
            as $kind
        ) {
            $names[] = 'make:' . $kind;
        }
        $result = [];
        foreach ([...$names, ...array_keys(self::ALIASES)] as $name) {
            $result[$name] = [
                'description' => self::description($name),
                'options' => self::options($name),
                'arguments' => self::arguments($name)
            ];
        }
        foreach (ApplicationFiles::manifest($base)['commands'] as $name => $entry) {
            if (
                !is_string($name) ||
                !preg_match('/^[a-z][a-z0-9:-]{0,79}$/D', $name) ||
                isset($result[$name]) ||
                !is_array($entry)
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or conflicting application command registration.'
                );
            }
            if (
                !is_string($entry['description'] ?? null) ||
                strlen($entry['description']) > 512 ||
                preg_match('/[\\x00-\\x1f\\x7f]/', $entry['description']) ||
                !is_array($entry['options'] ?? null)
            ) {
                throw new \InvalidArgumentException(
                    'Command metadata requires a bounded description and option schema.'
                );
            }
            foreach ($entry['options'] as $option => $type) {
                if (
                    !is_string($option) ||
                    !preg_match('/^[a-z][a-z0-9-]{0,63}$/D', $option) ||
                    !in_array($type, ['flag', 'value'], true)
                ) {
                    throw new \InvalidArgumentException('Invalid application command option.');
                }
            }
            $arguments = $entry['arguments'] ?? ['min' => 0, 'max' => 0];
            if (
                !is_int($arguments['min'] ?? null) ||
                !is_int($arguments['max'] ?? null) ||
                $arguments['min'] < 0 ||
                $arguments['max'] < $arguments['min'] ||
                $arguments['max'] > 16
            ) {
                throw new \InvalidArgumentException('Invalid application command argument bounds.');
            }
            ApplicationFiles::applicationClass($base, $entry['class'] ?? '');
            $result[$name] = $entry;
        }
        ksort($result, SORT_STRING);
        return $result;
    }

    private static function description(string $name): string
    {
        return match (true) {
            $name === 'make:crud'
                => 'Generate complete standalone CRUD or integrate with the installed admin using --admin; existing PHP is preserved.',
            str_starts_with($name, 'make:') => 'Generate app-owned ' .
                substr($name, 5) .
                ' files; existing files are never overwritten.',
            str_starts_with($name, 'migration:') || isset(self::ALIASES[$name])
                => 'Application SQL migrations; --module scopes history, --connection selects SQL.',
            $name === 'list' => 'List built-in and explicitly registered application commands.',
            $name === 'help' => 'Show command help. Options accept --key=value or --key value.',
            $name === 'serve'
                => 'Start the development HTTP server; derive APP_URL from its bind address when unset.',
            $name === 'doctor'
                => 'Check runtime, writable storage, APP_URL, auth cookie policy and explicit trusted proxies.',
            $name === 'route:list'
                => 'List methods, paths, names, handlers, middleware and owners; filter without executing handlers.',
            $name === 'admin:install' || $name === 'starter:admin'
                => 'Install or safely resume the admin panel using interactive or private JSON credentials.',
            $name === 'admin:status'
                => 'Inspect private installation progress and owned-file changes without changing schema.',
            $name === 'admin:user:create'
                => 'Create an admin member with explicit existing roles and private password input.',
            $name === 'admin:user:list'
                => 'List bounded, paginated identity metadata without credentials or session tokens.',
            $name === 'admin:user:status'
                => 'Show account access, admin membership, roles and MFA status by email.',
            $name === 'admin:user:reset-password'
                => 'Set a new password privately and revoke sessions; preserve MFA and access state.',
            $name === 'admin:user:unlock'
                => 'Unlock an admin account and clear its email login throttle; preserve MFA and IP limits.',
            str_starts_with($name, 'queue:')
                => 'Inspect or supervise SQL jobs with owner fencing; run coordination:migrate explicitly first.',
            str_starts_with($name, 'flow:')
                => 'Inspect, validate or execute a declared flow; automatic external exactly-once effects are not promised.',
            $name === 'app:new'
                => 'Create a new isolated application with selected features; refuse existing destinations.',
            $name === 'starter:auth'
                => 'Install a prebuilt auth starter without replacing application-owned files.',
            default => 'Corevia ' . $name . ' command.'
        };
    }

    private static function arguments(string $name): array
    {
        $name = self::ALIASES[$name] ?? $name;
        if (
            str_starts_with($name, 'make:') ||
            in_array(
                $name,
                [
                    'flow:run',
                    'flow:show',
                    'flow:inspect',
                    'flow:resume',
                    'worker:dispatch',
                    'queue:dispatch',
                    'queue:show',
                    'queue:retry',
                    'queue:cancel',
                    'app:new',
                    'extension:check',
                    'contract:compile'
                ],
                true
            )
        ) {
            return ['min' => 1, 'max' => 1];
        }
        return match ($name) {
            'flow:retry' => ['min' => 2, 'max' => 2],
            'help', 'db:check', 'db:migrate', 'test:app', 'seed:run', 'flow:validate' => [
                'min' => 0,
                'max' => 1
            ],
            default => ['min' => 0, 'max' => 0]
        };
    }

    private static function options(string $name): array
    {
        if (str_starts_with($name, 'make:')) {
            $kind = substr($name, 5);
            $mvc = ['module' => 'value', 'dry-run' => 'flag'];
            $specific = match ($kind) {
                'crud' => [
                    'admin' => 'flag',
                    'admin-path' => 'value',
                    'menu-label' => 'value',
                    'menu-icon' => 'value',
                    'menu-order' => 'value',
                    'menu-group' => 'value',
                    'fields' => 'value',
                    'table' => 'value',
                    'web' => 'flag',
                    'api' => 'flag',
                    'stack' => 'value',
                    'timestamps' => 'flag',
                    'model' => 'flag',
                    'controller' => 'flag',
                    'migration' => 'flag',
                    'requests' => 'flag',
                    'views' => 'flag',
                    'routes' => 'flag',
                    'tests' => 'flag',
                    ...array_fill_keys(
                        [
                            'no-model',
                            'no-controller',
                            'no-migration',
                            'no-requests',
                            'no-views',
                            'no-routes',
                            'no-tests'
                        ],
                        'flag'
                    )
                ],
                'controller' => ['resource' => 'flag', 'api' => 'flag', 'model' => 'value'],
                'model' => [
                    'fields' => 'value',
                    'table' => 'value',
                    'migration' => 'flag',
                    'timestamps' => 'flag'
                ],
                'view' => ['layout' => 'value', 'stack' => 'value'],
                'layout' => ['preset' => 'value', 'stack' => 'value'],
                'route' => [
                    'resource' => 'value',
                    'controller' => 'value',
                    'action' => 'value',
                    'method' => 'value',
                    'prefix' => 'value',
                    'name' => 'value',
                    'middleware' => 'value',
                    'api' => 'flag'
                ],
                'request', 'service', 'test', 'seeder', 'factory', 'policy', 'resource' => [
                    'model' => 'value',
                    'fields' => 'value'
                ],
                'middleware', 'job', 'command', 'component' => [],
                default => null
            };
            if ($specific !== null) {
                return [...$mvc, ...$specific];
            }
            return match ($kind) {
                'module' => [
                    'depends' => 'value',
                    'profiles' => 'value',
                    'priority' => 'value',
                    'disabled' => 'flag',
                    'dry-run' => 'flag'
                ],
                'action' => ['module' => 'value', 'dry-run' => 'flag'],
                'flow' => ['module' => 'value', 'action' => 'value', 'dry-run' => 'flag'],
                'migration' => [
                    'module' => 'value',
                    'create' => 'value',
                    'table' => 'value',
                    'fields' => 'value',
                    'add' => 'flag',
                    'timestamps' => 'flag',
                    'dry-run' => 'flag'
                ],
                default => [
                    'module' => 'value',
                    'model' => 'value',
                    'fields' => 'value',
                    'table' => 'value',
                    'resource' => substr($name, 5) === 'route' ? 'value' : 'flag',
                    'api' => 'flag',
                    'web' => 'flag',
                    'migration' => 'flag',
                    'layout' => 'value',
                    'preset' => 'value',
                    'stack' => 'value',
                    'controller' => 'value',
                    'action' => 'value',
                    'method' => 'value',
                    'prefix' => 'value',
                    'name' => 'value',
                    'middleware' => 'value',
                    'dry-run' => 'flag'
                ]
            };
        }
        if (str_starts_with($name, 'migration:') || isset(self::ALIASES[$name])) {
            return [
                'module' => 'value',
                'directory' => 'value',
                'connection' => 'value',
                'steps' => 'value'
            ];
        }
        $values = match ($name) {
            'serve', 'realtime:start' => ['host', 'port'],
            'admin:install', 'starter:admin' => [
                'stack',
                'connection',
                'layout',
                'theme',
                'primary-color',
                'secondary-color',
                'credentials-file'
            ],
            'admin:user:create' => ['roles', 'credentials-file'],
            'admin:user:reset-password' => ['email', 'credentials-file'],
            'admin:user:unlock', 'admin:user:status' => ['email'],
            'admin:user:list' => ['page', 'per-page', 'search'],
            'route:list' => ['method', 'module', 'name', 'path'],
            'doctor' => ['port'],
            'flow:run' => ['input', 'key'],
            'flow:resume' => ['event'],
            'worker:dispatch' => ['input', 'delay'],
            'config:cache', 'cache:clear' => ['env'],
            'app:new' => ['features', 'stack', 'database', 'runtime-path'],
            'app:upgrade' => ['from', 'output', 'runtime-path'],
            'extension:check' => ['features'],
            'starter:auth' => ['stack', 'path'],
            'starter:ai', 'starter:upgrade' => ['path'],
            'hosting:prepare' => ['target', 'output'],
            'hosting:check' => ['target', 'requirements', 'public-path'],
            'openapi:export' => ['title', 'version'],
            'contract:compile' => ['output'],
            'app:graph', 'app:compile', 'app:verify', 'app:inspect' => ['output', 'key-file'],
            'auth:outbox' => ['show'],
            'auth:roles' => ['email', 'set', 'tenant'],
            'mail:work' => ['max'],
            'queue:dispatch' => ['input'],
            'queue:work' => ['max', 'budget-ms', 'lease', 'job-budget-ms'],
            'queue:failed' => ['limit'],
            default => []
        };
        $flags = match ($name) {
            'app:new', 'starter:ai', 'hosting:prepare' => ['dry-run'],
            'admin:install', 'starter:admin' => ['dry-run', 'credentials-stdin'],
            'admin:user:create', 'admin:user:reset-password' => ['credentials-stdin'],
            'app:upgrade' => ['offline', 'dry-run'],
            'starter:auth' => ['dry-run', 'check'],
            'contract:compile' => ['check'],
            'update:check' => ['offline'],
            'deploy:check' => ['multi-host'],
            'queue:dispatch' => ['idempotent'],
            'queue:work', 'worker:start', 'mail:work' => ['once'],
            default => []
        };
        return [...array_fill_keys($values, 'value'), ...array_fill_keys($flags, 'flag')];
    }

    public static function parse(array $argv, string $base): array
    {
        $command = $argv[1] ?? 'help';
        if ($command === '--help' || $command === '-h') {
            $command = 'help';
        }
        if ($command === '--version' || $command === '-V') {
            if (count($argv) !== 2) {
                throw new \InvalidArgumentException(
                    'The global version flag does not accept arguments or options.'
                );
            }
            return [['version'], []];
        }
        $entries = self::entries($base);
        if (!isset($entries[$command])) {
            $suggestions = array_keys($entries);
            usort(
                $suggestions,
                static fn(string $a, string $b): int => levenshtein($command, $a) <=>
                    levenshtein($command, $b)
            );
            throw new \InvalidArgumentException(
                'Unknown command: ' .
                    $command .
                    '. Did you mean ' .
                    implode(', ', array_slice($suggestions, 0, 3)) .
                    '? Run php corevia list.'
            );
        }
        $positionals = [];
        $options = [];
        $args = array_slice($argv, 2);
        $schema = $entries[$command]['options'] ?? [];
        for ($index = 0; $index < count($args); $index++) {
            $arg = $args[$index];
            if ($arg === '--help' || $arg === '-h') {
                return [['help', $command], []];
            }
            if (!str_starts_with($arg, '--')) {
                $positionals[] = $arg;
                continue;
            }
            [$key, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, null);
            if ($key === '' || isset($options[$key])) {
                throw new \InvalidArgumentException('Invalid or duplicate CLI option.');
            }
            if (!array_key_exists($key, $schema)) {
                throw new \InvalidArgumentException(
                    'Unknown option --' . $key . ' for ' . $command
                );
            }
            $type =
                $schema[$key] ??
                (in_array(
                    $key,
                    ['once', 'offline', 'dry-run', 'check', 'idempotent', 'multi-host'],
                    true
                )
                    ? 'flag'
                    : 'legacy');
            if ($type === 'flag') {
                if ($value !== null) {
                    throw new \InvalidArgumentException(
                        'Flag --' . $key . ' does not accept a value.'
                    );
                }
                $value = 'true';
            } elseif (
                $value === null &&
                isset($args[$index + 1]) &&
                !str_starts_with($args[$index + 1], '--')
            ) {
                $value = $args[++$index];
            } elseif ($value === null && $type === 'value') {
                throw new \InvalidArgumentException('Option --' . $key . ' requires a value.');
            }
            $options[$key] = $value ?? 'true';
        }
        $limits = $entries[$command]['arguments'] ?? ['min' => 0, 'max' => 0];
        if (
            count($positionals) < ($limits['min'] ?? 0) ||
            count($positionals) > ($limits['max'] ?? 0)
        ) {
            throw new \InvalidArgumentException(
                'Invalid arguments for ' . $command . '. Run php corevia help ' . $command
            );
        }
        return [[self::ALIASES[$command] ?? $command, ...$positionals], $options];
    }

    public static function help(string $base, ?string $name = null): string
    {
        $entries = self::entries($base);
        if ($name !== null && !isset($entries[$name])) {
            throw new \InvalidArgumentException('Unknown help command: ' . $name);
        }
        if ($name !== null) {
            $entry = $entries[$name];
            $text =
                "php corevia $name" .
                (str_starts_with($name, 'make:')
                    ? ' <Name>'
                    : match ($name) {
                        'app:new' => ' <new-directory>',
                        'flow:retry' => ' <run-id> <step-index>',
                        'flow:run', 'worker:dispatch' => ' <flow-name>',
                        'flow:show', 'flow:inspect', 'flow:resume' => ' <run-id>',
                        'queue:show', 'queue:retry', 'queue:cancel' => ' <job-id>',
                        default => ''
                    }) .
                "\n" .
                $entry['description'] .
                "\n";
            foreach ($entry['options'] ?? [] as $option => $type) {
                $text .= '  --' . $option . ($type === 'flag' ? '' : '=<value>') . "\n";
            }
            if ($name === 'make:crud') {
                $text .=
                    "Admin: php corevia make:crud Invoice --admin --module=Billing --fields=reference:string --menu-label=Invoices --menu-icon=file --menu-order=10 --menu-group=Finance\nExisting resources: repeat with --admin and the same --module; only route/menu JSON is added or updated.\nAdmin inherits theme/layout/branding, mounts /admin/<resource> and /admin/api/<resource>, and registers view/create/update/delete permissions.\n";
            }
            return $text .
                "Use --key=value or --key value; quote an entire --fields value. No overwrite/force mode.\n";
        }
        $text = "Corevia commands (explicit registration; no directory scanning)\n\n";
        foreach ($entries as $command => $entry) {
            $text .= str_pad($command, 24) . $entry['description'] . "\n";
        }
        return $text . "\nphp corevia help <command>\nphp corevia --version (or -V)\n";
    }
}
