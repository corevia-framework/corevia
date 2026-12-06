<?php
declare(strict_types=1);
namespace Corevia\Http;

/** Canonical configured origins. Request Host/forwarded-host never select application authority. */
final class WebOrigin
{
    public static function parse(string $url, bool $allowPath = false): ?string
    {
        if (
            $url === '' ||
            strlen($url) > 2048 ||
            str_contains($url, '\\') ||
            preg_match('/[\x00-\x20\x7f]/', $url)
        ) {
            return null;
        }
        try {
            $parts = parse_url($url);
        } catch (\ValueError) {
            return null;
        }
        if (
            !is_array($parts) ||
            !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) ||
            !is_string($parts['host'] ?? null) ||
            $parts['host'] === '' ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['fragment']) ||
            (!$allowPath &&
                (isset($parts['query']) || !in_array($parts['path'] ?? '', ['', '/'], true)))
        ) {
            return null;
        }
        $host = strtolower($parts['host']);
        if (str_starts_with($host, '[')) {
            $ip = substr($host, 1, -1);
            if (
                !str_ends_with($host, ']') ||
                !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
            ) {
                return null;
            }
            $host = '[' . inet_ntop(inet_pton($ip)) . ']';
        } elseif (
            !filter_var($host, FILTER_VALIDATE_IP) &&
            !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        ) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            return null;
        }
        return $scheme .
            '://' .
            $host .
            (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)
                ? ''
                : ':' . $port);
    }

    public static function canonical(string $url): string
    {
        return self::parse($url) ??
            throw new \InvalidArgumentException(
                'APP_URL must be a valid http(s) origin with a host and port 1..65535, without credentials, path, query or fragment. Set the public browser address, for example http://127.0.0.1:8081, and run php corevia doctor.'
            );
    }

    /** Bind arguments are operator input, not request headers. Wildcard listeners advertise loopback. */
    public static function forServe(string $host, int $port, ?string $configured = null): string
    {
        if ($configured !== null && $configured !== '') {
            return self::canonical($configured);
        }
        $host = match ($host) {
            '0.0.0.0' => '127.0.0.1',
            '::' => '::1',
            default => $host
        };
        if (!filter_var($host, FILTER_VALIDATE_IP) && $host !== 'localhost') {
            throw new \InvalidArgumentException('Serve host must be an IP address or localhost.');
        }
        return self::canonical(
            'http://' . (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port
        );
    }
}
