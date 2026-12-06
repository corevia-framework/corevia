<?php
declare(strict_types=1);
namespace Corevia\Core;
final class JobCancelled extends \RuntimeException
{
    private bool $acknowledged = false;
    public static function afterAcknowledgement(): self
    {
        $error = new self('Job cancellation acknowledged.');
        $error->acknowledged = true;
        return $error;
    }
    public function wasAcknowledged(): bool
    {
        return $this->acknowledged;
    }
}
