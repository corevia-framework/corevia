<?php
declare(strict_types=1);
namespace CoreviaV404Doctor;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Cli\{Console, DoctorDiagnostics, AuthDiagnostics};
use Corevia\Core\{Corevia, Module, ModuleContext, Logger};
final class DisabledModule implements Module
{
    public function name(): string
    {
        return 'optional';
    }
    public function dependencies(): array
    {
        return [];
    }
    public function register(ModuleContext $context): void
    {
        throw new \RuntimeException('Disabled modules must never start.');
    }
}
function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new \RuntimeException($message);
    }
}
$base = sys_get_temp_dir() . '/corevia-v404-doctor-' . bin2hex(random_bytes(6));
mkdir($base, 0700);
foreach (['config', 'storage', 'public'] as $directory) {
    mkdir($base . '/' . $directory, 0700);
}
$saved = [];
foreach (
    [
        'APP_ENV',
        'APP_DEBUG',
        'APP_URL',
        'COREVIA_PROFILE',
        'COREVIA_BUILD_ARTIFACT',
        'COREVIA_STORAGE',
        'COREVIA_TRUSTED_PROXIES',
        'RUN_STORE'
    ]
    as $key
) {
    $saved[$key] = getenv($key);
    putenv($key);
}
try {
    putenv('APP_ENV=development');
    $GLOBALS['v404_doctor_profile'] = true;
    $bootstrap =
        '<?php return static function ($base) { $logger = new class implements \\Corevia\\Core\\Logger { public function log(string $level, string $message, array $context = []): void {} }; $app = \\Corevia\\Core\\Corevia::create($base, logger: $logger); if ($GLOBALS["v404_doctor_profile"]) { $app->profile("web"); $app->registry->add(new \\CoreviaV404Doctor\\DisabledModule(), false); } else { $app->compose([new \\CoreviaV404Doctor\\DisabledModule()], ["optional"]); } $app->boot(); return ["app" => $app, "storage" => $base . "/storage"]; };';
    file_put_contents($base . '/config/bootstrap.php', $bootstrap);
    foreach ([true, false] as $profile) {
        $GLOBALS['v404_doctor_profile'] = $profile;
        ob_start();
        $exit = (new Console($base))->run(['corevia', 'doctor']);
        $output = ob_get_clean();
        check($exit === 0, 'Disabled optional module incorrectly fails doctor.');
        check(str_contains($output, 'disabled'), 'Disabled module status lost.');
        if ($profile || !class_exists(\PDO::class)) {
            $record = json_decode($output, true, 64, JSON_THROW_ON_ERROR);
            check(
                $record['healthy'] && isset($record['authentication'], $record['diagnostics']),
                'Existing JSON contract lost.'
            );
        }
    }
    $auth = ['healthy' => true, 'status' => 'ok'];
    $diagnosis = DoctorDiagnostics::inspect($base, $auth);
    check($diagnosis['healthy'], 'Database-free application requires optional PDO.');
    check(
        !$diagnosis['database_connectivity_checked'] && !$diagnosis['web_document_root_verified'],
        'Unperformed checks reported as measured.'
    );
    putenv('APP_ENV=production');
    putenv('APP_DEBUG=true');
    $diagnosis = DoctorDiagnostics::inspect($base, $auth);
    check(!$diagnosis['healthy'], 'Unsafe production debug config accepted.');
    putenv('APP_DEBUG=false');
    putenv('COREVIA_STORAGE=' . $base . '/public');
    check(
        !DoctorDiagnostics::inspect($base, $auth)['healthy'],
        'Public storage boundary accepted.'
    );
    putenv('COREVIA_STORAGE');
    file_put_contents(
        $base . '/config/auth.php',
        '<?php return ["driver" => "sql", "connection" => "missing", "password" => "synthetic-private-db-password"];'
    );
    $diagnosis = DoctorDiagnostics::inspect($base, $auth);
    check(!$diagnosis['healthy'], 'Missing named SQL capability driver accepted.');
    check(
        !str_contains(json_encode($diagnosis), 'synthetic-private'),
        'Diagnostic exposes configuration.'
    );
    file_put_contents($base . '/public/keyfile', str_repeat('x', 32));
    file_put_contents(
        $base . '/config/auth.php',
        '<?php return ["mfa" => true, "key_file" => ' .
            var_export($base . '/public/keyfile', true) .
            '];'
    );
    $diagnosis = DoctorDiagnostics::inspect($base, $auth);
    $statuses = array_column($diagnosis['checks'], 'status', 'id');
    check(($statuses['auth_key'] ?? '') === 'ERROR', 'Public encryption key was accepted.');
    $moduleHealth = DoctorDiagnostics::moduleHealth([
        'failed' => [
            'status' => 'failed',
            'phase' => 'boot',
            'errors' => ['synthetic-private-module-config']
        ]
    ]);
    check(
        $moduleHealth['failed']['status'] === 'failed' &&
            count($moduleHealth['failed']['errors']) === 1 &&
            !str_contains(json_encode($moduleHealth), 'synthetic-private'),
        'Module diagnosis leaked details or changed its failure contract.'
    );
    unlink($base . '/config/auth.php');
    file_put_contents(
        $base . '/config/bootstrap.php',
        '<?php throw new RuntimeException("synthetic-private-bootstrap-value");'
    );
    ob_start();
    $exit = (new Console($base))->run(['corevia', 'doctor']);
    $output = ob_get_clean();
    check(
        $exit === 1 && !str_contains($output, 'synthetic-private'),
        'Bootstrap diagnostic exposed configuration.'
    );
    check(
        json_decode($output, true, 64, JSON_THROW_ON_ERROR)['error']['code'] === 'DIAGNOSIS_FAILED',
        'Bootstrap failure classification changed.'
    );
    file_put_contents($base . '/config/bootstrap.php', $bootstrap);
    foreach (['RuntimeException', 'InvalidArgumentException'] as $exception) {
        file_put_contents(
            $base . '/config/auth.php',
            '<?php throw new ' . $exception . '("synthetic-private-config-value");'
        );
        $failed = AuthDiagnostics::inspect($base);
        check(
            !$failed['healthy'] && !str_contains(json_encode($failed), 'synthetic-private'),
            'Auth config exception escaped or exposed credentials.'
        );
        ob_start();
        $exit = (new Console($base))->run(['corevia', 'doctor']);
        $output = ob_get_clean();
        check(
            $exit === 1 && !str_contains($output, 'synthetic-private'),
            'Doctor did not retain a redacted failing status.'
        );
        check(
            json_decode($output, true, 64, JSON_THROW_ON_ERROR)['healthy'] === false,
            'Doctor failure JSON contract changed.'
        );
    }
    echo "PASS doctor disabled modules, legacy/JSON contracts, severities, private storage/keys, selected drivers and privacy\n";
} finally {
    foreach ($saved as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
    foreach (glob($base . '/config/*') ?: [] as $file) {
        unlink($file);
    }
    foreach (['config', 'storage', 'public'] as $directory) {
        if ($directory === 'public' && is_file($base . '/public/keyfile')) {
            unlink($base . '/public/keyfile');
        }
        rmdir($base . '/' . $directory);
    }
    rmdir($base);
    unset($GLOBALS['v404_doctor_profile']);
}
