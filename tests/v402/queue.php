<?php

declare(strict_types=1);
namespace CoreviaV402Queue;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Core\{JobClaim, JobControl, JobWorker, ScopeManager};
use Corevia\Persistence\{SqlConnection, SqlCoordinator};
function check(bool $value): void
{
    if (!$value) {
        throw new \RuntimeException('Queue supervision acceptance failed.');
    }
}
if (!class_exists(\PDO::class) || !in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
    echo "SKIP queue supervision SQL fixtures: pdo_sqlite unavailable\n";
    exit(0);
}
$db = new SqlConnection(new \PDO('sqlite::memory:'));
$queue = new SqlCoordinator($db, 'v402_queue', 2);
$queue->migrate();
$now = $queue->clock();
$id = $queue->dispatch('pending', ['private_token' => 'never expose'], true, $now);
check($queue->cancel($id, $now)['status'] === 'cancelled');
check(
    !$queue->cancel($id, $now)['changed'] &&
        $queue->claim($now) === null &&
        !$queue->retryDead($id, $now)
);
check(!array_intersect(['input', 'result', 'owner', 'token'], array_keys($queue->describe($id))));
$id = $queue->dispatch('running', [], true, $now);
$claim = $queue->claim($now, 10);
check($claim->id === $id && $queue->renew($claim, $now, 10) && $queue->renew($claim, $now, 10));
check($queue->cancel($id, $now)['status'] === 'cancelling');
check(!$queue->complete($claim, [], $now) && !$queue->renew($claim, $now, 10));
$stale = new JobClaim($id, 'running', 1, [], 'wrong-owner-token');
check(!$queue->cancelClaim($stale, $now) && $queue->claimState($stale, $now) === 'lost');
check($queue->cancelClaim($claim, $now) && $queue->describe($id)['status'] === 'cancelled');
$id = $queue->dispatch('complete-first', [], true, $now);
$claim = $queue->claim($now, 10);
check($queue->complete($claim, [], $now));
check($queue->cancel($id, $now)['status'] === 'done' && !$queue->cancel($id, $now)['changed']);

$id = $queue->dispatch('retry', [], true, $now);
$one = $queue->claim($now, 10);
check($queue->fail($one, $now));
check($queue->claim($now + 4) === null);
$two = $queue->claim($now + 5, 10);
check(
    $two->attempt === 2 &&
        $one->idempotencyKey() === $two->idempotencyKey() &&
        !$queue->complete($one, [], $now + 5)
);
check($queue->fail($two, $now + 5) && $queue->describe($id)['status'] === 'dead');
check($queue->retryDead($id, $now + 6));
$three = $queue->claim($now + 6, 10);
check($three->idempotencyKey() === $one->idempotencyKey());
check($queue->complete($three, [], $now + 6));

// Cancellation inside a cooperative checkpoint unwinds and cleans the job scope.
$id = $queue->dispatch('cooperate', [], true, $queue->clock());
$cleaned = 0;
$effects = 0;
$worker = new JobWorker(
    $queue,
    new ScopeManager(),
    [
        'cooperate' => function (array $input, JobClaim $claim, $scope, JobControl $control) use (
            $queue,
            &$cleaned,
            &$effects
        ): array {
            $scope->onClose(static function () use (&$cleaned): void {
                $cleaned++;
            });
            $queue->cancel($claim->id, $queue->clock());
            $control->checkpoint();
            $effects++;
            return [];
        }
    ],
    10
);
$result = $worker->once();
check(
    $result['status'] === 'cancelled' &&
        $cleaned === 1 &&
        $effects === 0 &&
        $queue->describe($id)['status'] === 'cancelled'
);

// A noncooperative handler is not interrupted. Its late acknowledgment is still fenced.
$id = $queue->dispatch('native', [], true, $queue->clock());
$worker = new JobWorker(
    $queue,
    new ScopeManager(),
    [
        'native' => function (array $input, JobClaim $claim) use ($queue, &$effects): array {
            $queue->cancel($claim->id, $queue->clock());
            $effects++;
            return ['already_happened' => true];
        }
    ],
    10
);
check(
    $worker->once()['status'] === 'cancelled' &&
        $effects === 1 &&
        $queue->describe($id)['status'] === 'cancelled'
);

// A cancellation left by a crashed worker becomes terminal after the lease expires.
$now = $queue->clock();
$id = $queue->dispatch('crashed', [], true, $now);
$claim = $queue->claim($now, 10);
$queue->cancel($id, $now);
check($queue->claim($now + 11) === null && $queue->describe($id)['status'] === 'cancelled');
check(!$queue->complete($claim, [], $now + 11));
echo "PASS SQL cancellation/complete races, terminal states, stale fencing, safe metadata, renewals, backoff/retry effect keys and cooperative scope cleanup\n";
