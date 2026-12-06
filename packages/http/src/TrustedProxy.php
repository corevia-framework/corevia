<?php
declare(strict_types=1);
namespace Corevia\Http;

/** Opt-in X-Forwarded context. The immediate socket peer must match an explicit IP/CIDR. */
final class TrustedProxy
{
    public static function configured(?string $value = null): array
    {
        $value ??= getenv('COREVIA_TRUSTED_PROXIES') ?: '';
        if (strlen($value) > 4096) {
            throw new \InvalidArgumentException('COREVIA_TRUSTED_PROXIES exceeds its limit.');
        }
        if ($value === '') {
            return [];
        }
        $list = array_map('trim', explode(',', $value));
        if (count($list) > 32) {
            throw new \InvalidArgumentException('Configure at most 32 trusted proxy IPs/CIDRs.');
        }
        foreach ($list as $network) {
            self::network($network);
        }
        return array_values(array_unique($list));
    }

    private static function network(string $network): array
    {
        $parts = explode('/', $network);
        if (count($parts) > 2 || !filter_var($parts[0], FILTER_VALIDATE_IP)) {
            throw new \InvalidArgumentException(
                'COREVIA_TRUSTED_PROXIES requires explicit proxy IPs or CIDRs; hostnames and wildcard trust are not allowed.'
            );
        }
        $bytes = inet_pton($parts[0]);
        $maximum = strlen($bytes) * 8;
        $prefix = isset($parts[1])
            ? (preg_match('/^[0-9]{1,3}$/D', $parts[1])
                ? (int) $parts[1]
                : -1)
            : $maximum;
        if ($prefix < 1 || $prefix > $maximum) {
            throw new \InvalidArgumentException(
                'Trusted proxy CIDR prefix must be 1..' .
                    $maximum .
                    '; trusting every address is not allowed.'
            );
        }
        return [$bytes, $prefix];
    }

    public static function contains(string $address, array $networks): bool
    {
        if (!filter_var($address, FILTER_VALIDATE_IP)) {
            return false;
        }
        $address = inet_pton($address);
        foreach ($networks as $network) {
            [$bytes, $prefix] = self::network($network);
            if (strlen($bytes) !== strlen($address)) {
                continue;
            }
            $whole = intdiv($prefix, 8);
            $rest = $prefix % 8;
            if (substr($address, 0, $whole) !== substr($bytes, 0, $whole)) {
                continue;
            }
            if (
                $rest === 0 ||
                ((ord($address[$whole]) ^ ord($bytes[$whole])) & (0xff << (8 - $rest))) === 0
            ) {
                return true;
            }
        }
        return false;
    }

    public static function context(array $server, array $headers, ?array $networks = null): array
    {
        $networks ??= self::configured();
        foreach ($networks as $network) {
            self::network($network);
        }
        $peer = is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';
        $tls = strtolower((string) ($server['HTTPS'] ?? ''));
        $scheme =
            ($tls !== '' && !in_array($tls, ['off', '0'], true)) || getenv('APP_HTTPS') === 'true'
                ? 'https'
                : 'http';
        $result = [
            'peer_ip' => $peer,
            'client_ip' => $peer,
            'scheme' => $scheme,
            'trusted_proxy' => false
        ];
        if (!self::contains($peer, $networks)) {
            return $result;
        }
        $result['trusted_proxy'] = true;
        $headers = array_change_key_case($headers, CASE_LOWER);
        $forwarded = $headers['x-forwarded-for'] ?? '';
        if (is_string($forwarded) && strlen($forwarded) <= 8192 && $forwarded !== '') {
            $chain = array_map('trim', explode(',', $forwarded));
            if (
                count($chain) <= 32 &&
                count(
                    array_filter(
                        $chain,
                        static fn($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false
                    )
                ) === count($chain)
            ) {
                $chain[] = $peer;
                // Stop at the first untrusted address from the server side, never the attacker prefix.
                for (
                    $index = count($chain) - 1;
                    $index > 0 && self::contains($chain[$index], $networks);
                    $index--
                ) {
                }
                $result['client_ip'] = $chain[$index];
            }
        }
        $proto = $headers['x-forwarded-proto'] ?? '';
        if (is_string($proto) && strlen($proto) <= 256) {
            $parts = array_map(static fn($v) => strtolower(trim($v)), explode(',', $proto));
            if (count($parts) <= 32 && array_diff($parts, ['http', 'https']) === []) {
                $result['scheme'] = $parts[array_key_last($parts)];
            }
        }
        // Host, X-Forwarded-Host and Forwarded are deliberately not authority inputs.
        return $result;
    }
}
