<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Core\{ApplicationFiles, ConfigRepository};
use Corevia\Persistence\{DatabaseManager, MigrationRunner, SqlConnection};

final class MigrationPaths
{
    public static function directories(string $base, ?string $module = null): array
    {
        $manifest = ApplicationFiles::manifest($base);
        $paths = ['application' => 'database/migrations'];
        foreach ($manifest['modules'] as $name => $entry) {
            if ($module === null && ($entry['enabled'] ?? true) !== true) {
                continue;
            }
            $paths[$name] = dirname($entry['manifest']) . '/database/migrations';
        }
        if ($module !== null) {
            ApplicationFiles::identifier($module);
            if (!isset($paths[$module])) {
                throw new \InvalidArgumentException('Unknown module: ' . $module);
            }
            $paths = [$module => $paths[$module]];
        }
        foreach ($paths as $name => $relative) {
            $paths[$name] = ApplicationFiles::path($base, $relative);
        }
        return $paths;
    }

    public static function connection(string $base, ?string $name = null): SqlConnection
    {
        $config = ConfigRepository::load(
            $base . '/config/settings',
            getenv('APP_ENV') ?: 'development'
        );
        $settings = $config->get('database', []);
        $name ??= $settings['default'] ?? 'sqlite';
        $driver = $settings['connections'][$name]['driver'] ?? '';
        if ($driver === 'json' && isset($settings['connections']['sqlite'])) {
            $name = 'sqlite';
        }
        return (new DatabaseManager($settings))->sql($name);
    }

    public static function run(string $base, string $command, array $options): array
    {
        if (array_diff(array_keys($options), ['module', 'directory', 'connection', 'steps'])) {
            throw new \InvalidArgumentException('Unknown migration option.');
        }
        $connection = self::connection($base, $options['connection'] ?? null);
        if (isset($options['directory'], $options['module'])) {
            throw new \InvalidArgumentException('Choose --directory or --module.');
        }
        $paths = isset($options['directory'])
            ? ['application' => $options['directory']]
            : self::directories($base, $options['module'] ?? null);
        $result = [];
        foreach ($paths as $scope => $directory) {
            if (!is_dir($directory)) {
                if (isset($options['directory']) || isset($options['module'])) {
                    throw new \InvalidArgumentException(
                        'Migration directory does not exist. Generate a migration first.'
                    );
                }
                continue;
            }
            $table =
                $scope === 'application'
                    ? 'cv_app_migrations'
                    : 'cv_app_migrations_' . substr(hash('sha256', $scope), 0, 16);
            $runner = new MigrationRunner($connection, $table);
            $result[$scope] = match ($command) {
                'migration:status' => $runner->status($directory),
                'migration:down' => $runner->down(
                    $directory,
                    filter_var($options['steps'] ?? 1, FILTER_VALIDATE_INT) ?:
                    throw new \InvalidArgumentException('Invalid rollback steps.')
                ),
                default => $runner->up($directory)
            };
        }
        return count($result) === 1 && isset($result['application'])
            ? $result['application']
            : ['scopes' => $result];
    }
}
