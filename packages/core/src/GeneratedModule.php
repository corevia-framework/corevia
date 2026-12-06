<?php

declare(strict_types=1);

namespace Corevia\Core;

/** Opt-in app-owned module.json, never a directory scanner. */
abstract class GeneratedModule implements Module
{
    protected const MANIFEST = '';

    private function definition(): array
    {
        $data = ApplicationFiles::json(static::MANIFEST);
        if (
            !is_string($data['id'] ?? null) ||
            !preg_match('/^[a-z][a-z0-9_.-]{0,79}$/D', $data['id']) ||
            !is_array($data['dependencies'] ?? null) ||
            !array_is_list($data['dependencies']) ||
            !is_array($data['actions'] ?? null) ||
            !is_array($data['flows'] ?? null)
        ) {
            throw new \InvalidArgumentException('Invalid generated module declaration.');
        }
        return $data;
    }

    public function name(): string
    {
        return $this->definition()['id'];
    }
    public function dependencies(): array
    {
        return $this->definition()['dependencies'];
    }

    public function register(ModuleContext $context): void
    {
        $data = $this->definition();
        $namespace = substr(static::class, 0, (int) strrpos(static::class, '\\') + 1);
        foreach ([$data['actions'], $data['flows']] as $entries) {
            foreach ($entries as $public => $class) {
                if (
                    !is_string($public) ||
                    !preg_match('/^[a-z][a-z0-9_.-]{0,127}$/D', $public) ||
                    !is_string($class) ||
                    !str_starts_with($class, $namespace) ||
                    !preg_match('/^[A-Za-z0-9_\\\\]+$/D', $class)
                ) {
                    throw new \InvalidArgumentException(
                        'Generated registration violates module ownership.'
                    );
                }
                ApplicationFiles::path(
                    dirname(static::MANIFEST),
                    str_replace('\\', '/', substr($class, strlen($namespace))) . '.php',
                    true
                );
            }
        }
        $context->actions($data['actions']);
        foreach ($data['flows'] as $public => $class) {
            if (!is_callable([$class, 'define'])) {
                throw new \InvalidArgumentException('Flow class must expose define(): Flow.');
            }
            $flow = $class::define();
            if (!($flow instanceof Flow) || $flow->name !== $public) {
                throw new \InvalidArgumentException(
                    'Flow name disagrees with its owning manifest.'
                );
            }
            $context->flows([$flow]);
        }
    }
}
