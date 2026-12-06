<?php

declare(strict_types=1);

namespace Corevia\Auth;

use Corevia\Persistence\{DataValidation, SqlConnection};

/** Admin-owned metadata. Credentials remain exclusively in the existing IdentityStore. */
class AdminRepository
{
    public const PERMISSIONS = [
        'admin.dashboard',
        'admin.profile',
        'admin.users.read',
        'admin.users.write',
        'admin.roles.read',
        'admin.roles.write',
        'admin.settings.read',
        'admin.settings.write',
        'admin.audit.read',
        'resources.read',
        'resources.write'
    ];

    private array $resourcePermissions = [];
    public function __construct(public readonly SqlConnection $db) {}
    public function registerResourcePermissions(array $permissions): void
    {
        foreach ($permissions as $permission) {
            if (
                !is_string($permission) ||
                !preg_match(
                    '/^admin[.]resources[.][a-z][a-z0-9_.-]*[.](view|create|update|delete)$/D',
                    $permission
                )
            ) {
                throw new \InvalidArgumentException('Invalid admin resource permission.');
            }
        }
        $this->resourcePermissions = array_values(array_unique($permissions));
    }
    public function permissions(): array
    {
        return [...self::PERMISSIONS, ...$this->resourcePermissions];
    }

    public static function schema(string $driver = 'sqlite'): array
    {
        $sql = [
            'CREATE TABLE IF NOT EXISTS cv_admin_mutex (id INTEGER PRIMARY KEY, version INTEGER NOT NULL)',
            'CREATE TABLE IF NOT EXISTS cv_admin_users (id VARCHAR(32) PRIMARY KEY, name VARCHAR(320) NOT NULL, email VARCHAR(254) NOT NULL UNIQUE, active INTEGER NOT NULL, roles TEXT NOT NULL)',
            'CREATE TABLE IF NOT EXISTS cv_admin_roles (name VARCHAR(64) PRIMARY KEY, permissions TEXT NOT NULL)',
            'CREATE TABLE IF NOT EXISTS cv_admin_settings (id INTEGER PRIMARY KEY, payload TEXT NOT NULL)',
            'CREATE TABLE IF NOT EXISTS cv_admin_audit (id VARCHAR(32) PRIMARY KEY, actor VARCHAR(32) NOT NULL, action VARCHAR(80) NOT NULL, target VARCHAR(128) NOT NULL, created BIGINT NOT NULL)'
        ];
        if (!in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new \InvalidArgumentException('Unsupported admin SQL driver.');
        }
        return $driver === 'mysql'
            ? array_map(
                static fn($statement) => $statement .
                    ' ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin',
                $sql
            )
            : $sql;
    }

    /** Idempotent initial rows, invoked only by the CLI installer after migrations. */
    public function initialize(): void
    {
        if ($this->db->table('cv_admin_mutex')->where('id', 1)->first() === null) {
            $this->db->table('cv_admin_mutex')->insert(['id' => 1, 'version' => 0]);
        }
        if ($this->db->table('cv_admin_roles')->where('name', 'superadmin')->first() === null) {
            $this->db->table('cv_admin_roles')->insert([
                'name' => 'superadmin',
                'permissions' => json_encode(self::PERMISSIONS, JSON_THROW_ON_ERROR)
            ]);
        }
        if ($this->db->table('cv_admin_settings')->where('id', 1)->first() === null) {
            $this->db->table('cv_admin_settings')->insert([
                'id' => 1,
                'payload' => json_encode(
                    [
                        'app_name' => 'Corevia Admin',
                        'theme' => 'teal',
                        'layout' => 'sidebar',
                        'primary' => '#0f766e',
                        'secondary' => '#263238',
                        'timezone' => 'UTC',
                        'contact_email' => '',
                        'seo_description' => '',
                        'sender_name' => '',
                        'sender_email' => '',
                        'logo' => null
                    ],
                    JSON_THROW_ON_ERROR
                )
            ]);
        }
    }

    /** Metadata is atomic. External identity stores participate through their own contracts. */
    public function locked(callable $work): mixed
    {
        return $this->db->transaction(function () use ($work): mixed {
            $this->db->execute(
                'UPDATE cv_admin_mutex SET version=CASE WHEN version=0 THEN 1 ELSE 0 END WHERE id=1'
            );
            return $work();
        });
    }

