<?php
declare(strict_types=1);
namespace Corevia\Cli;
use Corevia\Core\ConfigRepository;

/** Read-only preflight. Never prints configuration values or requires optional SQL for a web app. */
final class DoctorDiagnostics
{
    public static function moduleHealth(array $health): array
    {
        foreach ($health as $name => $entry) {
            $entry['errors'] = array_fill(
                0,
                count($entry['errors'] ?? []),
                'Module diagnostic failed. Inspect its configuration privately.'
            );
            $health[$name] = $entry;
        }
        return $health;
    }
    private static function phpStatus(int $version): string
    {
        return $version >= 80200 ? 'PASS' : 'ERROR';
    }
    public static function inspect(string $base, array $authentication): array
    {
        $checks = [];
        $add = static function (
            string $id,
            string $status,
            string $message,
            string $remediation = ''
        ) use (&$checks): void {
            $checks[] = compact('id', 'status', 'message', 'remediation');
        };
        $add(
            'php',
            self::phpStatus(PHP_VERSION_ID),
            'PHP 8.2 or newer is required.',
            'Select a supported PHP executable for web and CLI.'
        );
        $add(
            'json',
            extension_loaded('json') ? 'PASS' : 'ERROR',
            'JSON runtime extension.',
            'Enable the JSON extension.'
        );
        $add(
            'authentication',
            $authentication['healthy']
                ? ($authentication['status'] === 'warning'
                    ? 'WARNING'
                    : 'PASS')
                : 'ERROR',
            'Application origin, cookie and trusted proxy policy.',
            'Export a matching APP_URL; production auth requires HTTPS. Configure only explicit trusted proxy IPs/CIDRs.'
        );
        $production = in_array(
            strtolower(getenv('APP_ENV') ?: 'development'),
            ['production', 'staging'],
            true
        );
        $debug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL);
        $add(
            'debug',
            $production && $debug ? 'ERROR' : 'PASS',
            'Debug setting for the selected environment.',
            'Disable APP_DEBUG in staging and production, then restart workers.'
        );
        $storage = getenv('COREVIA_STORAGE') ?: $base . '/storage';
        $writable = is_dir($storage)
            ? is_writable($storage)
            : !file_exists($storage) && is_writable(dirname($storage));
        $add(
            'storage',
            $writable ? 'PASS' : 'ERROR',
            'Private storage is writable or can be created.',
            'Create private storage and grant the application account write access.'
        );
        foreach (['cache', 'logs'] as $directory) {
            $path = $storage . '/' . $directory;
            $add(
                $directory,
                !file_exists($path) || (is_dir($path) && is_writable($path)) ? 'PASS' : 'ERROR',
                'Runtime ' . $directory . ' directory.',
                'Grant the application account directory write access; keep runtime files outside public/.'
            );
        }
        $log = $storage . '/runtime.log';
        $add(
            'runtime_log',
            !file_exists($log) || (is_file($log) && is_writable($log)) ? 'PASS' : 'ERROR',
            'Runtime log target.',
            'Provide a writable regular private log file and configure rotation.'
        );
        $add(
            'public_directory',
            is_dir($base . '/public') ? 'PASS' : 'ERROR',
            'Application public directory.',
            'Restore public/ and configure it as the web document root.'
        );
        $public = realpath($base . '/public');
        $private = realpath(is_dir($storage) ? $storage : dirname($storage));
        $normalize = static fn(string $path): string => (PHP_OS_FAMILY === 'Windows'
            ? strtolower(str_replace('\\', '/', $path))
            : $path) . '/';
        $add(
            'private_storage',
            $private !== false &&
            $public !== false &&
            !str_starts_with($normalize($private), $normalize($public))
                ? 'PASS'
                : 'ERROR',
            'Storage must be outside the public document root.',
            'Move private storage outside public/ and update COREVIA_STORAGE.'
        );
        $add(
            'document_root',
            'WARNING',
            'CLI cannot prove the active web-server document root.',
            'Verify the actual virtual host serves only public/; use hosting:check for target-specific evidence.'
        );
        try {
            $auth = is_file($base . '/config/auth.php')
                ? ConfigRepository::applicationFile($base, 'auth.php')
                : [];
            $settings = is_dir($base . '/config/settings')
                ? ConfigRepository::load(
                    $base . '/config/settings',
                    getenv('APP_ENV') ?: 'development'
                )
                : new ConfigRepository();
            $database = $settings->get('database', []);
            if (($auth['driver'] ?? '') === 'mongodb') {
                $add(
                    'mongodb_driver',
                    extension_loaded('mongodb') ? 'PASS' : 'ERROR',
                    'Driver required by selected MongoDB identities.',
                    'Enable the MongoDB PHP extension for the selected identity adapter.'
                );
            }
            if (
                ($auth['mfa'] ?? false) ||
                in_array($auth['delivery'] ?? '', ['smtp', 'sqlsmtp'], true)
            ) {
                $add(
                    'openssl',
                    extension_loaded('openssl') ? 'PASS' : 'ERROR',
                    'OpenSSL required by selected account security or TLS mail.',
                    'Enable OpenSSL for MFA/encrypted mail; do not downgrade TLS or remove existing MFA.'
                );
            }
            $connections = [];
            if (($auth['driver'] ?? '') === 'sql') {
                $connections[] = $auth['connection'] ?? null;
            }
            if ((getenv('RUN_STORE') ?: $settings->get('runtime.run_store')) === 'sql') {
                $connections[] = $settings->get('runtime.connection');
            }
            if ($settings->get('queue.connection') !== null) {
                $connections[] = $settings->get('queue.connection');
            }
            if (($auth['delivery'] ?? '') === 'sqlsmtp') {
                $connections[] = $auth['mail_connection'] ?? ($auth['connection'] ?? null);
            }
            $drivers = class_exists(\PDO::class) ? \PDO::getAvailableDrivers() : [];
            foreach ($connections as $index => $name) {
                $connection =
                    $database['connections'][$name ?? ($database['default'] ?? 'local')] ?? [];
                $driver = $connection['driver'] ?? '';
                if ($driver === 'pdo') {
                    $driver = strtok($connection['dsn'] ?? '', ':');
                }
                $add(
                    'sql_driver_' . $index,
                    in_array($driver, $drivers, true) ? 'PASS' : 'ERROR',
                    'Driver required by a selected SQL capability.',
                    'Enable the selected PDO driver and verify the private named connection; run db:check for connectivity.'
                );
            }
            if (($auth['mfa'] ?? false) || ($auth['delivery'] ?? '') === 'sqlsmtp') {
                $key = $auth['key_file'] ?? null;
                $valid =
                    is_string($key) &&
                    is_file($key) &&
                    !is_link($key) &&
                    is_readable($key) &&
                    filesize($key) === 32;
                if ($valid) {
                    $resolvedKey = realpath($key);
                    $valid =
                        $resolvedKey !== false &&
                        $public !== false &&
                        !str_starts_with($normalize($resolvedKey), $normalize($public)) &&
                        (PHP_OS_FAMILY === 'Windows' || (fileperms($key) & 0007) === 0);
                }
                $add(
                    'auth_key',
                    $valid ? 'PASS' : 'ERROR',
                    'Persisted account encryption key.',
                    'Provision the existing 32-byte private key outside public/; never replace a key to repair access.'
                );
            }
        } catch (\Throwable) {
            $add(
                'configuration',
                'ERROR',
                'Cannot inspect application configuration.',
                'Check configuration return types and named connections privately; no configuration values are printed.'
            );
        }
        if (!function_exists('proc_open')) {
            $add(
                'process_runtime',
                'WARNING',
                'Process execution is unavailable; PHP web features remain usable.',
                'Disable process-dependent integrations or run those workers on a supported host.'
            );
        }
        return [
            'healthy' => !in_array('ERROR', array_column($checks, 'status'), true),
            'checks' => $checks,
            'database_connectivity_checked' => false,
            'web_document_root_verified' => false
        ];
    }
}
