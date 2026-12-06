<?php
declare(strict_types=1);
namespace CoreviaV403Reliability;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Core\{
    Action,
    ActionResult,
    Corevia,
    ExecutionContext,
    Flow,
    JobWorker,
    JobCancelled,
    MemoryRunStore,
    Module,
    ModuleContext,
    Logger,
    ScopeManager,
    State
};
use Corevia\Http\{Router, Request, Response, RouteProvider, View};
use Corevia\Cli\ScaffoldPlan;
use Corevia\Persistence\{MigrationRunner, SqlConnection, SqlCoordinator};
$checks = 0;
function check(bool $ok): void
{
    global $checks;
    if (!$ok) {
        throw new \RuntimeException('V403 reliability regression failed.');
    }
    $checks++;
}
function rejects(callable $fn): void
{
    try {
        $fn();
    } catch (\Throwable) {
        check(true);
        return;
    }
    throw new \RuntimeException('Expected rejection.');
}
$base = dirname(__DIR__, 2) . '/storage/v403-reliability-' . bin2hex(random_bytes(6));
mkdir($base, 0700, true);
mkdir($base . '/config');
mkdir($base . '/storage');
$memory = new MemoryRunStore();
$memory->begin(['run_id' => 'one', 'flow_name' => 'a:b'], 'c');
check($memory->begin(['run_id' => 'two', 'flow_name' => 'a'], 'b:c')['run_id'] === 'two');
check($memory->begin(['run_id' => 'three', 'flow_name' => 'a:b'], 'c')['run_id'] === 'one');
foreach (['A', 'a', ' a', 'a ', "a\0b"] as $index => $key) {
    check(
        $memory->begin(['run_id' => 'opaque' . $index, 'flow_name' => 'keys'], $key)['run_id'] ===
            'opaque' . $index
    );
}
$plan = new ScaffoldPlan($base);
$plan->json('config/manifest.json', ['v' => 1]);
file_put_contents($base . '/config/manifest.json', '{"owner":"user"}');
$plan->json('config/manifest.json', ['v' => 2]);
rejects(fn() => $plan->apply());
check(file_get_contents($base . '/config/manifest.json') === '{"owner":"user"}');
$rollback = new ScaffoldPlan($base);
$rollback->create('app/owned.php', 'owned');
$rollback->json('config/existing.json', ['new' => true]);
rejects(
    fn() => $rollback->apply(
        false,
        static fn() => throw new \RuntimeException('fixture verification')
    )
);
check(!file_exists($base . '/app/owned.php') && !file_exists($base . '/config/existing.json'));
final class Controller
{
    public static int $created = 0;
    public function __construct()
    {
        self::$created++;
    }
    public function show(Request $request, string $name = 'Ada'): Response
    {
        return Response::html($name);
    }
}
$provider = $base . '/app/V403LazyRoutes.php';
file_put_contents(
    $provider,
    '<?php namespace App; final class V403LazyRoutes implements \\Corevia\\Http\\RouteProvider {public static function register(\\Corevia\\Core\\Corevia $app,\\Corevia\\Http\\Router $router):void{$router->get("/generated",static fn()=>\\Corevia\\Http\\Response::html("generated"))->name("generated.index");}}'
);
require $provider;
file_put_contents(
    $base . '/config/scaffolds.json',
    json_encode(['format' => 1, 'route_provider' => 'App\\V403LazyRoutes'])
);
$app = Corevia::create($base);
$app->boot();
$router = new Router($app);
$router->get('/manual', [Controller::class, 'show'])->name('manual');
check($router->url('manual') === '/manual' && Controller::$created === 0);
$router->group(
    '/scope',
    function (Router $routes): void {
        check($routes->url('generated.index') === '/generated');
    },
    namePrefix: 'scope.'
);
$routes = $router->routes(true);
$manual = array_values(array_filter($routes, static fn($r) => $r['path'] === '/manual'))[0];
check($manual['handler'] === Controller::class . '::show' && Controller::$created === 0);
$router->get('/closure', static fn() => Response::html('ok'));
check($router->routes(true)[2]['handler'] !== '');
rejects(fn() => $router->get('/manual', static fn() => Response::html('duplicate')));
rejects(fn() => $router->get('/other', static fn() => Response::html('duplicate'))->name('manual'));
check(
    $router->dispatch(new Request('GET', '/manual'))->body === 'Ada' && Controller::$created === 1
);
$app->shutdown();
final class QuietLogger implements Logger
{
    public array $entries = [];
    public function log(string $level, string $message, array $context = []): void
    {
        $this->entries[] = $context;
    }
}
final class Noop implements Action
{
    public function handle(State $s, ExecutionContext $c): State|ActionResult
    {
        return $s;
    }
}
final class FixtureModule implements Module
{
    public function __construct(private Flow $flow) {}
    public function name(): string
    {
        return 'privacy';
    }
    public function dependencies(): array
    {
        return [];
    }
    public function register(ModuleContext $context): void
    {
        $context->actions(['noop' => Noop::class]);
        $context->flows([$this->flow]);
    }
}
$logger = new QuietLogger();
$flow = Flow::define('condition')
    ->branch(
        'decision',
        static fn() => throw new class ('PRIVATE_EXCEPTION') extends \RuntimeException {},
        'yes',
        'no',
        'done'
    )
    ->label('yes')
    ->step('noop')
    ->label('no')
    ->step('noop')
    ->label('done')
    ->end();
