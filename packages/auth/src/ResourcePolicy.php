<?php

declare(strict_types=1);

namespace Corevia\Auth;

use Corevia\Auth\{AuthContext, AuthService, Gate, ResourceIdentity};
use Corevia\Http\Request;
use Corevia\Core\{Corevia, TenantScope};

class ResourcePolicy
{
    public function __construct(protected readonly Corevia $app) {}

    public function allows(Request $request, string $operation, ?array $record = null): bool
    {
        $context = $request->attributes['auth'] ?? null;
        $tenant = $request->attributes['tenant_scope'] ?? null;
        if ($tenant !== null) {
            if (!($tenant instanceof TenantScope)) {
                return false;
            }
            try {
                $tenant->check();
            } catch (\RuntimeException) {
                return false;
            }
        }
        if ($context instanceof AuthContext && $context->user !== null) {
            if (!$this->app->container->has(Gate::class)) {
                return false;
            }
            $identity = new ResourceIdentity(
                $tenant?->tenant,
                isset($record['owner_id']) ? (string) $record['owner_id'] : null
            );
            if (isset($request->attributes['admin_resource'])) {
                $action =
                    $operation === 'read'
                        ? 'view'
                        : $request->attributes['admin_resource_action'] ?? '';
                if (
                    $operation !== 'read' &&
                    !in_array($action, ['create', 'update', 'delete'], true)
                ) {
                    return false;
                }
                return $this->app->container
                    ->get(AdminResources::class)
                    ->allows(
                        $request,
                        $request->attributes['admin_resource'],
                        $action,
                        $identity,
                        isset($record['owner_id'])
                    );
            }
            return $this->app->container
                ->get(Gate::class)
                ->allows(
                    $context,
                    $operation === 'read' ? 'resources.read' : 'resources.write',
                    $identity,
                    isset($record['owner_id'])
                );
        }
        if ($this->app->container->has(AuthService::class)) {
            return false;
        }
        // A fresh, explicit local-development app works before auth installation.
        // Production and non-loopback callers must use an existing auth/policy boundary.
        return (getenv('APP_ENV') ?: 'development') !== 'production' &&
            in_array($request->attributes['client_ip'] ?? '', ['127.0.0.1', '::1'], true);
    }
}
