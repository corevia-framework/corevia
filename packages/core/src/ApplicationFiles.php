<?php

declare(strict_types=1);

namespace Corevia\Core;

/** Application-owned paths only. No discovery, evaluation, or stream wrappers. */
final class ApplicationFiles
{
    public static function path(string $base, string $relative, bool $exists = false): string
    {
        if (
            $relative === '' ||
            str_contains($relative, '\\') ||
            str_contains($relative, ':') ||
            str_starts_with($relative, '/') ||
            preg_match('/[\x00-\x1f]/', $relative) ||
            array_intersect(explode('/', $relative), ['.', '..', '']) !== []
        ) {
            throw new \InvalidArgumentException(
                'Use an application-relative path without traversal.'
            );
        }
        $root = realpath($base);
        if ($root === false || is_link($base)) {
            throw new \InvalidArgumentException('Application root must be a regular directory.');
        }
        $path = $root;
        foreach (explode('/', $relative) as $part) {
            $path .= DIRECTORY_SEPARATOR . $part;
            if (is_link($path)) {
                throw new \InvalidArgumentException('Application paths cannot traverse symlinks.');
            }
        }
        if ($exists && !is_file($path)) {
            throw new \OutOfBoundsException('Application file not found: ' . $relative);
        }
        return $path;
    }

    public static function json(string $path, int $maximum = 1048576): array
    {
        if (!is_file($path) || is_link($path) || filesize($path) > $maximum) {
            throw new \InvalidArgumentException('Expected a bounded, regular JSON file.');
        }
        $value = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($value)) {
            throw new \InvalidArgumentException('JSON declaration must be an object.');
        }
        return $value;
    }

    public static function manifest(string $base): array
    {
        $path = self::path($base, 'config/scaffolds.json');
        if (!is_file($path)) {
            return [
                'format' => 1,
                'route_provider' => null,
                'modules' => [],
                'routes' => [],
                'commands' => [],
                'jobs' => [],
                'seeders' => [],
                'tests' => [],
                'models' => []
            ];
        }
        $data = self::json($path);
        if (
            ($data['format'] ?? null) !== 1 ||
            array_diff(array_keys($data), [
                'format',
                'route_provider',
                'modules',
                'routes',
                'commands',
                'jobs',
                'seeders',
                'tests',
                'models'
            ])
        ) {
            throw new \InvalidArgumentException('Unsupported application scaffolding manifest.');
        }
        $data['route_provider'] ??= null;
        if (
            $data['route_provider'] !== null &&
            (!is_string($data['route_provider']) ||
                strlen($data['route_provider']) > 255 ||
                !preg_match(
                    '/^(?:Corevia|App)\\\\(?:[A-Z][A-Za-z0-9]*\\\\)*[A-Z][A-Za-z0-9]*$/D',
                    $data['route_provider']
                ))
        ) {
            throw new \InvalidArgumentException('Declare a named route-provider class.');
        }
        foreach (['modules', 'routes', 'commands', 'jobs', 'seeders', 'tests', 'models'] as $key) {
            if (!is_array($data[$key] ?? [])) {
                throw new \InvalidArgumentException('Invalid manifest section: ' . $key);
            }
            $data[$key] ??= [];
        }
        return $data;
    }

    public static function identifier(string $name): string
    {
        if (
            !preg_match('/^[A-Z][A-Za-z0-9]{0,79}$/D', $name) ||
            preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])$/iD', $name) ||
            in_array(
                strtolower($name),
                [
                    'class',
                    'trait',
                    'interface',
                    'enum',
                    'match',
                    'readonly',
                    'self',
                    'parent',
                    'static',
                    'null',
                    'true',
                    'false',
                    'int',
                    'string',
                    'float',
                    'bool',
                    'array',
                    'object',
                    'mixed',
                    'never',
                    'void',
                    'resource',
                    'callable'
                ],
                true
            )
        ) {
            throw new \InvalidArgumentException('Use a non-reserved PascalCase identifier.');
        }
        try {
            token_get_all('<?php class ' . $name . ' {}', TOKEN_PARSE);
        } catch (\ParseError) {
            throw new \InvalidArgumentException('Identifier is reserved by PHP.');
        }
        return $name;
    }

    /** Only explicitly declared App classes, at their matching PSR-4 path. */
    public static function applicationClass(string $base, string $class): string
    {
        if (!preg_match('/^App\\\\(?:[A-Z][A-Za-z0-9]*\\\\)*[A-Z][A-Za-z0-9]*$/D', $class)) {
            throw new \InvalidArgumentException('Declare a named application-owned class.');
        }
        self::path($base, 'app/' . str_replace('\\', '/', substr($class, 4)) . '.php', true);
        return $class;
    }
}
