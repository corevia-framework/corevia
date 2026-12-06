<?php

declare(strict_types=1);

namespace Corevia\Core;

final class Corevia
{
    public readonly Container $container;
    public readonly ModuleRegistry $registry;
    public readonly EventBus $events;
    public readonly Kernel $kernel;
    public readonly ConfigRepository $config;
    public readonly Capabilities $capabilities;
    public readonly ScopeManager $scopes;
    private array $actions = [];
    private array $flows = [];
    private ?FlowEngine $engine = null;
    private ?RuntimeProfile $runtimeProfile = null;
    private bool $profileRegistration = false;
    private bool $generatedRegistration = false;

    private function __construct(
        public readonly string $basePath,
        public readonly RunStore $store,
        public readonly Logger $logger,
        ?ConfigRepository $config = null,
        ?Capabilities $capabilities = null
    ) {
        $this->config = $config ?? new ConfigRepository();
        $this->capabilities = $capabilities ?? new Capabilities();
        $this->capabilities->define('core.runtime', metadata: ['version' => Version::VERSION]);
        $this->capabilities->define('core.flows');
        $this->capabilities->define('core.events');
        $this->capabilities->define('core.run_store', metadata: ['adapter' => $store::class]);
        $this->kernel = new Kernel($logger);
        $this->scopes = new ScopeManager($logger);
        $this->container = new Container($this->scopes);
        $this->registry = new ModuleRegistry($logger);
        $this->events = new LocalEventBus($logger);
        $this->container->set(EventBus::class, $this->events);
        $this->container->set(Logger::class, $logger);
        $this->container->set(RunStore::class, $store);
        $this->container->set(ConfigRepository::class, $this->config);
        $this->container->set(Capabilities::class, $this->capabilities);
        $this->container->set(Kernel::class, $this->kernel);
        $this->container->set(self::class, $this);
        $this->container->set(ScopeManager::class, $this->scopes);
        $this->container->scoped(
            ExecutionScope::class,
            fn(): ExecutionScope => $this->scopes->current() ??
                throw new \LogicException('No execution scope is active.')
        );
    }

    public static function create(
        string $basePath,
        ?RunStore $store = null,
        ?Logger $logger = null,
        ?ConfigRepository $config = null,
        ?Capabilities $capabilities = null
    ): self {
        return new self(
            $basePath,
            $store ?? new MemoryRunStore(),
            $logger ?? new JsonLogger(),
            $config,
            $capabilities
        );
    }

    /** @param list<Module|class-string<Module>> $modules */
    public function modules(array $modules, array $disabled = []): self
    {
        $this->kernel->assertConfigurable();
        if ($this->runtimeProfile !== null && !$this->profileRegistration) {
            throw new \LogicException('Extend the catalog before selecting a runtime profile.');
        }
        foreach ($modules as $module) {
            $instance = is_string($module) ? $this->container->get($module) : $module;
            $this->registry->add($instance, !in_array($instance->name(), $disabled, true));
        }
        return $this;
    }

    /** V3 canonical ordering; V2 modules() preserves declared registration order. */
    public function compose(array $modules, array $disabled = []): self
    {
        $this->kernel->assertConfigurable();
        $this->registry->canonical();
        return $this->modules($modules, $disabled);
    }

    public function profile(
        string $name,
        array $catalog = [],
        array $include = [],
        array $exclude = []
    ): self {
        $this->kernel->assertConfigurable();
        if ($this->runtimeProfile !== null || $this->registry->health() !== []) {
            throw new \LogicException('Select one profile before registering modules.');
        }
        $profile = RuntimeProfile::resolve($name, $catalog, $include, $exclude);
        $modules = [];
        foreach ($profile->selected as $id) {
            $definition = $profile->definitions[$id];
            $module = $this->container->get($definition->class);
            if (!($module instanceof Module)) {
                throw new \LogicException('Catalog class must implement Module.');
            }
            $actual = $module->dependencies();
            $declared = $definition->dependencies;
            sort($actual, SORT_STRING);
            sort($declared, SORT_STRING);
            if ($module->name() !== $id || $actual !== $declared) {
                throw new \LogicException('Catalog disagrees with module: ' . $id);
            }
            $modules[] = $module;
        }
        $this->runtimeProfile = $profile;
        $this->config->set('runtime.profile', $name);
        foreach ($profile->features as $feature) {
            $this->capabilities->define('profile.' . $feature, metadata: ['profile' => $name]);
        }
        $this->profileRegistration = true;
        try {
            return $this->compose($modules);
        } finally {
            $this->profileRegistration = false;
        }
    }
    public function runtimeProfile(): ?RuntimeProfile
    {
        return $this->runtimeProfile;
    }
    public function requireFeature(string $feature): void
    {
        if ($this->runtimeProfile !== null && !$this->runtimeProfile->allows($feature)) {
            throw new \LogicException(
                'Runtime profile ' .
                    $this->runtimeProfile->name .
                    ' does not enable ' .
                    $feature .
                    '.'
            );
        }
    }

