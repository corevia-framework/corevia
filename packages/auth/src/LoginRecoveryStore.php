<?php
declare(strict_types=1);
namespace Corevia\Auth;
/** Optional operator recovery capability. Never clears shared IP throttles. */
interface LoginRecoveryStore
{
    public function resetLoginAttempts(string $email): void;
}
