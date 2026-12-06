<?php

declare(strict_types=1);

namespace Corevia\Auth;

/** Optional operator directory; never returns credentials, sessions or security state. */
interface IdentityDirectory
{
    public function directory(int $page = 1, int $perPage = 20, string $search = ''): array;
    public function directorySummary(): array;
}