    public function graph(): array
    {
        $this->kernel->assertReady();
        $plan =
            $this->registry->plan() ??
            throw new \LogicException('Use compose() for a compiled application graph.');
        $modules = [];
        foreach ($this->registry->contexts() as $id => $context) {
            $actions = $context->registeredActions;
            ksort($actions, SORT_STRING);
            $flows = [];
            foreach ($context->registeredFlows as $name => $flow) {
                $steps = [];
                foreach ($flow->steps as $step) {
                    $data = get_object_vars($step);
                    $data['condition'] = $step->condition !== null;
                    $steps[] = $data;
                }
                $flows[$name] = ['state' => $flow->stateClass, 'steps' => $steps];
            }
            ksort($flows, SORT_STRING);
            $events = array_map(
                static fn(array $handler): string => $handler[0],
                $context->handlers
            );
            sort($events, SORT_STRING);
            $modules[$id] = ['actions' => $actions, 'flows' => $flows, 'listeners' => $events];
        }
        return DeclarationIdentity::normalize([
            'format' => 1,
            'profile' => $this->runtimeProfile?->jsonSerialize(),
            'plan' => $plan->jsonSerialize(),
            'registrations' => $modules,
            'bindings' => $this->container->definitions(),
            'health' => $this->registry->health(),
            'capabilities' => $this->capabilities->all()
        ]);
    }

    public function effectiveConfiguration(): array
    {
        $this->kernel->assertReady();
        $modules = [];
        foreach ($this->registry->contexts() as $id => $context) {
            $modules[$id] = $context->config;
        }
        return ['application' => $this->config->all(), 'modules' => $modules];
    }

    public function boot(array $config = []): void
    {
        if (!$this->generatedRegistration) {
            GeneratedModules::register($this);
            $this->generatedRegistration = true;
        }
        $this->kernel->boot(
            function () use ($config): void {
                $modules = $this->config->get('modules', []);
                if (!is_array($modules)) {
                    throw new \InvalidArgumentException('Module configuration must be an array.');
                }
                $this->config->set('modules', ConfigRepository::merge($modules, $config));
                $this->registry->boot(
                    $this->config->get('modules'),
                    $this->container,
                    $this->capabilities
                );
                $this->config->freeze();
            },
            function (): void {
                $this->registry->activate();
                $this->assembleRuntime();
            }
        );
    }

    public function onReady(callable $hook): self
    {
        $this->kernel->onReady(fn() => $hook($this));
        return $this;
    }

    public function onShutdown(callable $hook): self
    {
        $this->kernel->onShutdown(fn() => $hook($this));
        return $this;
    }

    public function shutdown(): array
    {
        if ($this->scopes->activeCount() > 0) {
            throw new \LogicException('Finish execution scopes before shutting down.');
        }
        return $this->kernel->shutdown(fn(): array => $this->registry->shutdown());
    }

    public function scope(string $kind, callable $work, array $metadata = []): mixed
    {
        $this->kernel->assertReady();
        return $this->scopes->run($kind, $work, $metadata);
    }

