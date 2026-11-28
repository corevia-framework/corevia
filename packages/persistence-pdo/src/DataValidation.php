<?php

declare(strict_types=1);

namespace Corevia\Persistence;

final class DataValidation extends \InvalidArgumentException
{
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Check the declared resource fields.');
    }
}
