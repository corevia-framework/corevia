<?php

declare(strict_types=1);

namespace Corevia\Core;

final class LocalEventBus implements EventBus
{
    private array $handlers = [];

    public function __construct(private readonly Logger $logger) {}

    public function on(string $event, callable $handler): void
    {
        $this->handlers[$event][] = $handler;
    }

    public function emit(object $event): array
    {
        $errors = [];
        foreach ($this->handlers[$event::class] ?? [] as $handler) {
            try {
                $handler($event);
            } catch (\Throwable $exception) {
                $errors[] = new Error('EVENT_HANDLER_FAILED', 'Event listener failed.');
                try {
                    $this->logger->log('error', 'Event handler failed', [
                        'event' => str_contains($event::class, "\0")
                            ? 'AnonymousEvent'
                            : $event::class,
                        'exception' => ExceptionIdentity::name($exception)
                    ]);
                } catch (\Throwable) {
                    // The collected listener error remains visible and remaining listeners still run.
                }
            }
        }
        return $errors;
    }
}