    public function roles(): array
    {
        $roles = [];
        foreach ($this->db->table('cv_admin_roles')->orderBy('name')->get() as $row) {
            $roles[$row['name']] = json_decode($row['permissions'], true, 32, JSON_THROW_ON_ERROR);
        }
        if (isset($roles['superadmin'])) {
            $roles['superadmin'] = array_values(
                array_unique([...$roles['superadmin'], ...$this->resourcePermissions])
            );
        }
        return $roles;
    }

    public function member(string $id): ?array
    {
        $row = $this->db->table('cv_admin_users')->where('id', $id)->first();
        if ($row !== null) {
            $row['active'] = (bool) $row['active'];
            $row['roles'] = json_decode($row['roles'], true, 32, JSON_THROW_ON_ERROR);
        }
        return $row;
    }

    public function saveMember(array $user, array $roles, bool $active = true): void
    {
        if (!array_is_list($roles) || array_diff($roles, array_keys($this->roles()))) {
            throw new DataValidation(['roles' => ['unknown_role']]);
        }
        $values = [
            'name' => $user['name'],
            'email' => $user['email'],
            'active' => (int) $active,
            'roles' => json_encode(array_values(array_unique($roles)), JSON_THROW_ON_ERROR)
        ];
        if ($this->member($user['id']) === null) {
            $this->db->table('cv_admin_users')->insert(['id' => $user['id'], ...$values]);
        } else {
            $this->db->table('cv_admin_users')->where('id', $user['id'])->update($values);
        }
    }

    public function protect(
        string $actor,
        string $target,
        array $roles,
        bool $active,
        bool $delete = false
    ): void {
        $before =
            $this->member($target) ?? throw new AuthFailure('NOT_FOUND', 'User not found.', 404);
        if ($actor === $target && ($delete || !$active || $roles !== $before['roles'])) {
            throw new AuthFailure(
                'SELF_LOCKOUT',
                'Use another administrator to change your own authority.',
                409
            );
        }
        if (
            $before['active'] &&
            in_array('superadmin', $before['roles'], true) &&
            ($delete || !$active || !in_array('superadmin', $roles, true))
        ) {
            $count = 0;
            foreach ($this->db->table('cv_admin_users')->where('active', 1)->get() as $row) {
                if (
                    in_array(
                        'superadmin',
                        json_decode($row['roles'], true, 32, JSON_THROW_ON_ERROR),
                        true
                    )
                ) {
                    $count++;
                }
            }
            if ($count <= 1) {
                throw new AuthFailure(
                    'LAST_ADMIN',
                    'The last active super administrator must remain.',
                    409
                );
            }
        }
    }

