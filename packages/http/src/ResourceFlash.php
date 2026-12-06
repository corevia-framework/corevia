<?php

declare(strict_types=1);

namespace Corevia\Http;

/** Signed, short-lived, fixed-message PRG notices; no request data or account tokens. */
final readonly class ResourceFlash implements Middleware
{
    private const MESSAGES = [
        'created' => 'Record created.',
        'updated' => 'Record updated.',
        'deleted' => 'Record deleted.'
    ];
    public function __construct(private string $key, private bool $secure = false)
    {
        if (strlen($key) < 32) {
            throw new \InvalidArgumentException('Flash signing key must be private.');
        }
    }

    public function process(Request $request, callable $next): Response
    {
        $cookie = $request->cookie('corevia_resource_flash');
        $code = null;
        if (
            is_string($cookie) &&
            preg_match(
                '/^(created|updated|deleted)\.([0-9]{10})\.([a-f0-9]{16})\.([a-f0-9]{64})$/D',
                $cookie,
                $parts
            )
        ) {
            $signed = $parts[1] . '.' . $parts[2] . '.' . $parts[3];
            $expiry = (int) $parts[2];
            if (
                $expiry >= time() &&
                $expiry <= time() + 120 &&
                hash_equals(hash_hmac('sha256', $signed, $this->key), $parts[4])
            ) {
                $code = $parts[1];
            }
        }
        $response = $next(
            $request
                ->withAttribute('resource_notice', $code === null ? null : self::MESSAGES[$code])
                ->withAttribute('resource_flash', $this)
        );
        if ($cookie !== null && in_array($request->method, ['GET', 'HEAD'], true)) {
            $response = $response->withCookie($this->cookie('', 0));
        }
        return $response;
    }

    public function set(Response $response, string $code): Response
    {
        if (!isset(self::MESSAGES[$code])) {
            throw new \InvalidArgumentException('Unknown resource notice.');
        }
        $signed = $code . '.' . (time() + 60) . '.' . bin2hex(random_bytes(8));
        return $response->withCookie(
            $this->cookie($signed . '.' . hash_hmac('sha256', $signed, $this->key), 60)
        );
    }

    private function cookie(string $value, int $age): string
    {
        return 'corevia_resource_flash=' .
            $value .
            '; Path=/; Max-Age=' .
            $age .
            '; HttpOnly; SameSite=Lax' .
            ($this->secure ? '; Secure' : '');
    }
}