    private function assembleRuntime(): void
    {
        foreach ($this->registry->contexts() as $context) {
            foreach ($context->registeredActions as $name => $class) {
                $this->actions[$name] = ['class' => $class, 'module' => $context->module];
            }
            foreach ($context->registeredFlows as $name => $flow) {
                $this->flows[$name] = $flow;
            }
            foreach ($context->handlers as [$event, $handler]) {
                $this->events->on($event, $handler);
            }
        }
        foreach ($this->registry->contexts() as $context) {
            foreach ($context->registeredFlows as $name => $flow) {
                $this->flowActions[$name] = array_intersect_key(
                    $this->actions,
                    $this->registry->actionDeclarations($context->module)
                );
            }
        }
        $this->engine = new FlowEngine(
            new ActionRunner($this->container),
            $this->store,
            $this->events,
            $this->logger,
            $this->actions,
            $this->container->has(ParallelExecutor::class)
                ? $this->container->get(ParallelExecutor::class)
                : null,
            $this->flowActions
        );
    }

    public function flowDiagnostics(?string $name = null): array
    {
        $reports = [];
        foreach ($name === null ? $this->flows : [$name => $this->flow($name)] as $flow) {
            $reports[$flow->name] = FlowValidator::inspect(
                $flow,
                $this->flowActions[$flow->name] ?? $this->actions,
                $this->container->has(ParallelExecutor::class)
            );
            foreach ($this->registry->contexts() as $context) {
                if (($context->registeredFlows[$flow->name] ?? null) !== $flow) {
                    continue;
                }
                $reports[$flow->name]['owner'] = $context->module;
                $class = $this->registry->moduleClass($context->module);
                $file = $class === null ? false : (new \ReflectionClass($class))->getFileName();
                $reports[$flow->name]['source'] =
                    $file === false
                        ? null
                        : str_replace(
                            '\\',
                            '/',
                            str_starts_with($file, $this->basePath)
                                ? substr($file, strlen($this->basePath) + 1)
                                : $file
                        );
            }
        }
        return [
            'valid' => !in_array(false, array_column($reports, 'valid'), true),
            'flows' => $reports
        ];
    }

    private array $flowActions = [];

    public function flows(): array
    {
        return $this->flows;
    }

    public function flow(string $name): Flow
    {
        return $this->flows[$name] ?? throw new \OutOfBoundsException('Flow not found.');
    }

    public function run(
        string $name,
        array $input,
        ?string $key = null,
        ?string $traceId = null,
        ?string $requestId = null
    ): FlowResult {
        $this->kernel->assertReady();
        if ($this->scopes->current() === null) {
            return $this->scope(
                'flow',
                fn(): FlowResult => $this->run($name, $input, $key, $traceId, $requestId)
            );
        }
        $flow = $this->flow($name);
        return ($this->engine ?? throw new \LogicException('Boot first.'))->run(
            $flow,
            new $flow->stateClass($input),
            $key,
            $traceId,
            $requestId
        );
    }

    public function retry(string $runId, int $step): FlowResult
    {
        $this->kernel->assertReady();
        if ($this->scopes->current() === null) {
            return $this->scope('retry', fn(): FlowResult => $this->retry($runId, $step));
        }
        $run = $this->store->get($runId) ?? throw new \OutOfBoundsException('Run not found.');
        return ($this->engine ?? throw new \LogicException('Boot first.'))->retry(
            $this->flow($run['flow_name']),
            $runId,
            $step
        );
    }

    public function resume(string $runId, ?string $event = null): FlowResult
    {
        $this->kernel->assertReady();
        if ($this->scopes->current() === null) {
            return $this->scope('resume', fn(): FlowResult => $this->resume($runId, $event));
        }
        $run = $this->store->get($runId) ?? throw new \OutOfBoundsException('Run not found.');
        return $this->engine->resume($this->flow($run['flow_name']), $runId, $event);
    }

    public function call(
        string $name,
        array $input,
        string $traceId,
        string $requestId
    ): ActionResult {
        $this->kernel->assertReady();
        if ($this->scopes->current() === null) {
            return $this->scope(
                'action',
                fn(): ActionResult => $this->call($name, $input, $traceId, $requestId)
            );
        }
        $entry = $this->actions[$name] ?? null;
        if ($entry === null) {
            return ActionResult::failure('ACTION_NOT_FOUND', 'Action not found.');
        }
        return (new ActionRunner($this->container))->run(
            $entry['class'],
            new State($input),
            new ExecutionContext(
                $requestId,
                $traceId,
                'action.call',
                $entry['module'],
                $this->events,
                $this->logger,
                $requestId
            )
        );
    }
}
