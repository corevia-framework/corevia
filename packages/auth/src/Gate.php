<?php
declare(strict_types=1);
namespace Corevia\Auth;
final readonly class Gate
{
    private ?\Closure $roleResolver;
    public function __construct(
        private IdentityStore $store,
        private array $roles,
        ?callable $roleResolver = null
    ) {
        $this->roleResolver = $roleResolver === null ? null : \Closure::fromCallable($roleResolver);
    }
    private function roleMap(): array
    {
        return $this->roleResolver === null ? $this->roles : ($this->roleResolver)();
    }
    public function allows(
        AuthContext $context,
        string $ability,
        ?ResourceIdentity $resource = null,
        bool $owned = false
    ): bool {
        if ($context->user === null) {
            return false;
        }
        $state = $this->store->authority($context->user['id'], $context->digest, time());
        if ($state === null) {
            return false;
        }
        if ($owned && ($resource === null || $resource->owner !== $context->user['id'])) {
            return false;
        }
        $assigned =
            $resource?->tenant !== null
                ? $state['tenants'][$resource->tenant] ?? []
                : $state['roles'] ?? [];
        $roles = $this->roleMap();
        foreach ($assigned as $role) {
            if (in_array($ability, $roles[$role] ?? [], true)) {
                return true;
            }
        }
        return false;
    }
    /** Operator/policy API only; never expose role grants through a public account form. */
    public function assign(string $userId, array $roles, ?string $tenant = null): void
    {
        $available = $this->roleMap();
        foreach ($roles as $role) {
            if (!is_string($role) || !array_key_exists($role, $available)) {
                throw new \InvalidArgumentException('Unknown role.');
            }
        }
        if ($tenant !== null && !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $tenant)) {
            throw new \InvalidArgumentException('Invalid tenant identifier.');
        }
        $user =
            $this->store->userById($userId) ??
            throw new \InvalidArgumentException('Account not found.');
        $this->store->changeIdentity($userId, $user['auth_version'] ?? 0, static function (
            array &$row,
            array &$state
        ) use ($roles, $tenant): IdentityChange {
            if ($tenant === null) {
                $state['roles'] = array_values(array_unique($roles));
            } else {
                $state['tenants'][$tenant] = array_values(array_unique($roles));
            }
            return new IdentityChange(null, true);
        });
    }
}
