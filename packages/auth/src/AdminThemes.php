<?php
declare(strict_types=1);
namespace Corevia\Auth;

/** Shared, offline admin presets; stored custom colors remain application-owned. */
final class AdminThemes
{
    public static function names(): array
    {
        return array_keys(self::palettes());
    }

    public static function palette(string $name): array
    {
        return self::palettes()[$name] ??
            throw new \InvalidArgumentException('Unknown admin theme.');
    }

    private static function palettes(): array
    {
        return [
            'teal' => self::colors('#0f766e', '#263238', '#f0fdfa', '#ffffff', '#183146'),
            'blue' => self::colors('#1d4ed8', '#1e3a8a', '#eff6ff', '#ffffff', '#183146'),
            'dark' => self::colors(
                '#0f766e',
                '#263238',
                '#0f172a',
                '#1e293b',
                '#f8fafc',
                true,
                '#5eead4'
            ),
            'emerald' => self::colors('#047857', '#064e3b', '#ecfdf5', '#ffffff', '#064e3b'),
            'violet' => self::colors('#6d28d9', '#4c1d95', '#f5f3ff', '#ffffff', '#2e1065'),
            'rose' => self::colors('#be123c', '#881337', '#fff1f2', '#ffffff', '#4c0519'),
            'amber' => self::colors('#b45309', '#78350f', '#fffbeb', '#ffffff', '#451a03'),
            'slate' => self::colors('#475569', '#0f172a', '#f1f5f9', '#ffffff', '#1e293b'),
            'ocean' => self::colors('#0e7490', '#155e75', '#ecfeff', '#ffffff', '#164e63'),
            'midnight' => self::colors(
                '#2563eb',
                '#334155',
                '#020617',
                '#0f172a',
                '#f1f5f9',
                true,
                '#93c5fd'
            )
        ];
    }

    private static function colors(
        string $primary,
        string $secondary,
        string $background,
        string $surface,
        string $text,
        bool $dark = false,
        ?string $link = null
    ): array {
        return compact('primary', 'secondary', 'background', 'surface', 'text', 'dark') + [
            'link' => $link ?? $primary
        ];
    }
}
