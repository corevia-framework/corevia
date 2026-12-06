<?php

declare(strict_types=1);
namespace CoreviaV402Branching;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Core\{
    Action,
    ActionResult,
    Corevia,
    ExecutionContext,
    Flow,
    FlowGraph,
    JsonRunStore,
    Logger,
    Module,
    ModuleContext,
    State
};

final class Quiet implements Logger
{
    public function log(string $level, string $message, array $context = []): void {}
}
abstract class Recorded implements Action
{
    public function handle(State $state, ExecutionContext $context): State
    {
        $state->data['calls'][] = static::class;
        return $state;
    }
}
final class Yes extends Recorded {}
final class No extends Recorded {}
final class Join extends Recorded {}
final class Flaky implements Action
{
    public static bool $ready = false;
    public function handle(State $state, ExecutionContext $context): State|ActionResult
    {
        if (!self::$ready) {
            return ActionResult::failure('EXPECTED', 'Expected retry.');
        }
        $state->data['calls'][] = self::class;
        return $state;
    }
}
final class Fixture implements Module
{
    public function __construct(private Flow $flow) {}
    public function name(): string
    {
        return 'branching';
    }
    public function dependencies(): array
    {
        return [];
    }
    public function register(ModuleContext $context): void
    {
        $context->actions([
            'yes' => Yes::class,
            'no' => No::class,
            'join' => Join::class,
            'flaky' => Flaky::class
        ]);
        $context->flows([$this->flow]);
    }
}
function check(bool $value): void
{
    if (!$value) {
        throw new \RuntimeException('Branch acceptance failed.');
    }
}
function app(Flow $flow, ?JsonRunStore $store = null): Corevia
{
    $app = Corevia::create(__DIR__, store: $store, logger: new Quiet());
    $app->modules([new Fixture($flow)]);
    $app->boot();
    return $app;
}
function simple(bool $choice): Flow
{
    return Flow::define('simple')
        ->branch('choice', static fn(State $s): bool => $choice, 'yes', 'no', 'join')
        ->label('yes')
        ->step('yes')
        ->label('no')
        ->step('no')
        ->label('join')
        ->step('join')
        ->end();
}

foreach ([true, false] as $choice) {
    $app = app(simple($choice));
    $result = $app->run('simple', [], 'same');
    check(
        $result->status() === 'completed' &&
            $result->run['state']['calls'] === [$choice ? Yes::class : No::class, Join::class]
    );
    check($result->run['decisions'][0]['value'] === $choice);
    check($app->run('simple', [], 'same')->run['run_id'] === $result->run['run_id']);
    $app->shutdown();
}
$nested = Flow::define('nested')
    ->branch('outer', static fn(State $s): bool => true, 'outerYes', 'outerNo', 'done')
    ->label('outerYes')
    ->branch('inner', static fn(State $s): bool => false, 'innerYes', 'innerNo', 'afterInner')
    ->label('innerYes')
    ->step('yes')
    ->label('innerNo')
    ->step('no')
    ->label('afterInner')
    ->step('join')
    ->label('outerNo')
    ->step('yes')
    ->label('done')
    ->step('join')
    ->end();
$app = app($nested);
$result = $app->run('nested', []);
check(
    $result->status() === 'completed' &&
        $result->run['state']['calls'] === [No::class, Join::class, Join::class]
);
$app->shutdown();

$dir = dirname(__DIR__, 2) . '/storage/branching-' . bin2hex(random_bytes(8));
mkdir($dir, 0700, true);
try {
    $switch = true;
    $evaluations = 0;
    $predicate = static function (State $state) use (&$switch, &$evaluations): bool {
        $evaluations++;
        $state->data['must_not_leak'] = true;
        return $switch;
    };
    $flow = Flow::define('durable')
        ->branch('choice', $predicate, 'yes', 'no', 'join')
        ->label('yes')
        ->step('yes')
        ->pause('review')
        ->step('flaky')
        ->nonCritical()
        ->label('no')
        ->step('no')
        ->label('join')
        ->step('join');
    $app = app($flow, new JsonRunStore($dir . '/runs.json'));
    $first = $app->run('durable', [], 'durable');
    check(
        $first->status() === 'paused' &&
            $evaluations === 1 &&
            !isset($first->run['state']['must_not_leak'])
    );
    $app->shutdown();
    $switch = false;
    $app = app($flow, new JsonRunStore($dir . '/runs.json'));
    $resumed = $app->resume($first->run['run_id']);
    check($resumed->status() === 'completed_with_warnings' && $evaluations === 1);
    check($resumed->run['state']['calls'] === [Yes::class, Join::class]);
    Flaky::$ready = true;
    $retry = $app->retry($first->run['run_id'], 3);
    check($retry->status() === 'completed' && $evaluations === 1);
    check($retry->run['decisions'] === $first->run['decisions']);
    $app->shutdown();
} finally {
    foreach (glob($dir . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($dir);
}

// Native old flows retain the byte-for-byte definition hash algorithm.
$legacy = Flow::define('legacy')
    ->step('yes')
    ->when(static fn(State $s): bool => false)
    ->step('join');
$steps = [];
foreach ($legacy->steps as $step) {
    $values = get_object_vars($step);
    $values['condition'] = $step->condition !== null;
    $steps[] = $values;
}
$expected = hash(
    'sha256',
    json_encode([$legacy->name, $legacy->stateClass, $steps], JSON_THROW_ON_ERROR)
);
$app = app($legacy);
$result = $app->run('legacy', []);
check(
    $result->run['definition_hash'] === $expected &&
        $result->run['state']['calls'] === [Join::class]
);
$app->shutdown();

foreach (
    [
        Flow::define('missing')
            ->branch('bad', static fn(State $s): bool => true, 'absent', 'no')
            ->label('no')
            ->step('no'),
        Flow::define('cycle')->label('before')->step('yes')->jump('before'),
        Flow::define('unreachable')->end()->step('yes'),
        Flow::define('overlap')
            ->branch('outer', static fn(State $s): bool => true, 'a', 'b', 'merge')
            ->label('a')
            ->branch('inner', static fn(State $s): bool => true, 'c', 'b', '@end')
            ->label('c')
            ->step('yes')
            ->label('b')
            ->step('no')
            ->label('merge')
            ->step('join')
    ]
    as $invalid
) {
    check(FlowGraph::errors($invalid) !== []);
    $app = app($invalid);
    check($app->registry->health()['branching']['status'] === 'failed');
    $app->shutdown();
}
$end = Flow::define('end')
    ->branch('end-choice', static fn(State $s): bool => false, 'yes', '@end')
    ->label('yes')
    ->step('yes');
$app = app($end);
$result = $app->run('end', []);
check($result->status() === 'completed' && !isset($result->run['state']['calls']));
$app->shutdown();
echo "PASS durable true/false/nested branch selection, persisted resume and retry, predicate-state isolation, explicit end, graph rejection and unchanged legacy hashes\n";
