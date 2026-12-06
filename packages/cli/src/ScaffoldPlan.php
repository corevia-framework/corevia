<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Core\ApplicationFiles;

/** A preflighted, app-owned multi-file change set. Existing PHP is never edited. */
final class ScaffoldPlan
{
    private array $files = [];
    private array $expected = [];

    public function __construct(private readonly string $basePath) {}

    public function contains(string $relative): bool
    {
        return array_key_exists($relative, $this->files);
    }
    public function content(string $relative): string
    {
        return $this->files[$relative] ??
            throw new \OutOfBoundsException('File is not in the generation plan.');
    }

    /** Installer recovery only: reuse a receipt-owned, byte-identical artifact. */
    public function reuse(string $relative, string $content, string $expectedHash): void
    {
        $path = ApplicationFiles::path($this->basePath, $relative);
        if (!is_file($path)) {
            $this->create($relative, $content);
            return;
        }
        if (
            !hash_equals($expectedHash, hash_file('sha256', $path)) ||
            file_get_contents($path) !== $content
        ) {
            throw new \LogicException(
                'Refusing to adopt an edited recovery artifact: ' . $relative
            );
        }
    }

    public function create(string $relative, string $content): void
    {
        $path = ApplicationFiles::path($this->basePath, $relative);
        if (file_exists($path) || isset($this->files[$relative])) {
            throw new \LogicException('Refusing to overwrite existing file: ' . $relative);
        }
        $this->files[$relative] = $content;
        $this->expected[$relative] = null;
    }

    public function json(string $relative, array $value): void
    {
        if ($relative === 'config/scaffolds.json') {
            foreach (
                ['modules', 'routes', 'commands', 'jobs', 'seeders', 'tests', 'models']
                as $section
            ) {
                if (($value[$section] ?? null) === []) {
                    $value[$section] = new \stdClass();
                }
            }
        }
        $path = ApplicationFiles::path($this->basePath, $relative);
        if (!array_key_exists($relative, $this->expected)) {
            $this->expected[$relative] = is_file($path) ? file_get_contents($path) : null;
        }
        $this->files[$relative] =
            json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) .
            "\n";
    }

    public function apply(bool $preview = false, ?callable $verify = null): array
    {
        $paths = array_keys($this->files);
        $report = ['preview' => $preview, 'files' => $paths, 'overwrites_user_php' => false];
        if ($preview) {
            return $report;
        }
        $storage = ApplicationFiles::path($this->basePath, 'storage');
        if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
            throw new \RuntimeException('Cannot create private generator storage.');
        }
        $lockPath = ApplicationFiles::path($this->basePath, 'storage/.generation.lock');
        $lock = fopen($lockPath, 'c+b');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Cannot acquire generator lock.');
        }
        $written = [];
        try {
            foreach ($this->files as $relative => $_) {
                $path = ApplicationFiles::path($this->basePath, $relative);
                $actual = is_file($path) ? file_get_contents($path) : null;
                if ($actual !== $this->expected[$relative]) {
                    throw new \RuntimeException(
                        'Application file changed during generation: ' . $relative
                    );
                }
            }
            foreach ($this->files as $relative => $content) {
                $path = ApplicationFiles::path($this->basePath, $relative);
                if (
                    !is_dir(dirname($path)) &&
                    !mkdir(dirname($path), 0755, true) &&
                    !is_dir(dirname($path))
                ) {
                    throw new \RuntimeException('Cannot create generator directory: ' . $relative);
                }
                if ($this->expected[$relative] === null) {
                    $handle = @fopen($path, 'x+b');
                    if ($handle === false) {
                        throw new \RuntimeException(
                            'File exists or cannot be created: ' . $relative
                        );
                    }
                    $written[] = $relative;
                    try {
                        if (fwrite($handle, $content) !== strlen($content) || !fflush($handle)) {
                            throw new \RuntimeException('Incomplete file write: ' . $relative);
                        }
                    } finally {
                        fclose($handle);
                    }
                } else {
                    $temporary = $path . '.generation-' . bin2hex(random_bytes(8));
                    if (file_put_contents($temporary, $content, LOCK_EX) !== strlen($content)) {
                        throw new \RuntimeException('Cannot stage manifest update: ' . $relative);
                    }
                    try {
                        if (
                            file_get_contents($path) !== $this->expected[$relative] ||
                            !rename($temporary, $path)
                        ) {
                            throw new \RuntimeException('Concurrent manifest edit: ' . $relative);
                        }
                        $written[] = $relative;
                    } finally {
                        if (is_file($temporary)) {
                            unlink($temporary);
                        }
                    }
                }
            }
            if ($verify !== null) {
                $verify();
                $report['runtime_verified'] = true;
            }
            return $report;
        } catch (\Throwable $error) {
            foreach (array_reverse($written) as $relative) {
                $path = ApplicationFiles::path($this->basePath, $relative);
                if (is_file($path) && file_get_contents($path) === $this->files[$relative]) {
                    if ($this->expected[$relative] === null) {
                        unlink($path);
                    } else {
                        file_put_contents($path, $this->expected[$relative], LOCK_EX);
                    }
                }
            }
            throw $error;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
