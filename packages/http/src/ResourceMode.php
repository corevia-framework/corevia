<?php

declare(strict_types=1);

namespace Corevia\Http;

final readonly class ResourceMode implements Middleware
{
    public function __construct(private bool $api, private string $base) {}
    public function process(Request $request, callable $next): Response
    {
        return $next(
            $request
                ->withAttribute('resource_api', $this->api)
                ->withAttribute('resource_base', $this->base)
        );
    }
}
