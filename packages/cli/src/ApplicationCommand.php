<?php

declare(strict_types=1);

namespace Corevia\Cli;

interface ApplicationCommand
{
    public function run(CommandInput $input): array|int;
}
