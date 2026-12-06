<?php
declare(strict_types=1);
namespace CoreviaDistributedTests;
require dirname(__DIR__, 2) . '/autoload.php';
require_once dirname(__DIR__) . '/support/Services.php';
use Corevia\Core\{JobWorker, ScopeManager};
use Corevia\Persistence\{SqlConnection, SqlCoordinator};
use Corevia\Auth\{AccountMessage, MailTransport, SecretBox, SqlMailQueue};
function check(bool $ok): void
{
    if (!$ok) {
        throw new \RuntimeException('Coordination assertion failed.');
    }
}
function rejects(callable $work): void
{
    try {
        $work();
    } catch (\Throwable) {
        return;
    }
    throw new \RuntimeException('Expected coordination rejection.');
}
function contract(SqlConnection $db, string $prefix): void
{
    $q = new SqlCoordinator($db, $prefix, 2);
    $q->migrate();
    $q->migrate();
    $now = $q->clock();
    check(abs(time() - $now) < 5);
    rejects(fn() => $db->transaction(fn() => $q->dispatch('task', [], true, $now)));
    rejects(fn() => $q->dispatch('unsafe', [], false, $now));
    $id = $q->dispatch('test', [], true, $now);
    $first = $q->claim($now, 10);
    check($first->id === $id && $q->claim($now, 10) === null);
    $second = $q->claim($now + 11, 10);
    check(
        $second->attempt === 2 &&
            !$q->complete($first, [], $now + 11) &&
            !$q->renew($first, $now + 11)
    );
    check($q->renew($second, $now + 12, 20) && $q->complete($second, ['ok' => true], $now + 13));
    check(!str_contains(json_encode($first), $first->token()));
    $id = $q->dispatch('retry', [], true, $now);
    $retry = $q->claim($now, 10);
    check($q->fail($retry, $now) && $q->claim($now) === null);
    $retry = $q->claim($now + 6, 10);
    check($retry->attempt === 2 && $q->fail($retry, $now + 6));
    check($q->status()['dead'] === 1);
    $lease = $q->acquire('singleton-scheduler', $now, 10);
    check($lease !== null && $q->acquire('singleton-scheduler', $now, 10) === null);
    $new = $q->acquire('singleton-scheduler', $now + 11, 10);
    check(
        $new->fence === $lease->fence + 1 &&
            !$q->release($lease, $now + 11) &&
            $q->release($new, $now + 12)
    );
    $next = $q->acquire('singleton-scheduler', $now + 13, 10);
    check($next->fence === $new->fence + 1);
    $scopes = new ScopeManager();
    $closed = false;
    $q->dispatch('cleanup', [], true, $now);
    $worker = new JobWorker($q, $scopes, [
        'cleanup' => static function (array $input, $claim, $scope) use (&$closed): array {
            $scope->onClose(static function () use (&$closed): void {
                $closed = true;
            });
            throw new \RuntimeException('private error must not persist');
        }
    ]);
    check($worker->once()['status'] === 'failed' && $closed && $scopes->activeCount() === 0);
    $q->dispatch('unknown', [], true, $now);
    check((new JobWorker($q, $scopes, []))->once()['status'] === 'unknown_task');
    if (function_exists('openssl_encrypt')) {
        $transport = new class implements MailTransport {
            public int $sent = 0;
            public function send(string $id, AccountMessage $message): void
            {
                $this->sent++;
            }
        };
        $mailQueue = new SqlCoordinator($db, $prefix . 'm');
        $mail = new SqlMailQueue($mailQueue, new SecretBox(random_bytes(32)), $transport);
        $mail->migrate();
        $mail->deliver(
            new AccountMessage(
                'private@example.test',
                'reset',
                $now + 600,
                'https://example.test/reset#token=private-token'
            )
        );
        $rows = $db->select('SELECT input FROM ' . $db->quoteIdentifier($prefix . 'm_jobs'));
        check(
            !str_contains($rows[0]['input'], 'private@example.test') &&
                !str_contains($rows[0]['input'], 'private-token')
        );
        check($mail->workOnce()['status'] === 'completed' && $transport->sent === 1);
    }
}
if (!class_exists(\PDO::class) || !in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
    echo "SKIP SQL coordination: no SQLite PDO driver\n";
    return;
}
$path = sys_get_temp_dir() . '/corevia-coordination-' . bin2hex(random_bytes(6)) . '.sqlite';
$db = SqlConnection::connect([
    'driver' => 'sqlite',
    'database' => $path,
    'options' => [\PDO::ATTR_TIMEOUT => 10]
]);
try {
    contract($db, 'cv_work_test');
    $race = new SqlCoordinator($db, 'cv_race');
    $race->migrate();
    $id = $race->dispatch('one', [], true, $race->clock());
    $program =
        'require $argv[1];$db=Corevia\\Persistence\\SqlConnection::connect(["driver"=>"sqlite","database"=>$argv[2],"options"=>[PDO::ATTR_TIMEOUT=>10]]);$q=new Corevia\\Persistence\\SqlCoordinator($db,"cv_race");echo json_encode($q->claim($q->clock())?->id);';
    $children = [];
    foreach ([1, 2] as $number) {
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, '-r', $program, dirname(__DIR__, 2) . '/autoload.php', $path],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        check(is_resource($process));
        fclose($pipes[0]);
        $children[] = [$process, $pipes];
    }
    $winners = 0;
    foreach ($children as [$process, $pipes]) {
        $result = json_decode(stream_get_contents($pipes[1]), true);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        check(proc_close($process) === 0 && $error === '');
        if ($result !== null) {
            check($result === $id);
            $winners++;
        }
    }
    check($winners === 1);
    echo "PASS SQLite leases/fencing, concurrent single claim, stale-owner rejection, retries, cleanup and encrypted shared mail\n";
} finally {
    unset($race, $db);
    unlink($path);
}
if (getenv('COREVIA_DB_TESTS') === '1') {
    foreach (\CoreviaTests\Services::drivers() as $driver) {
        $db = SqlConnection::connect(\CoreviaTests\Services::sql($driver));
        $prefix = 'cv_coord_' . bin2hex(random_bytes(4));
        try {
            contract($db, $prefix);
            echo "PASS $driver coordination contract\n";
        } finally {
            foreach (['', 'm'] as $suffix) {
                foreach (['jobs', 'leases', 'dedupe', 'mutex'] as $table) {
                    $db->execute(
                        'DROP TABLE IF EXISTS ' .
                            $db->quoteIdentifier($prefix . $suffix . '_' . $table)
                    );
                }
            }
        }
    }
}
