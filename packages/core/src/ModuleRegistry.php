<?php

declare(strict_types=1);

namespace Corevia\Core;

final class ModuleRegistry
{
    private array $modules = [];
    private array $health = [];
    private array $contexts = [];
    private array $manifests = [];
    private array $started = [];
    private bool $registered = false;
    private bool $activated = false;
    private ?Container $container = null;
    private ?Capabilities $capabilities = null;
    private bool $canonical = false;
    private array $priorities = [];
    private ?CompositionPlan $plan = null;

    public function __construct(private readonly Logger $logger) {}
    private function logFailure(string $message, array $context): void
    {
        try {
            $this->logger->log('error', $message, $context);
        } catch (\Throwable) {
            // Health/errors retain the module failure; diagnostics must not skip independent cleanup.
        }
    }

    public function add(Module $module, bool $enabled = true): void
    {
        $name = $module->name();
        if (isset($this->modules[$name])) {
            throw new \InvalidArgumentException('Duplicate module: ' . $name);
        }
        if ($this->registered) {
            throw new \LogicException('Register modules before boot.');
        }
        $this->modules[$name] = $module;
        $this->health[$name] = ['status' => $enabled ? 'pending' : 'disabled', 'errors' => []];
    }

    public function boot(
        array $config = [],
        ?Container $container = null,
        ?Capabilities $capabilities = null
    ): void {
        if ($this->registered) {
            return;
        }
        $this->registered = true;
        $this->container = $container;
        $this->capabilities = $capabilities ?? new Capabilities();
        if ($this->canonical) {
            $disabled = array_keys(
                array_filter(
                    $this->health,
                    static fn(array $health): bool => $health['status'] === 'disabled'
                )
            );
            $this->plan = CompositionPlan::resolve($this->modules, $disabled, $this->priorities);
            foreach ($this->plan->order as $name) {
                foreach ($this->plan->definitions[$name]['requires'] as $capability) {
                    if (!$this->capabilities->has($capability)) {
                        throw new \LogicException(
                            'Unavailable composition capability: ' . $capability
                        );
                    }
                }
            }
        }
        foreach ($this->plan?->order ?? array_keys($this->modules) as $name) {
            $this->bootOne($name, [], $config);
        }
    }

    public function canonical(): void
    {
        if ($this->registered) {
            throw new \LogicException('Select composition before boot.');
        }
        $this->canonical = true;
    }
    public function plan(): ?CompositionPlan
    {
        return $this->plan;
    }
    private function dependencies(string $name): array
    {
        return $this->plan?->definitions[$name]['dependencies'] ??
            $this->modules[$name]->dependencies();
    }

    private function bootOne(string $name, array $stack, array $config): bool
    {
        $status = $this->health[$name]['status'] ?? 'missing';
        if ($status !== 'pending') {
            return $status === 'healthy';
        }
        try {
            if (in_array($name, $stack, true)) {
                throw new \RuntimeException('Circular module dependency.');
            }
            $module = $this->modules[$name];
            $manifest =
                $this->plan?->manifests[$name] ??
                ($module instanceof ManifestProvider
                    ? $module->manifest()
                    : new ModuleManifest($name, dependencies: $module->dependencies()));
            $declared = $this->dependencies($name);
            $manifestDependencies = $manifest->dependencies;
            sort($declared);
            sort($manifestDependencies);
            if ($manifest->id !== $name || $declared !== $manifestDependencies) {
                throw new \RuntimeException(
                    'Manifest ID/dependencies must match the Module contract.'
                );
            }
            $this->manifests[$name] = $manifest;
            foreach ($manifest->requires as $capability) {
                if (!$this->capabilities->has($capability)) {
                    throw new \RuntimeException('Unavailable capability: ' . $capability);
                }
            }
            foreach ($this->dependencies($name) as $dependency) {
                if (!$this->bootOne($dependency, [...$stack, $name], $config)) {
                    throw new \RuntimeException('Unavailable dependency: ' . $dependency);
                }
            }
            $context = new ModuleContext(
                $name,
                ConfigRepository::merge($manifest->defaults, $config[$name] ?? []),
                $this->container,
                $manifest
            );
            $this->modules[$name]->register($context);
            // A flow may only execute actions from its own module or declared dependencies.
            $permitted = $context->registeredActions;
            $collect = function (string $dependency) use (&$collect, &$permitted): void {
                $permitted += $this->contexts[$dependency]->registeredActions;
                foreach ($this->dependencies($dependency) as $nested) {
                    $collect($nested);
                }
            };
            foreach ($this->dependencies($name) as $dependency) {
                $collect($dependency);
            }
            foreach ($context->registeredFlows as $flow) {
                $graphErrors = FlowGraph::errors($flow);
                if ($graphErrors !== []) {
                    throw new \RuntimeException(
                        $graphErrors[0]['code'] .
                            ' at step ' .
                            $graphErrors[0]['step'] .
                            ': ' .
                            $graphErrors[0]['message']
                    );
                }
                foreach ($flow->steps as $index => $step) {
                    if (isset($flow->controls[$index])) {
                        continue;
                    }
                    $referenced =
                        $step->checkpoint !== null
                            ? []
                            : ($step->parallelActions ?: [$step->action]);
                    if ($step->compensation !== null) {
                        $referenced[] = $step->compensation;
                    }
                    foreach ($referenced as $action) {
                        if (!isset($permitted[$action]) && !in_array($action, $permitted, true)) {
                            throw new \RuntimeException('Undeclared action dependency: ' . $action);
                        }
                    }
                }
            }
            foreach ($this->contexts as $existing) {
                if (
                    array_intersect_key(
                        $existing->registeredActions,
                        $context->registeredActions
                    ) ||
                    array_intersect_key($existing->registeredFlows, $context->registeredFlows)
                ) {
                    throw new \RuntimeException('Duplicate action or flow registration.');
                }
            }
            $this->contexts[$name] = $context;
            $context->freeze();
            $this->health[$name]['status'] = 'healthy';
            return true;
        } catch (\Throwable $exception) {
            $this->health[$name] = ['status' => 'failed', 'errors' => [$exception->getMessage()]];
            $this->logFailure('Module registration failed', [
                'module' => $name,
                'exception' => ExceptionIdentity::name($exception)
            ]);
            return false;
        }
    }

