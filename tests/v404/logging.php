<?php

declare(strict_types=1);

namespace CoreviaV404Logging;

require dirname(__DIR__, 2) . '/autoload.php';

use Corevia\Core\{Corevia, JsonLogger, Logger, Kernel, LocalEventBus};
use Corevia\Core\{Module, ModuleLifecycle, ModuleContext};
use Corevia\Http\{ApiBoundary, Request, Router};

$checks = 0;
final class LifecycleProbe implements Module, ModuleLifecycle
{
    public bool $closed = false;
    public function __construct(private string $id, private string $failure = '') {}
    public function name(): string
    {
        return $this->id;
    }
    public function dependencies(): array
    {
        return [];
    }
    public function register(ModuleContext $context): void
    {
        if ($this->failure === 'register') {
            throw new \RuntimeException('synthetic-private-module');
        }
    }
    public function boot(ModuleContext $context): void
    {
        if ($this->failure === 'boot') {
            throw new \RuntimeException('synthetic-private-module');
        }
    }
    public function ready(ModuleContext $context): void {}
    public function shutdown(ModuleContext $context): void
    {
        $this->closed = true;
        if ($this->failure === 'shutdown') {
            throw new \RuntimeException('synthetic-private-module');
        }
    }
}
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new \RuntimeException($message);
    }
    $checks++;
}

