<?php

declare(strict_types=1);

namespace Corevia\Http;

/** Only wrap output from a trusted template, never request input. */
final readonly class TrustedHtml implements \Stringable
{
    public function __construct(private string $html) {}
    public function __toString(): string
    {
        return $this->html;
    }
}
