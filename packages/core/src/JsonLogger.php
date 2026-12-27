<?php

declare(strict_types=1);

namespace Corevia\Core;

final class JsonLogger implements Logger
{
    public function __construct(private readonly ?string $path = null) {}

    public function log(string $level, string $message, array $context = []): void
    {
        $remaining = 1024;
        $scrub = static function (array $data, int $depth = 0) use (&$scrub, &$remaining): array {
            if ($depth >= 16) {
                return ['_truncated' => true];
            }
            $count = 0;
            $clean = [];
            foreach ($data as $key => $value) {
                if (++$count > 256 || --$remaining < 0) {
                    $clean['_truncated'] = true;
                    break;
                }
                if (
                    preg_match(
                        '/token|secret|password|authorization|cookie|recovery|csrf|totp|credential|private[_-]?key|signing[_-]?key|request[_-]?body|payload|session(?:[_-]?(?:id|token|key|cookie))?$|^(?:code|otp|sid)$/i',
                        (string) $key
                    )
                ) {
                    $clean[$key] = '[REDACTED]';
                } elseif (is_array($value)) {
                    $clean[$key] = $scrub($value, $depth + 1);
                } elseif (is_object($value)) {
                    // Do not invoke arbitrary JsonSerializable methods or expose public properties.
                    $clean[$key] = '[object]';
                } elseif (is_resource($value) || gettype($value) === 'resource (closed)') {
                    $clean[$key] = '[resource]';
                } elseif (is_float($value) && !is_finite($value)) {
                    $clean[$key] = '[non-finite]';
                } elseif (is_string($value) && strlen($value) > 8192) {
                    $clean[$key] = substr($value, 0, 8192) . '[truncated]';
                } else {
                    $clean[$key] = $value;
                }
            }
            return $clean;
        };
        $line =
            json_encode(
                [
                    'time' => gmdate('c'),
                    'level' => $level,
                    'message' =>
                        strlen($message) > 8192
                            ? substr($message, 0, 8192) . '[truncated]'
                            : $message,
                    'context' => $scrub($context)
                ],
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
            ) . PHP_EOL;
        if ($this->path !== null) {
            if (file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) === false) {
                throw new \RuntimeException('Unable to write runtime log.');
            }
        } else {
            error_log(rtrim($line));
        }
    }
}
