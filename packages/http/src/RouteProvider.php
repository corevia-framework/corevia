<?php
declare(strict_types=1);
namespace Corevia\Http;
use Corevia\Core\Corevia;

/** Explicit application composition port; HTTP does not depend on higher adapters. */
interface RouteProvider
{
    public static function register(Corevia $app, Router $router): void;
}
