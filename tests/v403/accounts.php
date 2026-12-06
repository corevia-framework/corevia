<?php
declare(strict_types=1);
namespace CoreviaV403Accounts;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Auth\{
    AdminAccounts,
    AdminRepository,
    AuthService,
    Gate,
    IdentityChange,
    JsonAuthStore,
    SqlAuthStore
};
use Corevia\Persistence\SqlConnection;
$count = 0;
function check(bool $ok): void
{
    global $count;
    if (!$ok) {
        throw new \RuntimeException('V403 account regression failed.');
    }
    $count++;
}
function rejects(callable $fn): void
{
    try {
        $fn();
    } catch (\Throwable) {
        check(true);
        return;
    }
    throw new \RuntimeException('Expected account rejection.');
}
if (!class_exists(\PDO::class) || !in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
    echo "SKIP V403 account service tests: pdo_sqlite unavailable\n";
    exit(0);
}
$base = dirname(__DIR__, 2) . '/storage/v403-accounts-' . bin2hex(random_bytes(6));
mkdir($base, 0700, true);
foreach (['json', 'sqlite'] as $kind) {
    $db = new SqlConnection(new \PDO('sqlite::memory:'));
    foreach (AdminRepository::schema() as $sql) {
        $db->execute($sql);
    }
    $data = new AdminRepository($db);
    $data->initialize();
    $store =
        $kind === 'json'
            ? new JsonAuthStore($base . '/auth.json')
            : new SqlAuthStore(new SqlConnection(new \PDO('sqlite::memory:')));
    if ($store instanceof SqlAuthStore) {
        $store->migrate();
    }
    $accounts = new AdminAccounts($store, $data, new Gate($store, $data->roles()));
    $password = 'Local-fixture-403-only!';
    $newPassword = 'New-local-fixture-403-only!';
    $created = $accounts->create(
        ['name' => 'Administrator', 'email' => 'ADMIN@example.test', 'password' => $password],
        ['superadmin']
    );
    check(
        $created['email'] === 'admin@example.test' && $created['active'] && $created['admin_member']
    );
    $user = $store->findUser('admin@example.test');
    check(
        password_verify($password, $user['password_hash']) &&
            password_get_info($user['password_hash'])['options']['cost'] === 12
    );
    rejects(
        fn() => $accounts->create(
            ['name' => 'Duplicate', 'email' => 'admin@example.test', 'password' => $password],
            ['superadmin']
        )
    );
    rejects(
        fn() => $accounts->create(
            ['name' => "\x01bad", 'email' => 'new@example.test', 'password' => $password],
            ['superadmin']
        )
    );
    rejects(
        fn() => $accounts->create(
            ['name' => 'Bad', 'email' => 'bad', 'password' => $password],
            ['superadmin']
        )
    );
    rejects(
        fn() => $accounts->create(
            ['name' => 'Bad role', 'email' => 'new@example.test', 'password' => $password],
            ['missing']
        )
    );
    rejects(fn() => $accounts->resetPassword('admin@example.test', ['password' => 'short']));
    rejects(
        fn() => $accounts->resetPassword('admin@example.test', [
            'password' => $newPassword,
            'password_confirmation' => $password
        ])
    );
    $before = $store->userById($user['id']);
    $store->changeIdentity($before['id'], $before['auth_version'], static function (
        array &$row,
        array &$state
    ): IdentityChange {
        $state['mfa'] = ['secret' => 'PRIVATE_MFA_MATERIAL'];
        return new IdentityChange(null, true);
    });
    $before = $store->userById($user['id']);
    $digest = hash('sha256', 'PRIVATE_TEST_SESSION');
    $store->saveSession(
        $digest,
        [
            'user_id' => $user['id'],
            'user_version' => $before['auth_version'],
            'csrf' => str_repeat('a', 64),
            'mfa_verified' => true,
            'expires' => time() + 600
        ],
        time()
    );
    check($store->session($digest, time()) !== null);
    $reset = $accounts->resetPassword('admin@example.test', ['password' => $newPassword]);
    check($reset['sessions_revoked'] && $store->session($digest, time()) === null);
    $fresh = $store->userById($user['id']);
    check(
        password_verify($newPassword, $fresh['password_hash']) &&
            !password_verify($password, $fresh['password_hash'])
    );
    check(
        $fresh['auth_version'] > $before['auth_version'] &&
            $accounts->status('admin@example.test')['roles'] === ['superadmin']
    );
    $store->changeIdentity($fresh['id'], $fresh['auth_version'], static function (
        array &$row,
        array &$state
    ): IdentityChange {
        $state['disabled'] = true;
        return new IdentityChange(null, true);
    });
    $data->saveMember($fresh, ['superadmin'], false);
    check(!$accounts->status('admin@example.test')['active']);
    $emailKey = hash('sha256', 'login|email|admin@example.test');
    $ipKey = hash('sha256', 'login|ip|127.0.0.1');
    check($store->consume([[$emailKey, 1, 900], [$ipKey, 1, 900]], time()));
    check(!$store->consume([[$emailKey, 1, 900]], time()));
    $unlock = $accounts->unlock('admin@example.test');
    check($unlock['email_throttle_cleared'] && $unlock['ip_limits_preserved']);
    check(
        $store->consume([[$emailKey, 1, 900]], time()) &&
            !$store->consume([[$ipKey, 1, 900]], time())
    );
    check(
        $accounts->status('admin@example.test')['active'] &&
            $accounts->status('admin@example.test')['mfa_enabled']
    );
    $wire = json_encode($accounts->listing([]));
    check(
        !str_contains($wire, 'PRIVATE_MFA_MATERIAL') &&
            !str_contains($wire, $password) &&
            !str_contains($wire, $newPassword) &&
            !str_contains($wire, 'password_hash')
    );
    $fresh = $store->userById($user['id']);
    $store->changeIdentity($fresh['id'], $fresh['auth_version'], static function (
        array &$row,
        array &$state
    ): IdentityChange {
        $state['lifecycle_deletion'] = ['state' => 'pending'];
        return new IdentityChange(null, true);
    });
    rejects(fn() => $accounts->unlock('admin@example.test'));
    rejects(fn() => $accounts->resetPassword('admin@example.test', ['password' => $newPassword]));
    rejects(fn() => $accounts->listing(['per-page' => '101']));
    rejects(fn() => $accounts->status('missing@example.test'));
}
echo json_encode([
    'passed' => true,
    'checks' => $count,
    'stores' => ['json', 'sqlite'],
    'secrets_redacted' => true
]) . "\n";
