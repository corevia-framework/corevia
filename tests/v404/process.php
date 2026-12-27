<?php
declare(strict_types=1);
namespace CoreviaV404Process;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Cli\Console;
if (!function_exists('proc_open')) {
    echo "SKIP process test: process execution unavailable\n";
    exit(0);
}
$base = dirname(__DIR__, 2) . '/storage/v404-process-' . bin2hex(random_bytes(6));
mkdir($base, 0700);
$app = $base . '/application ! and % punctuation';
mkdir($app, 0700);
mkdir($app . '/tests', 0700);
file_put_contents(
    $app . '/tests/run.php',
    '<?php echo json_encode(["path" => __FILE__, "literal" => "! % fixture"], JSON_THROW_ON_ERROR), PHP_EOL;'
);
$bufferLevel = ob_get_level();
try {
    ob_start();
    $status = (new Console($app))->run(['corevia', 'test']);
    $output = ob_get_clean();
    if ($status !== 0) {
        throw new \RuntimeException('Native PHP test launch failed for a punctuation path.');
    }
    $data = json_decode(trim($output), true, 32, JSON_THROW_ON_ERROR);
    if (
        realpath($data['path']) !== realpath($app . '/tests/run.php') ||
        $data['literal'] !== '! % fixture'
    ) {
        throw new \RuntimeException('Process arguments or streamed output were changed.');
    }
    echo "PASS shell-free PHP child arguments/output with spaces, exclamation and percent in application paths\n";
} finally {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
    unlink($app . '/tests/run.php');
    rmdir($app . '/tests');
    rmdir($app);
    rmdir($base);
}
