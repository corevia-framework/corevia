<?php
declare(strict_types=1);
namespace Corevia\Core;

/** Optional extension; existing WorkQueue adapters retain their original contract. */
interface SupervisedQueue extends WorkQueue
{
    public function claimState(JobClaim $claim, int $now): string;
    public function cancelClaim(JobClaim $claim, int $now): bool;
}
