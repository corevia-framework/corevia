<?php
declare(strict_types=1);
namespace CoreviaV403Privacy;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Core\{Kernel, Logger, LocalEventBus, Corevia, Module, ModuleContext};
final class Capture implements Logger
{
    public array $entries = [];
    public function log(string $level, string $message, array $context = []): void
    {
        $this->entries[] = [$level, $message, $context];
    }
    public function safe(): bool
    {
        $wire = json_encode($this->entries);
        return !str_contains($wire, 'PRIVATE_FIXTURE') &&
            !str_contains($wire, __FILE__) &&
            !str_contains($wire, '\\u0000');
    }
}
$count = 0;
function check(bool $ok): void
{
    global $count;
    if (!$ok) {
        throw new \RuntimeException('Privacy regression failed; fixture details withheld.');
    }
    $count++;
}
$logger = new Capture();
$kernel = new Kernel($logger);
try {
    $kernel->boot(
        static fn() => throw new class ('PRIVATE_FIXTURE') extends \RuntimeException {},
        static fn() => null
    );
} catch (\Throwable) {
}
check($kernel->state()->value === 'failed');
check($logger->safe());
$logger = new Capture();
$kernel = new Kernel($logger);
$kernel->onShutdown(
    static fn() => throw new class ('PRIVATE_FIXTURE') extends \RuntimeException {}
);
$kernel->boot(static fn() => null, static fn() => null);
$errors = $kernel->shutdown(
    static fn() => throw new class ('PRIVATE_FIXTURE') extends \RuntimeException {}
);
check(count($errors) === 2 && $kernel->state()->value === 'shutdown');
check($logger->safe());
$logger = new Capture();
$bus = new LocalEventBus($logger);
$event = new class {};
$bus->on(
    $event::class,
    static fn() => throw new class ('PRIVATE_FIXTURE') extends \RuntimeException {}
);
check(count($bus->emit($event)) === 1);
check($logger->safe());
// Runtime-created anonymous events need no inspectable source to report a listener failure.
$logger = new Capture();
$bus = new LocalEventBus($logger);
$event = eval('return new class {};');
$bus->on($event::class, static fn() => throw new \RuntimeException('PRIVATE_FIXTURE'));
check(count($bus->emit($event)) === 1);
check($logger->safe());
$module = new class implements Module {
    public function name(): string
    {
        return 'failing';
    }
    public function dependencies(): array
    {
        return [];
    }
    public function register(ModuleContext $context): void
    {
        throw new \RuntimeException('PRIVATE_FIXTURE');
    }
};
$logger = new Capture();
$app = Corevia::create(__DIR__, logger: $logger);
$app->modules([$module]);
$app->boot();
check(str_contains(json_encode($app->registry->health()), 'PRIVATE_FIXTURE')); // Preserve trusted operator diagnostics.
$health = $app->registry->publicHealth();
check(
    $health['failing']['status'] === 'failed' &&
        $health['failing']['errors'] !== [] &&
        !str_contains(json_encode($health), 'PRIVATE_FIXTURE')
);
$app->shutdown();
echo json_encode([
    'passed' => true,
    'checks' => $count,
    'scope' => 'lifecycle/event logs and public module health'
]) . "\n";
