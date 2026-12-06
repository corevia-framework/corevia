<?php
declare(strict_types=1);
namespace Corevia\Auth;
use Corevia\Core\Corevia;
use Corevia\Http\{Middleware, Request, Response, ApiResponse};

final readonly class AdminResourceMiddleware implements Middleware
{
    public function __construct(private Corevia $app, private array $entry) {}
    public function process(Request $request, callable $next): Response
    {
        $base = $request->attributes['resource_base'];
        $api = $request->attributes['resource_api'];
        $suffix = substr($request->path, strlen($base));
        $action = match ($request->method) {
            'GET', 'HEAD' => $suffix === '/create'
                ? 'create'
                : (str_ends_with($suffix, '/edit')
                    ? 'update'
                    : 'view'),
            'POST' => 'create',
            'PUT', 'PATCH' => 'update',
            'DELETE' => 'delete',
            default => 'view'
        };
        $catalog = $this->app->container->get(AdminResources::class);
        $request = $request
            ->withAttribute('admin_resource', $this->entry)
            ->withAttribute('admin_resource_action', $action);
        if (!$catalog->allows($request, $this->entry, $action)) {
            $auth = $request->attributes['auth'] ?? null;
            if (!$api && $auth?->user === null) {
                return Response::redirect('/admin/login');
            }
            if ($api) {
                return ApiResponse::error(
                    'FORBIDDEN',
                    'This administrator resource operation is not authorized.',
                    403
                );
            }
            return $this->app->container
                ->get(AdminPanel::class)
                ->resourcePage(
                    $request,
                    'Access denied',
                    '<p role="alert">You do not have permission to use this resource.</p>',
                    403
                );
        }
        return $next($request);
    }
}
