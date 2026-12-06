<?php
declare(strict_types=1);
namespace Corevia\Auth;

/** Privileged local administration using the same identity/version/metadata contracts as HTTP. */
final readonly class AdminAccounts
{
    public function __construct(
        private IdentityStore $identities,
        private AdminRepository $data,
        private Gate $gate
    ) {
        if (!($identities instanceof IdentityDirectory)) {
            throw new \LogicException('Admin user commands require an IdentityDirectory adapter.');
        }
    }
    private function find(string $email, bool $requireMember = true): array
    {
        $email = self::email($email);
        $user =
            $this->identities->findUser($email) ??
            throw new \OutOfBoundsException(
                'Account not found. Run admin:user:list to inspect existing accounts.'
            );
        if ($requireMember && $this->data->member($user['id']) === null) {
            throw new \LogicException(
                'This account is not an admin member. Use its existing application account-management policy.'
            );
        }
        return $user;
    }
    public static function email(string $email): string
    {
        return IdentityRules::email($email);
    }
    private function publicUser(array $user): array
    {
        $state = $this->identities->state('user:' . $user['id']);
        $member = $this->data->member($user['id']);
        return [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'active' =>
                ($member['active'] ?? true) &&
                !($state['disabled'] ?? false) &&
                !isset($state['lifecycle_deletion']),
            'roles' => $member['roles'] ?? [],
            'admin_member' => $member !== null,
            'mfa_enabled' => isset($state['mfa']['secret']),
            'deletion_pending' => isset($state['lifecycle_deletion'])
        ];
    }
    public function status(string $email): array
    {
        return $this->publicUser($this->find($email, false));
    }
    public function listing(array $options): array
    {
        $page = filter_var($options['page'] ?? 1, FILTER_VALIDATE_INT);
        $size = filter_var($options['per-page'] ?? 20, FILTER_VALIDATE_INT);
        $q = $options['search'] ?? '';
        if (
            $page === false ||
            $size === false ||
            $page < 1 ||
            $size < 1 ||
            $size > 100 ||
            ($page - 1) * $size > 1000000 ||
            !is_string($q) ||
            strlen($q) > 200
        ) {
            throw new \InvalidArgumentException(
                'Use --page=1.. and --per-page=1..100 with a bounded --search value.'
            );
        }
        // Directory adapters paginate actual identities, including identities predating admin installation.
        $result = $this->identities->directory($page, $size, $q);
        $result['data'] = array_map($this->publicUser(...), $result['data']);
        return $result;
    }
    public function create(array $input, array $roles): array
    {
        if (
            array_diff(array_keys($input), [
                'name',
                'email',
                'password',
                'password_confirmation'
            ]) ||
            !is_string($input['name'] ?? null) ||
            trim($input['name']) === '' ||
            strlen($input['name']) > 320 ||
            preg_match('//u', $input['name']) !== 1 ||
            preg_match('/[\x00-\x1f\x7f]/', $input['name']) ||
            !is_string($input['email'] ?? null)
        ) {
            throw new \InvalidArgumentException(
                'Private input requires a valid display name, email and password.'
            );
        }
        $email = self::email($input['email']);
        $hash = AuthService::passwordHash(
            $input['password'] ?? null,
            $input['password_confirmation'] ?? ($input['password'] ?? null)
        );
        if (
            $roles === [] ||
            !array_is_list($roles) ||
            count(array_filter($roles, 'is_string')) !== count($roles) ||
            array_diff($roles, array_keys($this->data->roles()))
        ) {
            throw new \InvalidArgumentException(
                'Choose existing admin roles explicitly with --roles=role[,role].'
            );
        }
        return $this->data->locked(function () use ($input, $email, $hash, $roles): array {
            if ($this->identities->findUser($email) !== null) {
                throw new \LogicException(
                    'This email is already registered. Existing credentials are never overwritten; use admin:user:status or reset-password.'
                );
            }
            $user =
                $this->identities->createUser($email, trim($input['name']), $hash) ??
                throw new \LogicException('An account with this email already exists.');
            $this->gate->assign($user['id'], $roles);
            $this->data->saveMember($user, $roles, true);
            $this->data->audit('cli', 'users.create', $user['id']);
            return $this->publicUser($user);
        });
    }
    public function resetPassword(string $email, array $input): array
    {
        if (array_diff(array_keys($input), ['password', 'password_confirmation'])) {
            throw new \InvalidArgumentException(
                'Password reset private input contains unsupported fields.'
            );
        }
        $hash = AuthService::passwordHash(
            $input['password'] ?? null,
            $input['password_confirmation'] ?? ($input['password'] ?? null)
        );
        return $this->data->locked(function () use ($email, $hash): array {
            $user = $this->find($email);
            $this->identities->changeIdentity($user['id'], $user['auth_version'], static function (
                array &$row,
                array &$state
            ) use ($hash): IdentityChange {
                if (isset($state['lifecycle_deletion'])) {
                    throw new \LogicException(
                        'A deletion-pending account cannot be recovered outside its lifecycle policy.'
                    );
                }
                $row['password_hash'] = $hash;
                return new IdentityChange(null, true);
            });
            $this->data->audit('cli', 'users.password_reset', $user['id']);
            return [
                'updated' => true,
                'sessions_revoked' => true,
                'email' => $user['email'],
                'mfa_preserved' => true,
                'access_state_preserved' => true
            ];
        });
    }
    public function unlock(string $email): array
    {
        return $this->data->locked(function () use ($email): array {
            $user = $this->find($email);
            $member = $this->data->member($user['id']);
            $change = $this->identities->changeIdentity(
                $user['id'],
                $user['auth_version'],
                static function (array &$row, array &$state): IdentityChange {
                    if (isset($state['lifecycle_deletion'])) {
                        throw new \LogicException(
                            'A deletion-pending account cannot be unlocked outside its lifecycle policy.'
                        );
                    }
                    $state['disabled'] = false;
                    return new IdentityChange(null, true);
                }
            );
            $this->data->saveMember($change['user'], $member['roles'], true);
            $cleared = $this->identities instanceof LoginRecoveryStore;
            if ($cleared) {
                $this->identities->resetLoginAttempts($user['email']);
            }
            $this->data->audit('cli', 'users.unlock', $user['id']);
            return [
                'unlocked' => true,
                'email' => $user['email'],
                'sessions_revoked' => true,
                'email_throttle_cleared' => $cleared,
                'ip_limits_preserved' => true,
                'mfa_preserved' => true
            ];
        });
    }
}
