<?php
declare(strict_types=1);
// One harness runs against either released or candidate autoloaders, in separate PHP processes.
require $argv[1];
use Corevia\Core\{Corevia, Logger};
use Corevia\Http\{Middleware, Request, Response, Router};
use Corevia\Persistence\{DataModel, SchemaDefinition, SqlConnection};
$quiet = new class implements Logger {
    public function log(string $level, string $message, array $context = []): void {}
};
function measure(callable $work): array
{
    $samples = [];
    for ($index = 0; $index < 220; $index++) {
        $start = hrtime(true);
        $work();
        if ($index >= 20) {
            $samples[] = (hrtime(true) - $start) / 1000000;
        }
    }
    sort($samples, SORT_NUMERIC);
    return [
        'samples' => count($samples),
        'p50_ms' => $samples[99],
        'p95_ms' => $samples[189],
        'p99_ms' => $samples[197]
    ];
}
$base = sys_get_temp_dir();
$bootstrap = measure(static function () use ($quiet, $base): void {
    $app = Corevia::create($base, logger: $quiet);
    $app->compose([]);
    $app->boot();
    $router = new Router($app);
    $router->get('/up', static fn(): array => ['ok' => true]);
    if ($router->dispatch(new Request('GET', '/up'))->status !== 200) {
        throw new RuntimeException('Bootstrap benchmark failed.');
    }
    $app->shutdown();
});
$app = Corevia::create($base, logger: $quiet);
$app->compose([]);
$app->boot();
$router = new Router($app);
$middleware = new class implements Middleware {
    public function process(Request $request, callable $next): Response
    {
        return $next($request->withAttribute('measured', true));
    }
};
for ($index = 0; $index < 50; $index++) {
    $router
        ->get(
            '/route/' . $index,
            static fn(Request $r): array => ['ok' => $r->attributes['measured']]
        )
        ->middleware($middleware);
}
$routing = measure(static function () use ($router): void {
    if ($router->dispatch(new Request('GET', '/route/49'))->body !== ['ok' => true]) {
        throw new RuntimeException('Routing benchmark failed.');
    }
});
$app->shutdown();
$db = new SqlConnection(new PDO('sqlite::memory:'));
$model = new class ($db) extends DataModel {
    public const TABLE = 'benchmark_records';
    public const FIELDS = [
        'name' => ['type' => 'string'],
        'amount' => ['type' => 'decimal(10,2)'],
        'active' => ['type' => 'boolean']
    ];
};
foreach (
    SchemaDefinition::migration('001_records', $model::TABLE, $model::FIELDS)['up']['sqlite']
    as $sql
) {
    $db->execute($sql);
}
$crud = measure(static function () use ($model): void {
    $row = $model->create(['name' => 'Fixture', 'amount' => '12.30', 'active' => true]);
    $model->update($row['id'], ['active' => false]);
    if (count($model->paginate()['data']) !== 1 || !$model->delete($row['id'])) {
        throw new RuntimeException('CRUD benchmark failed.');
    }
});
echo json_encode(
    [
        'php' => PHP_VERSION,
        'os' => PHP_OS_FAMILY,
        'bootstrap' => $bootstrap,
        'routing_50_routes_one_middleware' => $routing,
        'sqlite_create_update_paginate_delete' => $crud,
        'peak_memory_bytes' => memory_get_peak_usage(true),
        'limits' => [
            'In-process fixture timings; not network throughput, production load, provider latency or a comparison with other frameworks.'
        ]
    ],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
),
    PHP_EOL;
