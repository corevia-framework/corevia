<?php

declare(strict_types=1);

namespace Corevia\Http;

class ResourceSerializer
{
    public const VISIBLE = [];

    public static function sensitive(string $name): bool
    {
        return in_array($name, ['owner_id', 'tenant_id'], true) ||
            preg_match(
                '/password|secret|credential|(?:access|refresh|api|auth)_?token|(?:^|_)(?:token|csrf|authorization|cookie|(?:api|private|signing)_?key|session_?digest|auth_?version)(?:$|_)/i',
                $name
            ) === 1;
    }

    public static function make(array $record, array $fields = []): array
    {
        $visible = static::VISIBLE !== [] ? static::VISIBLE : $fields;
        $result = [];
        foreach ($visible as $field) {
            if (!self::sensitive($field) && array_key_exists($field, $record)) {
                $result[$field] = self::redact($record[$field]);
            }
        }
        return $result;
    }

    private static function redact(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        foreach ($value as $key => $item) {
            if (is_string($key) && self::sensitive($key)) {
                unset($value[$key]);
            } else {
                $value[$key] = self::redact($item);
            }
        }
        return $value;
    }
}
