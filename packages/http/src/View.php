<?php

declare(strict_types=1);

namespace Corevia\Http;

/** Trusted PHP templates. Scalar layout slots escape by default; legacy $e remains unchanged. */
final readonly class View
{
    public function __construct(private string $directory) {}
    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function render(string $name, array $data = []): string
    {
        return $this->renderFrame($name, $data, [], []);
    }

    private function renderFrame(string $name, array $data, array $sections, array $stack): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/D', $name)) {
            throw new \InvalidArgumentException('Invalid view name.');
        }
        if (count($stack) >= 16 || in_array($name, $stack, true)) {
            throw new \LogicException('Layout inheritance cycle or excessive depth.');
        }
        $root = realpath($this->directory);
        $relative = str_replace('.', '/', $name) . '.php';
        $file = $root === false ? false : realpath($root . '/' . $relative);
        if (
            $root === false ||
            $file === false ||
            !str_starts_with($file, $root . DIRECTORY_SEPARATOR)
        ) {
            throw new \OutOfBoundsException('View not found: ' . $name);
        }
        $cursor = $root;
        foreach (explode('/', $relative) as $part) {
            $cursor .= DIRECTORY_SEPARATOR . $part;
            if (is_link($cursor)) {
                throw new \InvalidArgumentException('Templates cannot traverse symlinks.');
            }
        }
        $frame = new ViewFrame($this, $sections);
        $level = ob_get_level();
        ob_start();
        try {
            (static function (
                string $__file,
                array $__data,
                View $__view,
                ViewFrame $__layout
            ): void {
                $e = View::escape(...);
                $__render = $__view->render(...);
                extract($__data, EXTR_SKIP);
                require $__file;
            })($file, $data, $this, $frame);
            if (ob_get_level() !== $level + 1) {
                throw new \LogicException('Close all template section buffers.');
            }
            $body = (string) ob_get_clean();
            return $frame->parent() === null
                ? $body
                : $this->renderFrame($frame->parent(), $data, $frame->sections($body), [
                    ...$stack,
                    $name
                ]);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }
}
