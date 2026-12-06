<?php

declare(strict_types=1);

namespace Corevia\Http;

final class ViewFrame
{
    private ?string $parent = null;
    private array $blocks = [];
    private bool $ownContent = false;

    public function __construct(private readonly View $view, private array $sections = []) {}

    public function extend(string $name): void
    {
        if ($this->parent !== null) {
            throw new \LogicException('Choose exactly one parent layout.');
        }
        $this->parent = $name;
    }

    public function section(string $name, string|TrustedHtml $value): void
    {
        $this->name($name);
        if ($name === 'content' && !array_key_exists($name, $this->sections)) {
            $this->ownContent = true;
        }
        $this->sections[$name] ??= $value;
    }

    public function start(string $name): void
    {
        $this->name($name);
        $this->blocks[] = $name;
        ob_start();
    }

    public function end(): void
    {
        $name = array_pop($this->blocks) ?? throw new \LogicException('No layout section is open.');
        $this->section($name, new TrustedHtml((string) ob_get_clean()));
    }

    public function yield(string $name, string|TrustedHtml $default = ''): string
    {
        $this->name($name);
        $value = $this->sections[$name] ?? $default;
        return $value instanceof TrustedHtml ? (string) $value : View::escape($value);
    }

    public function partial(string $name, array $data = []): TrustedHtml
    {
        return new TrustedHtml($this->view->render($name, $data));
    }

    private function name(string $name): void
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $name)) {
            throw new \InvalidArgumentException('Invalid layout section name.');
        }
    }

    public function parent(): ?string
    {
        return $this->parent;
    }
    public function sections(string $body): array
    {
        if ($this->blocks !== []) {
            throw new \LogicException('Close all layout sections.');
        }
        return [
            ...$this->sections,
            'content' => $this->ownContent ? $this->sections['content'] : new TrustedHtml($body)
        ];
    }
}
