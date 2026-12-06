<?php

declare(strict_types=1);
namespace CoreviaV402FlowValidation;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Core\{
    Action,
    ActionResult,
    Corevia,
    ExecutionContext,
    Flow,
    Logger,
    Module,
    ModuleContext,
    State
};

final class Quiet implements Logger
{
    public function log(string $level, string $message, array $context = []): void {}
}
final class Work implements Action
{
    public static int $calls = 0;
    public function handle(State $state, ExecutionContext $context): State
    {
        self::$calls++;
        return $state;
    }
}
final class Fail implements Action
{
    public function handle(State $state, ExecutionContext $context): ActionResult
    {
        return ActionResult::failure('EXPECTED', 'Expected failure.');
    }
}
final class Fixture implements Module
{
    public function __construct(private Flow $flow) {}
    public function name(): string
    {
        return 'fixture';
    }
    public function dependencies(): array
    {
        return [];
    }
    public function register(ModuleContext $context): void
    {
        $context->actions(['work' => Work::class, 'fail' => Fail::class]);
        $context->flows([$this->flow]);
    }
}
function check(bool $condition): void
{
    if (!$condition) {
        throw new \RuntimeException('Flow validation acceptance failed.');
    }
}
function app(Flow $flow): Corevia
{
    $app = Corevia::create(__DIR__, logger: new Quiet());
    $app->modules([new Fixture($flow)]);
    $app->boot();
    return $app;
}

$flow = Flow::define('valid')->step('work');
$app = app($flow);
check($app->flowDiagnostics()['valid']);
$flow->step('missing');
check(!$app->flowDiagnostics()['valid']);
$result = $app->run('valid', []);
check(
    $result->status() === 'failed' &&
        $result->run['error']['code'] === 'ACTION_NOT_FOUND' &&
        Work::$calls === 0
);
$app->shutdown();

$flow = Flow::define('bad-policy')->step('work');
$app = app($flow);
$flow->steps[0]->retries = 101;
$result = $app->run('bad-policy', []);
check($result->run['error']['code'] === 'INVALID_POLICY' && Work::$calls === 0);
$app->shutdown();

$flow = Flow::define('retry-version')->step('fail')->nonCritical();
$app = app($flow);
$run = $app->run('retry-version', []);
$flow->step('work');
try {
    $app->retry($run->run['run_id'], 0);
    throw new \RuntimeException('Changed definition was retried.');
} catch (\DomainException $error) {
    check($error->getMessage() === 'FLOW_DEFINITION_CHANGED');
}
check(Work::$calls === 0);
$app->shutdown();

final class PeerAction implements Action
{
    public static int $calls = 0;
    public function handle(State $state, ExecutionContext $context): State
    {
        self::$calls++;
        return $state;
    }
}
final class Peer implements Module
{
    public function name(): string
    {
        return 'peer';
    }
    public function dependencies(): array
    {
        return [];
    }
    public function register(ModuleContext $context): void
    {
        $context->actions(['peer.work' => PeerAction::class]);
    }
}
$flow = Flow::define('owner')->step('work');
$app = Corevia::create(__DIR__, logger: new Quiet());
$app->modules([new Fixture($flow), new Peer()]);
$app->boot();
$flow->step('peer.work');
$result = $app->run('owner', []);
check($result->status() === 'failed' && PeerAction::$calls === 0 && Work::$calls === 0);
check(!$app->flowDiagnostics('owner')['valid']);
$app->shutdown();
echo "PASS declaration diagnostics reject unresolved actions and illegal policies before effects, and fence changed retry definitions\n";