$file = tempnam(sys_get_temp_dir(), 'corevia-v404-log-');
$fallback = tempnam(sys_get_temp_dir(), 'corevia-v404-fallback-');
$previous = ini_get('error_log');
ini_set('error_log', $fallback);
try {
    $logger = new JsonLogger($file);
    $private = [
        'password',
        'access_token',
        'client_secret',
        'Authorization',
        'Cookie',
        'set-cookie',
        'session_id',
        'sessionId',
        'session',
        'sid',
        'csrf',
        'recovery_codes',
        'recoveryCode',
        'code',
        'otp',
        'totp',
        'private_key',
        'signingKey',
        'credential',
        'request_body',
        'payload'
    ];
    $context = [
        'request_id' => 'public-reference',
        'error_code' => 'DATABASE_FAILED',
        'session_count' => 3,
        'nested' => []
    ];
    foreach ($private as $key) {
        $context['nested'][$key] = ['value' => 'synthetic-private-' . $key];
    }
    $logger->log('warning', 'Synthetic fixture', $context);
    $raw = file_get_contents($file);
    foreach ($private as $key) {
        check(
            !str_contains($raw, 'synthetic-private-' . $key),
            'Private log field escaped: ' . $key
        );
    }
    $record = json_decode(trim($raw), true, 64, JSON_THROW_ON_ERROR);
    check($record['context']['request_id'] === 'public-reference', 'Request correlation lost.');
    check($record['context']['error_code'] === 'DATABASE_FAILED', 'Safe error code lost.');
    check($record['context']['session_count'] === 3, 'Safe metric lost.');

    $object = new class implements \JsonSerializable {
        public function jsonSerialize(): mixed
        {
            throw new \RuntimeException('Untrusted serializer must not execute.');
        }
    };
    $recursive = [];
    $recursive['self'] = &$recursive;
    $closed = fopen('php://temp', 'r+');
    fclose($closed);
    $logger->log('info', "Invalid UTF-8: \xff", [
        'cycle' => $recursive,
        'object' => $object,
        'closed_resource' => $closed,
        'number' => INF,
        'many' => array_fill(0, 300, 'bounded')
    ]);
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $second = json_decode($lines[1], true, 64, JSON_THROW_ON_ERROR);
    check(count($lines) === 2, 'A diagnostic must produce one JSON line.');
    check($second['context']['object'] === '[object]', 'Object must be opaque.');
    check(
        $second['context']['closed_resource'] === '[resource]',
        'Closed resource must be opaque.'
    );
    check($second['context']['number'] === '[non-finite]', 'Non-finite number not bounded.');
    check(strlen($lines[1]) < 10000, 'Context recursion/width is unbounded.');
    $fanout = [];
    for ($index = 0; $index < 4; $index++) {
        $fanout['branch' . $index] = &$fanout;
    }
    $logger->log('info', str_repeat('x', 10000), [
        'graph' => $fanout,
        'text' => str_repeat('y', 10000)
    ]);
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    check(strlen($lines[2]) < 100000, 'Referenced context graph exceeded the total entry budget.');
    check(
        strlen(json_decode($lines[2], true, 64, JSON_THROW_ON_ERROR)['message']) < 8300,
        'Log message not bounded.'
    );

    $broken = new class implements Logger {
        public bool $broken = false;
        public function log(string $level, string $message, array $context = []): void
        {
            if ($this->broken) {
                throw new \RuntimeException('synthetic-private-sink-path');
            }
        }
    };
    $app = Corevia::create(__DIR__, logger: $broken);
    $router = new Router($app);
    $router->get('/failure', static function (): never {
        throw new \RuntimeException('synthetic-private-handler-message');
    });
    $app->boot();
    $broken->broken = true;
    $response = $router->dispatch(new Request('GET', '/failure'));
    check($response->status === 500, 'Logger failure replaced router error response.');
    check(
        !str_contains(json_encode($response->body), 'synthetic-private'),
        'Router exposed details.'
    );
    check(isset($response->headers['X-Request-Id']), 'Router correlation header lost.');
    $response = (new ApiBoundary(logger: $broken))->process(
        new Request('GET', '/failure'),
        static function (): never {
            throw new \RuntimeException('synthetic-private-api-message');
        }
    );
    check($response->status === 500, 'Logger failure replaced API error response.');
    check(!str_contains(json_encode($response->body), 'synthetic-private'), 'API exposed details.');
    check(
        !str_contains(file_get_contents($fallback), 'synthetic-private'),
        'Fallback leaked details.'
    );
    check(
        str_contains(file_get_contents($fallback), 'diagnostics unavailable'),
        'Missing safe fallback.'
    );
    $broken->broken = false;
    $app->shutdown();
    $broken->broken = true;
    $kernel = new Kernel($broken);
    $original = new \RuntimeException('synthetic-private-original-boot-failure');
    try {
        $kernel->boot(
            static function () use ($original): never {
                throw $original;
            },
            static function (): void {}
        );
        check(false, 'Boot failure was swallowed.');
    } catch (\Throwable $error) {
        check($error === $original, 'Logger replaced the original boot failure.');
    }
    $closed = [];
    $other = new Kernel($broken);
    $other->onShutdown(static function () use (&$closed): void {
        $closed[] = 'first';
    });
    $other->onShutdown(static function (): never {
        throw new \RuntimeException('synthetic-private-cleanup');
    });
    $other->boot(static function (): void {}, static function (): void {});
    $errors = $other->shutdown(static function () use (&$closed): array {
        $closed[] = 'application';
        return [];
    });
    check(count($errors) === 1, 'Shutdown failure was not retained.');
    check($closed === ['first', 'application'], 'Failed diagnostics skipped cleanup.');
    check($other->shutdown(static fn(): array => []) === [], 'Repeated shutdown reran cleanup.');
    $bus = new LocalEventBus($broken);
    $event = new \stdClass();
    $delivered = false;
    $bus->on(\stdClass::class, static function (): never {
        throw new \RuntimeException('synthetic-private-event');
    });
    $bus->on(\stdClass::class, static function () use (&$delivered): void {
        $delivered = true;
    });
    $errors = $bus->emit($event);
    check(
        $delivered && count($errors) === 1,
        'Failed diagnostics skipped remaining event handlers.'
    );
    foreach (['register', 'boot', 'shutdown'] as $failure) {
        $healthy = new LifecycleProbe('a-healthy');
        $failed = new LifecycleProbe('z-failed', $failure);
        $modules = Corevia::create(__DIR__, logger: $broken);
        $modules->compose([$healthy, $failed]);
        $modules->boot();
        check(
            $modules->registry->health()['a-healthy']['status'] === 'healthy',
            'Logger skipped independent module activation.'
        );
        if ($failure !== 'shutdown') {
            check(
                $modules->registry->health()['z-failed']['status'] === 'failed',
                'Module failure was swallowed.'
            );
        }
        $errors = $modules->shutdown();
        check($healthy->closed, 'Logger skipped remaining module cleanup.');
        check(
            $failure === 'register' || $failed->closed,
            'Partially started module was not cleaned.'
        );
        check(
            count($errors) === ($failure === 'shutdown' ? 1 : 0),
            'Module failure collection changed.'
        );
    }
    echo json_encode(
    [
        'passed' => true,
        'checks' => $checks,
        'scope' => 'credential redaction, bounded contexts, invalid encoding and failed log sinks'
    ],
    JSON_THROW_ON_ERROR
),
        PHP_EOL;
} finally {
    ini_set('error_log', $previous);
    unlink($file);
    unlink($fallback);
}
