<?php
declare(strict_types=1);
namespace Corevia\Core;

/** Cooperative checkpoint. It cannot interrupt an in-flight native call or reverse effects. */
final readonly class JobControl
{
    public function __construct(
        private WorkQueue $queue,
        private JobClaim $claim,
        private int $seconds
    ) {}

    public function checkpoint(): void
    {
        $now = $this->queue->clock();
        $this->assertCurrent($now);
        if (!$this->queue->renew($this->claim, $now, $this->seconds)) {
            // Cancellation may have won between the first check and renewal.
            $this->assertCurrent($this->queue->clock());
            throw new JobLeaseLost('Job lease is no longer current.');
        }
        WorkContext::current()?->check();
    }

    private function assertCurrent(int $now): void
    {
        if (!($this->queue instanceof SupervisedQueue)) {
            return;
        }
        $status = $this->queue->claimState($this->claim, $now);
        if ($status === 'cancelling' && $this->queue->cancelClaim($this->claim, $now)) {
            throw JobCancelled::afterAcknowledgement();
        }
        if ($status !== 'running') {
            throw new JobLeaseLost('Job lease is no longer current.');
        }
    }

    public function acknowledgeCancellation(): bool
    {
        if (!($this->queue instanceof SupervisedQueue)) {
            return false;
        }
        return $this->queue->cancelClaim($this->claim, $this->queue->clock());
    }
}
