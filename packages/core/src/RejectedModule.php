<?php

declare(strict_types=1);

namespace Corevia\Core;

/** Records a failed explicit declaration while preserving independent modules. */
final readonly class RejectedModule implements Module
{
    public function __construct(private string $id, private string $reason) {}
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
        throw new \LogicException($this->reason);
    }
}
