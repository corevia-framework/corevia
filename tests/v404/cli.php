<?php
declare(strict_types=1);
namespace CoreviaV404Cli;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Cli\{Console, CommandCatalog, ReleaseReadiness};
use Corevia\Core\Version;
$root = dirname(__DIR__, 2);
foreach (['--version', '-V'] as $command) {
    ob_start();
    $exit = (new Console($root))->run(['corevia', $command]);
    $text = ob_get_clean();
    if ($exit !== 0 || trim($text) !== 'Corevia ' . Version::VERSION) {
        throw new \RuntimeException('Conventional version command failed.');
    }
}
foreach ([['corevia', '--version', 'extra'], ['corevia', 'version', '--unknown']] as $args) {
    try {
        CommandCatalog::parse($args, $root);
    } catch (\InvalidArgumentException) {
        continue;
    }
    throw new \RuntimeException('Version command silently accepted invalid input.');
}
[$arguments] = CommandCatalog::parse(['corevia', 'make:crud', '--help'], $root);
if ($arguments !== ['help', 'make:crud']) {
    throw new \RuntimeException('Existing help behavior changed.');
}
$app = $root . '/storage/v404-release-app-' . bin2hex(random_bytes(6));
mkdir($app, 0700);
try {
    $report = ReleaseReadiness::report($app);
    if (
        $report['ready'] !== false ||
        $report['applicability'] !== 'application_installation' ||
        $report['checks']['source_checkout_present'] !== false ||
        !in_array('github_ci', $report['not_applicable_checks'], true)
    ) {
        throw new \RuntimeException(
            'Non-Git application accidentally inspected its parent repository.'
        );
    }
    mkdir($app . '/config', 0700);
    mkdir($app . '/app/Commands', 0700, true);
    file_put_contents(
        $app . '/app/Commands/LegacyVersion.php',
        '<?php namespace App\\Commands; final class LegacyVersion implements \\Corevia\\Cli\\ApplicationCommand { public function run(\\Corevia\\Cli\\CommandInput $input): array { return ["application_version" => "retained"]; } }'
    );
    // This in-process fixture uses the framework checkout's loader; register its app-owned class explicitly.
    require $app . '/app/Commands/LegacyVersion.php';
    file_put_contents(
        $app . '/config/scaffolds.json',
        json_encode(
            [
                'format' => 1,
                'commands' => [
                    'version' => [
                        'class' => 'App\\Commands\\LegacyVersion',
                        'description' => 'Existing app version',
                        'options' => [],
                        'arguments' => ['min' => 0, 'max' => 0]
                    ]
                ]
            ],
            JSON_THROW_ON_ERROR
        )
    );
    file_put_contents(
        $app . '/config/runtime.php',
        '<?php return static function ($base) { $app = \\Corevia\\Core\\Corevia::create($base); $app->compose([]); $app->boot(); return ["app" => $app]; };'
    );
    ob_start();
    $status = (new Console($app))->run(['corevia', 'version']);
    $custom = json_decode(ob_get_clean(), true, 32, JSON_THROW_ON_ERROR);
    if ($status !== 0 || ($custom['application_version'] ?? '') !== 'retained') {
        throw new \RuntimeException(
            'Global version flags shadowed an application-owned version command.'
        );
    }
    ob_start();
    $status = (new Console($app))->run(['corevia', '--version']);
    $framework = trim(ob_get_clean());
    if ($status !== 0 || $framework !== 'Corevia ' . Version::VERSION) {
        throw new \RuntimeException('Global flag dispatched to an application command.');
    }
} finally {
    foreach (
        ['config/scaffolds.json', 'config/runtime.php', 'app/Commands/LegacyVersion.php']
        as $file
    ) {
        if (is_file($app . '/' . $file)) {
            unlink($app . '/' . $file);
        }
    }
    foreach (['app/Commands', 'app', 'config'] as $directory) {
        if (is_dir($app . '/' . $directory)) {
            rmdir($app . '/' . $directory);
        }
    }
    rmdir($app);
}
echo "PASS global version/help, preserved custom version command, invalid arguments and non-Git release applicability\n";
