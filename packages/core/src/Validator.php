<?php

declare(strict_types=1);

namespace Corevia\Core;

final class Validator
{
    /** Rules: required, string/integer/number/boolean/array/email, min/max or callable. */
    public function validate(array $input, array $rules): array
    {
        $errors = [];
        foreach ($rules as $field => $checks) {
            $present = array_key_exists($field, $input);
            $value = $input[$field] ?? null;
            $nullable = in_array('nullable', $checks, true);
            foreach ($checks as $key => $check) {
                if ($present && $value === null && $nullable && $check !== 'required') {
                    continue;
                }
                if (!$present && $check !== 'required') {
                    continue;
                }
                $size = is_string($value)
                    ? strlen($value)
                    : (is_array($value)
                        ? count($value)
                        : $value);
                $valid =
                    is_callable($check) && !is_string($check)
                        ? (bool) $check($value)
                        : match (is_string($key) ? $key : $check) {
                            'required' => $present && $value !== null,
                            'nullable' => true,
                            'date' => is_string($value) &&
                                ($date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value)) !==
                                    false &&
                                $date->format('Y-m-d') === $value,
                            'enum', 'in' => is_array($check) &&
                                count($check) <= 256 &&
                                in_array($value, $check, true),
                            'length' => (is_string($value) || is_array($value)) && $size === $check,
                            'range' => (is_int($value) ||
                                (is_float($value) && is_finite($value))) &&
                                is_array($check) &&
                                count($check) === 2 &&
                                $value >= $check[0] &&
                                $value <= $check[1],
                            'string' => is_string($value),
                            'integer' => is_int($value),
                            'number' => is_int($value) || (is_float($value) && is_finite($value)),
                            'boolean' => is_bool($value),
                            'array' => is_array($value),
                            'email' => is_string($value) &&
                                filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
                            'min' => is_numeric($size) && $size >= $check,
                            'max' => is_numeric($size) && $size <= $check,
                            default => throw new \InvalidArgumentException(
                                'Unknown validation rule.'
                            )
                        };
                if (!$valid) {
                    $errors[$field][] = is_string($key)
                        ? $key
                        : (is_string($check)
                            ? $check
                            : 'custom');
                }
            }
        }
        return $errors;
    }
}