$app = Corevia::create($base . '/memory', logger: $logger);
$app->modules([new FixtureModule($flow)]);
$app->boot();
$result = $app->run('condition', []);
check($result->status() === 'failed');
$logs = json_encode($logger->entries);
check(
    !str_contains($logs, __FILE__) &&
        !str_contains($logs, 'PRIVATE_EXCEPTION') &&
        str_contains($logs, 'Throwable')
);
$app->shutdown();
$database = class_exists(\PDO::class) && in_array('sqlite', \PDO::getAvailableDrivers(), true);
if ($database) {
    $db = new SqlConnection(new \PDO('sqlite::memory:'));
    $queue = new SqlCoordinator($db, attempts: 1);
    $queue->migrate();
    $id = $queue->dispatch('unregistered', [], true, $queue->clock());
    $worker = new JobWorker($queue, new ScopeManager(), []);
    check($worker->once()['status'] === 'unknown_task');
    check(
        $queue->describe($id)['status'] === 'dead' &&
            $queue->describe($id)['failure']['code'] === 'UNKNOWN_TASK'
    );
    $id = $queue->dispatch('secret', [], true, $queue->clock());
    $worker = new JobWorker($queue, new ScopeManager(), [
        'secret' => static fn() => throw new class ('PRIVATE_PASSWORD') extends \RuntimeException {}
    ]);
    check($worker->once()['status'] === 'failed');
    $record = $queue->describe($id);
    check($record['failure']['type'] === 'Throwable' && $record['failure']['attempt'] === 1);
    $wire = json_encode($queue->inspect());
    check(
        !str_contains($wire, 'PRIVATE_PASSWORD') &&
            !str_contains($wire, __FILE__) &&
            !str_contains($wire, '"result"') &&
            !str_contains($wire, '"owner"')
    );
    check($queue->retryDead($id, $queue->clock()) && !isset($queue->describe($id)['failure']));
    $id = $queue->dispatch('direct.cancel', [], true, $queue->clock());
    $worker = new JobWorker($queue, new ScopeManager(), [
        'direct.cancel' => static fn() => throw new JobCancelled('unacknowledged')
    ]);
    // Drain the retried secret job first if it is ahead of the cancellation fixture.
    $out = $worker->once();
    if ($out['id'] !== $id) {
        $out = $worker->once();
    }
    check($out['status'] === 'failed' && $queue->describe($id)['status'] === 'dead');
    $id = $queue->dispatch('stale', [], true, $queue->clock());
    $now = $queue->clock();
    $claim = $queue->claim($now, 10);
    check(!$queue->failWithDiagnostic($claim, $now + 10, new \RuntimeException('PRIVATE_STALE')));
    $dir = $base . '/migrations';
    mkdir($dir);
    file_put_contents(
        $dir . '/001_broken.json',
        json_encode([
            'id' => '001_broken',
            'up' => ['sqlite' => ['CREATE TABLE rollback_probe (id INTEGER)', 'INVALID SQL']],
            'down' => ['sqlite' => ['DROP TABLE rollback_probe']]
        ])
    );
    $runner = new MigrationRunner($db);
    rejects(fn() => $runner->up($dir));
    check(
        $db->select(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='rollback_probe'"
        ) === []
    );
    check($runner->status($dir)['applied'] === []);
    file_put_contents(
        $dir . '/001_broken.json',
        json_encode([
            'id' => '001_broken',
            'up' => ['sqlite' => ['CREATE TABLE rollback_probe (id INTEGER)']],
            'down' => ['sqlite' => ['DROP TABLE rollback_probe']]
        ])
    );
    check($runner->up($dir)['executed'] === ['001_broken'] && $runner->up($dir)['executed'] === []);
    check($runner->down($dir)['executed'] === ['001_broken']);
}
$views = $base . '/views';
mkdir($views);
file_put_contents(
    $views . '/root.php',
    '<title><?= $__layout->yield("title") ?></title><main><?= $__layout->yield("content") ?></main>'
);
file_put_contents(
    $views . '/middle.php',
    '<?php $__layout->extend("root"); ?><section><?= $__layout->yield("content") ?></section>'
);
file_put_contents(
    $views . '/child.php',
    '<?php $__layout->extend("middle"); $__layout->section("title",$title); ?><h1><?= $e($title) ?></h1>'
);
$html = (new View($views))->render('child', ['title' => '<unsafe>']);
check(
    str_contains($html, '<section><h1>&lt;unsafe&gt;</h1></section>') &&
        !str_contains($html, '<unsafe>')
);
echo json_encode([
    'passed' => true,
    'checks' => $checks,
    'sqlite' => $database ? 'passed' : 'unavailable',
    'scope' =>
        'routing, snapshots, keys, privacy, diagnostics, cancellation, migration failures and nested views'
]) . "\n";