    /** Healthy owner plus its declared dependency closure; no discovery or execution. */
    public function actionDeclarations(string $module): array
    {
        $actions = [];
        $seen = [];
        $collect = function (string $name) use (&$collect, &$actions, &$seen): void {
            if (isset($seen[$name])) {
                return;
            }
            $seen[$name] = true;
            $context =
                $this->contexts[$name] ??
                throw new \OutOfBoundsException('Module context is unavailable.');
            $actions += $context->registeredActions;
            foreach ($this->dependencies($name) as $dependency) {
                $collect($dependency);
            }
        };
        $collect($module);
        return $actions;
    }

    public function health(): array
    {
        return $this->health;
    }

    /** Public health keeps availability metadata, never arbitrary module exception messages. */
    public function publicHealth(): array
    {
        $health = $this->health;
        foreach ($health as &$item) {
            if (($item['errors'] ?? []) !== []) {
                $item['errors'] = ['Module unavailable; inspect private operator diagnostics.'];
            }
        }
        unset($item);
        return $health;
    }

    public function priority(string $id, int $priority): void
    {
        if ($this->registered || abs($priority) > 1000) {
            throw new \LogicException('Set a bounded priority before module registration.');
        }
        $this->priorities[$id] = $priority;
    }

    public function moduleClass(string $id): ?string
    {
        return isset($this->modules[$id]) ? $this->modules[$id]::class : null;
    }

    public function contexts(): array
    {
        return array_filter(
            $this->contexts,
            fn(ModuleContext $context): bool => $this->health[$context->module]['status'] ===
                'healthy'
        );
    }

    public function manifests(): array
    {
        return $this->manifests;
    }

    /** Boot/ready in dependency order; a failed lifecycle hook disables its dependents. */
    public function activate(): void
    {
        if (!$this->registered) {
            throw new \LogicException('Register modules first.');
        }
        if ($this->activated) {
            return;
        }
        $this->activated = true;
        foreach (['boot', 'ready'] as $phase) {
            foreach ($this->contexts as $name => $context) {
                if ($this->health[$name]['status'] !== 'healthy') {
                    continue;
                }
                foreach ($this->dependencies($name) as $dependency) {
                    if ($this->health[$dependency]['status'] !== 'healthy') {
                        $this->health[$name] = [
                            'status' => 'failed',
                            'phase' => $phase,
                            'errors' => ['Unavailable dependency: ' . $dependency]
                        ];
                        break;
                    }
                }
                if ($this->health[$name]['status'] !== 'healthy') {
                    if (isset($this->started[$name])) {
                        $this->shutdownOne($name);
                    }
                    continue;
                }
                $module = $this->modules[$name];
                if (!($module instanceof ModuleLifecycle)) {
                    continue;
                }
                try {
                    if ($phase === 'boot') {
                        $this->started[$name] = true;
                    }
                    $module->$phase($context);
                } catch (\Throwable $exception) {
                    $this->health[$name] = [
                        'status' => 'failed',
                        'phase' => $phase,
                        'errors' => ['Module ' . $phase . ' hook failed.']
                    ];
                    $this->logFailure('Module lifecycle failed', [
                        'module' => $name,
                        'phase' => $phase,
                        'exception' => ExceptionIdentity::name($exception)
                    ]);
                    $affected = [$name => true];
                    do {
                        $previous = count($affected);
                        foreach ($this->contexts as $dependent => $dependentContext) {
                            if (
                                !isset($affected[$dependent]) &&
                                array_intersect(
                                    $this->dependencies($dependent),
                                    array_keys($affected)
                                )
                            ) {
                                $affected[$dependent] = true;
                                $this->health[$dependent] = [
                                    'status' => 'failed',
                                    'phase' => $phase,
                                    'errors' => ['Unavailable lifecycle dependency: ' . $name]
                                ];
                            }
                        }
                    } while (count($affected) !== $previous);
                    foreach (array_reverse(array_keys($this->started)) as $started) {
                        if (isset($affected[$started])) {
                            $this->shutdownOne($started);
                        }
                    }
                }
            }
        }
    }

    /** @return list<Error> Resources are released in reverse dependency order. */
    public function shutdown(): array
    {
        $errors = [];
        foreach (array_reverse(array_keys($this->started)) as $name) {
            $error = $this->shutdownOne($name);
            if ($error !== null) {
                $errors[] = $error;
            }
        }
        return $errors;
    }

    private function shutdownOne(string $name): ?Error
    {
        unset($this->started[$name]);
        try {
            $this->modules[$name]->shutdown($this->contexts[$name]);
            return null;
        } catch (\Throwable $exception) {
            $this->health[$name]['errors'][] = 'Module shutdown hook failed.';
            $this->logFailure('Module shutdown failed', [
                'module' => $name,
                'exception' => ExceptionIdentity::name($exception)
            ]);
            return new Error('MODULE_SHUTDOWN_FAILED', 'Module cleanup failed: ' . $name);
        }
    }
}
