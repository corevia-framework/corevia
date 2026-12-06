<?php

declare(strict_types=1);

namespace Corevia\Cli;

use Corevia\Auth\{AuthService, SessionMiddleware, ResourceController};
use Corevia\Http\{
    Router,
    RouteProvider,
    Middleware,
    View,
    Response,
    ResourceMode,
    Csrf,
    ResourceFlash
};
use Corevia\Core\{ApplicationFiles, Corevia};
use Corevia\Persistence\{DatabaseManager, SqlConnection};

final class GeneratedRoutes implements RouteProvider
{
    public static function register(Corevia $app, Router $router): void
    {
        if (!is_file($app->basePath . '/config/scaffolds.json')) {
            return;
        }
        $manifest = ApplicationFiles::manifest($app->basePath);
        if ($manifest['routes'] === []) {
            return;
        }
        \Corevia\Persistence\GeneratedData::bind($app);
        // Bind shared admin authentication before registering any generated resource route.
        foreach ($manifest['routes'] as $reference) {
            if (!is_array($reference)) {
                throw new \InvalidArgumentException('Invalid generated route reference.');
            }
            if (isset($reference['module'])) {
                $module =
                    $manifest['modules'][$reference['module']] ??
                    throw new \InvalidArgumentException('Unknown route owner.');
                if (($app->registry->health()[$module['id']]['status'] ?? null) !== 'healthy') {
                    continue;
                }
            }
            $definition = ApplicationFiles::json(
                ApplicationFiles::path($app->basePath, $reference['file'] ?? '', true),
                131072
            );
            if (
                ($definition['kind'] ?? null) === 'admin' &&
                ($app->container->has(View::class) || $app->runtimeProfile() !== null)
            ) {
                \Corevia\Auth\AdminPanel::services($app, $definition);
            }
        }
        \Corevia\Auth\AdminResources::configure($app);
        foreach ($manifest['routes'] as $reference) {
            if (!is_array($reference)) {
                throw new \InvalidArgumentException('Invalid generated route reference.');
            }
            if (isset($reference['module'])) {
                $module =
                    $manifest['modules'][$reference['module']] ??
                    throw new \InvalidArgumentException('Unknown route owner.');
                if (($app->registry->health()[$module['id']]['status'] ?? null) !== 'healthy') {
                    continue;
                }
            }
            $file = ApplicationFiles::path($app->basePath, $reference['file'] ?? '', true);
            $definition = ApplicationFiles::json($file, 131072);
            if (($definition['kind'] ?? null) === 'admin') {
                if (!$app->container->has(View::class) && $app->runtimeProfile() === null) {
                    continue;
                }
                // Installed only by the explicit admin installer; no schema changes here.
                if (!class_exists(\Corevia\Auth\AdminPanel::class)) {
                    throw new \LogicException('Admin runtime is unavailable.');
                }
                \Corevia\Auth\AdminPanel::register($app, $router, $definition);
                continue;
            }
            self::definition($app, $router, $definition, $reference['module'] ?? null);
        }
    }

