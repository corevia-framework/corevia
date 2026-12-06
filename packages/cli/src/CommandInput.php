<?php

declare(strict_types=1);

namespace Corevia\Cli;

final readonly class CommandInput
{
    public function __construct(public array $arguments, public array $options) {}
    public function argument(int $index, string $default = ''): string
    {
        return $this->arguments[$index] ?? $default;
    }
    public function option(string $name, mixed $default = null): mixed
    {
        return $this->options[$name] ?? $default;
    }
    public function integer(string $name, int $default, int $minimum, int $maximum): int
    {
        $value = filter_var($this->option($name, $default), FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || $value > $maximum) {
            throw new \InvalidArgumentException(
                'Option --' . $name . ' is outside its allowed range.'
            );
        }
        return $value;
    }
}
