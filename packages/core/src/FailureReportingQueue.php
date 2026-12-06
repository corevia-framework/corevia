<?php
declare(strict_types=1);
namespace Corevia\Core;
/** Optional safe failure metadata; existing WorkQueue implementations remain valid. */
interface FailureReportingQueue extends WorkQueue
{
    public function failWithDiagnostic(
        JobClaim $claim,
        int $now,
        ?\Throwable $error,
        bool $permanent = false
    ): bool;
}