    private static function definition(
        Corevia $app,
        Router $router,
        array $definition,
        ?string $owner
    ): void {
        if (($definition['kind'] ?? null) === 'asset') {
            $file = $definition['file'] ?? '';
            $path = $definition['path'] ?? '';
            if (
                !is_string($file) ||
                !is_string($path) ||
                !preg_match('~^public/assets/([a-z0-9_.-]+\\.(css|js))$~D', $file, $parts) ||
                $path !== '/assets/' . $parts[1]
            ) {
                throw new \InvalidArgumentException(
                    'Generated assets must name a regular CSS or JS file in public/assets.'
                );
            }
            $absolute = ApplicationFiles::path($app->basePath, $file, true);
            if (filesize($absolute) > 2097152) {
                throw new \InvalidArgumentException('Generated asset exceeds 2MiB.');
            }
            $type = $parts[2] === 'css' ? 'text/css' : 'text/javascript';
            $route = $router->get(
                $path,
                static fn(): Response => new Response((string) file_get_contents($absolute), 200, [
                    'Content-Type' => $type . '; charset=utf-8',
                    'X-Content-Type-Options' => 'nosniff'
                ])
            );
            $route->owner = $owner;
            $route->handlerName = 'asset:' . $file;
            return;
        }
        if (!in_array($definition['kind'] ?? null, ['resource', 'route', 'view'], true)) {
            throw new \InvalidArgumentException('Unknown generated route kind.');
        }
        if (
            isset($definition['admin']) &&
            !isset(
                $app->container->get(\Corevia\Auth\AdminResources::class)->entries[
                    $definition['admin']['key'] ?? ''
                ]
            )
        ) {
            return;
        }
        $path = $definition['path'] ?? '';
        $prefix = $definition['prefix'] ?? '';
        foreach ([$path, $prefix] as $value) {
            if (
                !is_string($value) ||
                ($value !== '' &&
                    (!str_starts_with($value, '/') ||
                        str_contains($value, '//') ||
                        str_contains($value, '..') ||
                        preg_match('/[\\\\\x00-\x20?#]/', $value)))
            ) {
                throw new \InvalidArgumentException('Use local generated route paths.');
            }
        }
        $middleware = [];
        foreach ($definition['middleware'] ?? [] as $class) {
            ApplicationFiles::applicationClass($app->basePath, $class);
            $instance = $app->container->get($class);
            if (!($instance instanceof Middleware)) {
                throw new \InvalidArgumentException(
                    'Generated route middleware must implement Middleware.'
                );
            }
            $middleware[] = $instance;
        }
        $api = ($definition['api'] ?? false) === true;
        if (!$api && !$app->container->has(View::class)) {
            return;
        }
        $base = $prefix . $path;
        if ($api) {
            $router->resourceApiPrefix($base);
        }
        if (isset($definition['admin'])) {
            $entry = \Corevia\Auth\AdminResources::metadata($definition['admin']);
            if (
                !$app->container->has(AuthService::class) ||
                !$app->container->has(\Corevia\Auth\AdminRepository::class)
            ) {
                throw new \LogicException(
                    'Install and enable the admin panel before mounting admin CRUD resources.'
                );
            }
            $middleware = [
                new ResourceMode($api, $base),
                new SessionMiddleware($app->container->get(AuthService::class)),
                new \Corevia\Auth\AdminResourceMiddleware($app, $entry),
                ...$middleware
            ];
        } else {
            $middleware = [new ResourceMode($api, $base), ...$middleware];
            if ($app->container->has(AuthService::class)) {
                $middleware[] = new SessionMiddleware($app->container->get(AuthService::class));
            } elseif (!$api) {
                $middleware[] = new Csrf(self::signingKey($app), getenv('APP_HTTPS') === 'true');
            }
        }
        if (!$api) {
            $middleware[] = new ResourceFlash(
                self::signingKey($app),
                getenv('APP_HTTPS') === 'true'
            );
        }
        $router->group(
            $prefix,
            static function (Router $routes) use ($app, $definition, $path, $owner, $api): void {
                $created = [];
                $controller = $definition['controller'] ?? null;
                if ($controller !== null) {
                    ApplicationFiles::applicationClass($app->basePath, $controller);
                }
                if ($definition['kind'] === 'resource') {
                    if (!is_string($controller)) {
                        throw new \InvalidArgumentException('Resource controller is required.');
                    }
                    if (
                        isset($definition['admin']) &&
                        (!is_subclass_of($controller, ResourceController::class) ||
                            $controller::MODEL !== ($definition['model'] ?? null))
                    ) {
                        throw new \LogicException(
                            'Admin CRUD requires a ResourceController bound to the declared generated model; preserve custom logic in its subclasses.'
                        );
                    }
                    if (is_subclass_of($controller, ResourceController::class)) {
                        $model = $controller::MODEL;
                        ApplicationFiles::applicationClass($app->basePath, $model);
                        if (
                            !is_subclass_of($model, \Corevia\Persistence\DataModel::class) ||
                            $model::FIELDS === []
                        ) {
                            throw new \LogicException(
                                'Resource routes require an existing DataModel with declared fields.'
                            );
                        }
                        \Corevia\Persistence\SchemaDefinition::migration(
                            'resource_preflight',
                            $model::TABLE,
                            $model::FIELDS,
                            'create',
                            $model::TIMESTAMPS
                        );
                    }
                    $name = $definition['name'];
                    $pairs = $api
                        ? [
                            ['GET', '', 'index'],
                            ['POST', '', 'store'],
                            ['GET', '/{id}', 'show'],
                            ['PUT', '/{id}', 'update'],
                            ['PATCH', '/{id}', 'update'],
                            ['DELETE', '/{id}', 'destroy']
                        ]
                        : [
                            ['GET', '', 'index'],
                            ['GET', '/create', 'create'],
                            ['POST', '', 'store'],
                            ['GET', '/{id}/edit', 'edit'],
                            ['GET', '/{id}', 'show'],
                            ['PUT', '/{id}', 'update'],
                            ['PATCH', '/{id}', 'update'],
                            ['DELETE', '/{id}', 'destroy']
                        ];
                    foreach ($pairs as [$method, $suffix, $action]) {
                        self::validateHandler([$controller, $action], $path . $suffix);
                        $route = $routes->add($method, $path . $suffix, [$controller, $action]);
                        if ($method !== 'PATCH') {
                            $route->name($name . '.' . $action);
                        }
                        if (str_contains($suffix, '{id}')) {
                            $route->where('id', '[1-9][0-9]*');
                        }
                        $created[] = [$route, $controller . '::' . $action];
                    }
                } elseif ($definition['kind'] === 'view') {
                    $route = $routes
                        ->view($path, $definition['view'], $definition['data'] ?? [])
                        ->name($definition['name']);
                    $created[] = [$route, 'view:' . $definition['view']];
                } else {
                    $action = $definition['action'] ?? '__invoke';
                    if (
                        !is_string($controller) ||
                        !is_string($action) ||
                        ($action !== '__invoke' &&
                            !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $action))
                    ) {
                        throw new \InvalidArgumentException('Declare a named controller action.');
                    }
                    $handler = [$controller, $action];
                    self::validateHandler($handler, $path);
                    $route = $routes
                        ->add($definition['method'] ?? 'GET', $path, $handler)
                        ->name($definition['name']);
                    $created[] = [$route, $controller . '::' . $action];
                }
                foreach ($created as [$route, $handler]) {
                    $route->owner = $owner;
                    $route->handlerName = $handler;
                    $route->api = $api;
                    $route->methodOverride = !$api;
                }
            },
            $middleware,
            $definition['name_prefix'] ?? ''
        );
    }

    public static function validateHandler(array $handler, string $path): void
    {
        $method = new \ReflectionMethod($handler[0], $handler[1]);
        if (!$method->isPublic()) {
            throw new \InvalidArgumentException('Route handler must be public.');
        }
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            if (
                $parameter->isOptional() ||
                ($type instanceof \ReflectionNamedType && !$type->isBuiltin())
            ) {
                continue;
            }
            if (!str_contains($path, '{' . $parameter->getName() . '}')) {
                throw new \InvalidArgumentException(
                    'Route parameter is missing for handler argument: ' . $parameter->getName()
                );
            }
        }
    }

    private static function signingKey(Corevia $app): string
    {
        $storage = getenv('COREVIA_STORAGE') ?: $app->basePath . '/storage';
        if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
            throw new \RuntimeException('Cannot create private web storage.');
        }
        $path = $storage . '/web-signing.secret';
        if (is_link($path) || is_link($storage)) {
            throw new \RuntimeException('Private storage must not be a symlink.');
        }
        $file = @fopen($path, 'x+b');
        if ($file !== false) {
            try {
                if (!chmod($path, 0600) || fwrite($file, bin2hex(random_bytes(32))) !== 64) {
                    throw new \RuntimeException('Cannot save web signing key.');
                }
            } finally {
                fclose($file);
            }
        }
        $key = trim((string) file_get_contents($path));
        return $key;
    }
}
