<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/autoload.php';
$storage = realpath(dirname(__DIR__, 2) . '/storage');
$base = realpath($argv[1] ?? '');
if (
    PHP_SAPI !== 'cli' ||
    $base === false ||
    dirname($base) !== $storage ||
    !str_starts_with(basename($base), 'v404-migration-race-')
) {
    throw new LogicException('Use an isolated migration-race directory inside storage.');
}
$connection = new Corevia\Persistence\SqlConnection(new PDO('sqlite:' . $base . '/data.sqlite'));
$connection->execute('PRAGMA busy_timeout=5000');
$runner = new Corevia\Persistence\MigrationRunner($connection);
echo json_encode($runner->up($base . '/migrations'), JSON_THROW_ON_ERROR), PHP_EOL;
