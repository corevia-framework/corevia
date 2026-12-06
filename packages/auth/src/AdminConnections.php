<?php
declare(strict_types=1);
namespace Corevia\Auth;

use Corevia\Core\{ApplicationFiles, ConfigRepository};
use Corevia\Persistence\{DatabaseManager, SqlConnection};

/** Separate metadata/identity connections; no application credential file is edited. */
final class AdminConnections
{
    public static function selection(string $base, ?string $connection = null): array
    {
        $settings = ConfigRepository::load(
            $base . '/config/settings',
            getenv('APP_ENV') ?: 'development'
        )->get('database', []);
        $name = $connection ?? ($settings['default'] ?? 'sqlite');
        $configuration = $settings['connections'][$name] ?? [];
        $driver = $configuration['driver'] ?? '';
        if ($driver === 'pdo') {
            $driver = strtok($configuration['dsn'] ?? '', ':');
        }
        if (in_array($driver, ['mysql', 'pgsql'], true)) {
            $selection = ['metadata_driver' => $driver, 'metadata_connection' => $name];
        } elseif ($connection !== null && $driver !== 'sqlite') {
            throw new \InvalidArgumentException(
                'Admin metadata requires a configured SQLite, MySQL or PostgreSQL connection.'
            );
        } else {
            // SQLite metadata is a separate private file so auth and business transactions do not contend on one file.
            $selection = ['metadata_driver' => 'sqlite', 'metadata_connection' => null];
        }
        if (
            !class_exists(\PDO::class) ||
            !in_array($selection['metadata_driver'], \PDO::getAvailableDrivers(), true)
        ) {
            throw new \LogicException(
                'Enable pdo_' .
                    $selection['metadata_driver'] .
                    ' for the selected admin metadata connection.'
            );
        }
        return $selection;
    }

    public static function open(
        string $base,
        array $definition,
        bool $identity = false,
        bool $create = false
    ): SqlConnection {
        $driver = $definition['metadata_driver'] ?? 'sqlite';
        if (($definition['metadata_connection'] ?? null) !== null) {
            $settings = ConfigRepository::load(
                $base . '/config/settings',
                getenv('APP_ENV') ?: 'development'
            )->get('database', []);
            $db = (new DatabaseManager($settings))->sql($definition['metadata_connection']);
            if ($db->driver() !== $driver || !in_array($driver, ['mysql', 'pgsql'], true)) {
                throw new \LogicException(
                    'Admin connection driver changed; migrate the installation explicitly.'
                );
            }
            return $db;
        }
        if ($driver !== 'sqlite') {
            throw new \InvalidArgumentException('Invalid private admin connection.');
        }
        $path = ApplicationFiles::path(
            $base,
            $definition[$identity ? 'identity_database' : 'database'] ?? '',
            !$create
        );
        $db = SqlConnection::connect(['driver' => 'sqlite', 'database' => $path]);
        $db->execute('PRAGMA busy_timeout=5000');
        if ($create && !chmod($path, 0600)) {
            throw new \RuntimeException('Cannot secure the private admin database.');
        }
        return $db;
    }

    public static function refuseExisting(SqlConnection $db, bool $identity = false): void
    {
        foreach (
            $identity
                ? ['cv_admin_auth_users', 'cv_admin_auth_mutex']
                : [
                    'cv_admin_mutex',
                    'cv_admin_users',
                    'cv_admin_roles',
                    'cv_admin_settings',
                    'cv_admin_audit',
                    'cv_admin_migrations'
                ]
            as $table
        ) {
            try {
                $db->select('SELECT 1 FROM ' . $db->quoteIdentifier($table) . ' WHERE 1=0');
            } catch (\PDOException $error) {
                $state = $error->errorInfo[0] ?? '';
                $code = (int) ($error->errorInfo[1] ?? 0);
                if (
                    in_array($state, ['42P01', '42S02'], true) ||
                    ($db->driver() === 'sqlite' &&
                        $code === 1 &&
                        str_contains($error->getMessage(), 'no such table'))
                ) {
                    continue;
                }
                throw $error;
            }
            throw new \LogicException(
                'An existing admin schema has no installation receipt; refusing to adopt or overwrite it.'
            );
        }
    }
}