    public function users(array $query): array
    {
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
        $size = filter_var($query['per_page'] ?? 20, FILTER_VALIDATE_INT);
        $q = $query['q'] ?? '';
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
            throw new DataValidation(['query' => ['invalid']]);
        }
        $builder = $this->db->table('cv_admin_users');
        if ($q !== '') {
            $builder = $builder->where('email', '%' . $q . '%', 'LIKE');
        }
        $result = $builder->orderBy('email')->orderBy('id')->paginate($page, $size);
        foreach ($result['data'] as &$row) {
            $row['roles'] = json_decode($row['roles'], true, 32, JSON_THROW_ON_ERROR);
            $row['active'] = (bool) $row['active'];
        }
        return $result;
    }

    public function counts(): array
    {
        return [
            'users' => $this->db->table('cv_admin_users')->count(),
            'active_users' => $this->db->table('cv_admin_users')->where('active', 1)->count(),
            'roles' => $this->db->table('cv_admin_roles')->count(),
            'audit_events' => $this->db->table('cv_admin_audit')->count()
        ];
    }

    public function role(string $name, array $permissions, bool $delete = false): void
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $name) || $name === 'superadmin') {
            throw new DataValidation(['name' => ['reserved_or_invalid']]);
        }
        if (
            !array_is_list($permissions) ||
            count(array_filter($permissions, 'is_string')) !== count($permissions) ||
            array_diff($permissions, $this->permissions())
        ) {
            throw new DataValidation(['permissions' => ['unknown_permission']]);
        }
        foreach ($this->db->table('cv_admin_users')->get() as $row) {
            if (
                $delete &&
                in_array($name, json_decode($row['roles'], true, 32, JSON_THROW_ON_ERROR), true)
            ) {
                throw new AuthFailure(
                    'ROLE_IN_USE',
                    'Remove role assignments before deleting this role.',
                    409
                );
            }
        }
        $query = $this->db->table('cv_admin_roles')->where('name', $name);
        if ($delete) {
            if ($query->delete() !== 1) {
                throw new AuthFailure('NOT_FOUND', 'Role not found.', 404);
            }
            return;
        }
        $value = [
            'permissions' => json_encode(
                array_values(array_unique($permissions)),
                JSON_THROW_ON_ERROR
            )
        ];
        if ($query->first() === null) {
            $this->db->table('cv_admin_roles')->insert(['name' => $name, ...$value]);
        } else {
            $query->update($value);
        }
    }

    public function settings(): array
    {
        return json_decode(
            $this->db->table('cv_admin_settings')->where('id', 1)->first()['payload'],
            true,
            32,
            JSON_THROW_ON_ERROR
        );
    }

    public function saveSettings(array $input): void
    {
        $allowed = [
            'app_name',
            'theme',
            'layout',
            'primary',
            'secondary',
            'timezone',
            'contact_email',
            'seo_description',
            'sender_name',
            'sender_email'
        ];
        if (array_diff(array_keys($input), $allowed)) {
            throw new DataValidation(['settings' => ['not_writable']]);
        }
        $before = $this->settings();
        $settings = array_replace($before, $input);
        if (!in_array($settings['theme'], AdminThemes::names(), true)) {
            throw new DataValidation(['theme' => ['invalid']]);
        }
        if (isset($input['theme']) && $input['theme'] !== $before['theme']) {
            $palette = AdminThemes::palette($input['theme']);
            foreach (['primary', 'secondary'] as $color) {
                if (!array_key_exists($color, $input)) {
                    $settings[$color] = $palette[$color];
                }
            }
        }
        foreach ($allowed as $key) {
            if (
                !is_string($settings[$key]) ||
                preg_match('//u', $settings[$key]) !== 1 ||
                strlen($settings[$key]) >
                    ($key === 'seo_description'
                        ? 500
                        : (in_array($key, ['contact_email', 'sender_email'], true)
                            ? 254
                            : 100)) ||
                preg_match('/[\x00-\x1f\x7f]/', $settings[$key])
            ) {
                throw new DataValidation([$key => ['invalid']]);
            }
        }
        if (
            trim($settings['app_name']) === '' ||
            !in_array($settings['theme'], AdminThemes::names(), true) ||
            !in_array($settings['layout'], ['sidebar', 'topnav'], true) ||
            !preg_match('/^#[a-fA-F0-9]{6}$/D', $settings['primary']) ||
            !preg_match('/^#[a-fA-F0-9]{6}$/D', $settings['secondary']) ||
            !in_array($settings['timezone'], \DateTimeZone::listIdentifiers(), true) ||
            ($settings['contact_email'] !== '' &&
                !filter_var($settings['contact_email'], FILTER_VALIDATE_EMAIL)) ||
            ($settings['sender_email'] !== '' &&
                !filter_var($settings['sender_email'], FILTER_VALIDATE_EMAIL))
        ) {
            throw new DataValidation(['settings' => ['invalid']]);
        }
        $this->db
            ->table('cv_admin_settings')
            ->where('id', 1)
            ->update(['payload' => json_encode($settings, JSON_THROW_ON_ERROR)]);
    }

    public function audit(string $actor, string $action, string $target): void
    {
        // Explicit metadata only. Never record request bodies, tokens, passwords or SMTP secrets.
        $this->db->table('cv_admin_audit')->insert([
            'id' => bin2hex(random_bytes(16)),
            'actor' => $actor,
            'action' => $action,
            'target' => $target,
            'created' => time()
        ]);
    }

    public function events(array $query): array
    {
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1 || $page > 50000) {
            throw new DataValidation(['page' => ['invalid']]);
        }
        return $this->db
            ->table('cv_admin_audit')
            ->orderBy('created', 'desc')
            ->orderBy('id')
            ->paginate($page, 20);
    }
}
