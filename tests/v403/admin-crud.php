<?php
declare(strict_types=1);
namespace CoreviaAdminCrudTests;
require dirname(__DIR__, 2) . '/autoload.php';
use Corevia\Auth\{
    AdminResources,
    AdminResourceMiddleware,
    AdminRepository,
    AuthService,
    AuthStore,
    IdentityStore,
    Gate,
    JsonAuthStore,
    ResourcePolicy
};
use Corevia\Core\Corevia;
use Corevia\Http\{Request, Response};
use Corevia\Persistence\SqlConnection;
$count = 0;
function check(bool $ok): void
{
    global $count;
    if (!$ok) {
        throw new \RuntimeException('Admin CRUD boundary regression failed.');
    }
    $count++;
}
function rejects(callable $fn): void
{
    try {
        $fn();
    } catch (\InvalidArgumentException | \LogicException) {
        check(true);
        return;
    }
    throw new \RuntimeException('Expected rejection.');
}
$entry = [
    'key' => 'finance.documents',
    'path' => 'documents',
    'label' => '<img src=x>',
    'icon' => 'file',
    'order' => -2,
    'group' => 'Finance <private>'
];
check(AdminResources::metadata($entry) === $entry);
foreach (
    [
        ['path' => '../users'],
        ['path' => 'users'],
        ['path' => 'api'],
        ['path' => 'a/b'],
        ['key' => 'bad key'],
        ['icon' => '<svg>'],
        ['order' => '2'],
        ['order' => 1001],
        ['group' => "a\nb"],
        ['label' => ''],
        ['unexpected' => 'field']
    ]
    as $bad
) {
    rejects(fn() => AdminResources::metadata(array_replace($entry, $bad)));
}
check(AdminResources::permission($entry, 'delete') === 'admin.resources.finance.documents.delete');
rejects(fn() => AdminResources::permission($entry, 'write'));
if (!class_exists(\PDO::class) || !in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
    echo "SKIP admin CRUD authority tests: pdo_sqlite unavailable\n";
    exit(0);
}
$base = dirname(__DIR__, 2) . '/storage/admin-crud-unit-' . bin2hex(random_bytes(6));
mkdir($base, 0700, true);
$db = new SqlConnection(new \PDO('sqlite::memory:'));
foreach (AdminRepository::schema() as $sql) {
    $db->execute($sql);
}
$data = new AdminRepository($db);
$data->initialize();
$permissions = array_map(static fn($action) => AdminResources::permission($entry, $action), [
    'view',
    'create',
    'update',
    'delete'
]);
$data->registerResourcePermissions($permissions);
check(
    array_diff($permissions, $data->permissions()) === [] &&
        array_diff($permissions, $data->roles()['superadmin']) === []
);
$data->role('reader', [$permissions[0]]);
$data->role('legacy_writer', ['resources.write']);
$store = new JsonAuthStore($base . '/identity.json');
$password = 'Private-boundary-fixture-403!';
$user = $store->createUser(
    'reader@example.test',
    'Boundary tester',
    AuthService::passwordHash($password, $password)
);
$gate = new Gate($store, $data->roles(), static fn() => $data->roles());
$gate->assign($user['id'], ['superadmin']);
$data->saveMember($user, ['superadmin']);
$auth = new AuthService($store, 'http://127.0.0.1:8081', false);
$signIn = static function () use ($auth, $password) {
    $anonymous = $auth->open(
        new Request('GET', '/admin/login', attributes: ['client_ip' => '127.0.0.1'])
    );
    return $auth->login(
        new Request(
            'POST',
            '/admin/login',
            [
                'origin' => $auth->origin,
                'content-type' => 'application/json',
                'x-csrf-token' => $anonymous->csrf
            ],
            json_encode(['email' => 'reader@example.test', 'password' => $password]),
            attributes: ['client_ip' => '127.0.0.1']
        ),
        $anonymous
    );
};
$context = $signIn();
$app = Corevia::create($base);
$app->boot();
foreach (
    [
        AdminRepository::class => $data,
        IdentityStore::class => $store,
        AuthStore::class => $store,
        AuthService::class => $auth,
        Gate::class => $gate
    ]
    as $class => $instance
) {
    $app->container->set($class, $instance);
}
$catalog = new AdminResources($app, [$entry['key'] => $entry]);
$app->container->set(AdminResources::class, $catalog);
$request = (new Request(
    'GET',
    '/admin/api/documents',
    attributes: [
        'auth' => $context,
        'resource_api' => true,
        'resource_base' => '/admin/api/documents'
    ]
))
    ->withAttribute('admin_resource', $entry)
    ->withAttribute('admin_resource_action', 'view');
check($catalog->allows($request, $entry, 'view'));
$menu = $catalog->menu($request);
check(
    str_contains($menu, '&lt;img') &&
        !str_contains($menu, '<img') &&
        str_contains($menu, 'Finance &lt;private&gt;')
);
$html = '<div class="admin-nav-links"><a href="/admin">Dashboard</a></div>';
$decorated = AdminResources::injectMenu($html, $menu);
check(substr_count($decorated, 'data-admin-resource-menu') === 1);
check(AdminResources::injectMenu($decorated, $menu) === $decorated);
$policy = new ResourcePolicy($app);
check($policy->allows($request, 'read', ['owner_id' => $user['id']]));
check(!$policy->allows($request, 'read', ['owner_id' => 'another-user']));
check(!$policy->allows($request, 'write', ['owner_id' => $user['id']]));
$middleware = new AdminResourceMiddleware($app, $entry);
$response = $middleware->process(
    $request,
    static fn($r) => Response::html($r->attributes['admin_resource_action'])
);
check($response->body === 'view');
$data->saveMember($user, ['superadmin'], false);
check(!$catalog->allows($request, $entry, 'view'));
$data->saveMember($user, ['superadmin'], true);
$data->db->table('cv_admin_users')->where('id', $user['id'])->delete();
check(!$catalog->allows($request, $entry, 'view'));
$data->saveMember($user, ['superadmin']);
$gate->assign($user['id'], ['reader']);
$data->saveMember($user, ['reader']);
$context = $signIn();
$request = $request->withAttribute('auth', $context);
check($catalog->allows($request, $entry, 'view') && !$catalog->allows($request, $entry, 'create'));
foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
    $write = new Request(
        $method,
        $request->path,
        $request->headers,
        '',
        attributes: $request->attributes
    );
    check($middleware->process($write, static fn() => Response::html('bypass'))->status === 403);
}
$gate->assign($user['id'], ['legacy_writer']);
$data->saveMember($user, ['legacy_writer']);
$context = $signIn();
$request = $request->withAttribute('auth', $context);
check(!$catalog->allows($request, $entry, 'create') && $catalog->menu($request) === '');
$app->shutdown();
echo json_encode([
    'passed' => true,
    'checks' => $count,
    'scope' =>
        'admin resource metadata, scoped permissions, membership, ownership, safe menus and independent write guards'
]) . "\n";
