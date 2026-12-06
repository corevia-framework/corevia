<?php

declare(strict_types=1);

namespace CoreviaV402;

require dirname(__DIR__, 2) . '/autoload.php';

use Corevia\Core\Validator;
use Corevia\Http\View;
use Corevia\Http\RequestValidator;
use Corevia\Persistence\{DataModel, DataValidation, SchemaDefinition, SqlConnection};

function check(bool $value): void
{
    if (!$value) {
        throw new \RuntimeException('V402 data/view assertion failed.');
    }
}
function rejects(callable $work): void
{
    try {
        $work();
    } catch (\Throwable) {
        return;
    }
    throw new \RuntimeException('Expected rejection.');
}

final class Product extends DataModel
{
    public const TABLE = 'products';
    public const FIELDS = [
        'name' => ['type' => 'string', 'nullable' => false, 'unique' => false],
        'price' => ['type' => 'decimal(10,2)', 'nullable' => false, 'unique' => false],
        'active' => ['type' => 'boolean', 'nullable' => false, 'unique' => false],
        'note' => ['type' => 'text', 'nullable' => true, 'unique' => false]
    ];
}

$databaseAvailable =
    class_exists(\PDO::class) && in_array('sqlite', \PDO::getAvailableDrivers(), true);
if ($databaseAvailable) {
    $db = new SqlConnection(new \PDO('sqlite::memory:'));
    $schema = SchemaDefinition::parse('name:string,price:decimal(10,2),active:boolean,note:text?');
    foreach (
        SchemaDefinition::migration('001_products', 'products', $schema)['up']['sqlite']
        as $sql
    ) {
        $db->execute($sql);
    }
    $model = new Product($db);
    $one = $model->create([
        'name' => '<script>alert(1)</script>',
        'price' => '12.30',
        'active' => true
    ]);
    check(
        $one['id'] === 1 &&
            $one['price'] === '12.30' &&
            $one['active'] === true &&
            $one['note'] === null
    );
    check($model->paginate()['total'] === 1);
    check($model->update(1, ['name' => 'Changed'])['name'] === 'Changed');
    check($model->find(999) === null);
    rejects(fn() => $model->create(['name' => 'bad', 'price' => '123456789.00', 'active' => true]));
    rejects(fn() => $model->create(['name' => 'bad', 'price' => '1.00', 'active' => 'true']));
    rejects(
        fn() => $model->create([
            'name' => 'bad',
            'price' => '1.00',
            'active' => true,
            'admin' => true
        ])
    );
    rejects(fn() => $model->paginate(['sort' => 'name; DROP TABLE products']));
    rejects(fn() => $model->paginate(['per_page' => 101]));
    check($model->delete(1) && !$model->delete(1));
    $db->begin();
    $db->execute('INSERT INTO products (name,price,active) VALUES (?,?,?)', [
        'rollback',
        '1.00',
        true
    ]);
    $db->rollback();
    check($model->paginate()['total'] === 0);
    $db->transaction(function () use ($db): void {
        $db->execute('INSERT INTO products (name,price,active) VALUES (?,?,?)', [
            'outer',
            '1.00',
            true
        ]);
        try {
            $db->transaction(function () use ($db): void {
                $db->execute('INSERT INTO products (name,price,active) VALUES (?,?,?)', [
                    'inner',
                    '1.00',
                    true
                ]);
                throw new \RuntimeException('rollback inner');
            });
        } catch (\RuntimeException) {
        }
    });
    check($model->paginate()['total'] === 1);

    // SQLite ADD UNIQUE uses a separate index, with the reverse order preserved.
    $addition = SchemaDefinition::migration(
        '002_sku',
        'products',
        SchemaDefinition::parse('sku:string?:unique'),
        'add'
    );
    foreach ($addition['up']['sqlite'] as $sql) {
        $db->execute($sql);
    }
    $db->execute('UPDATE products SET sku=? WHERE id=?', ['one', 2]);
    check(!array_key_exists('sku', $model->find(2) ?? []));
    rejects(
        fn() => $db->execute('INSERT INTO products (name,price,active,sku) VALUES (?,?,?,?)', [
            'duplicate',
            '1.00',
            true,
            'one'
        ])
    );
    foreach ($addition['down']['sqlite'] as $sql) {
        $db->execute($sql);
    }
    check(
        Product::validate(['name' => 'Canonical', 'price' => '0001.2', 'active' => true])[
            'price'
        ] === '1.20'
    );
    check(
        Product::validate(['name' => 'Canonical', 'price' => '-0', 'active' => true])['price'] ===
            '0.00'
    );
    check(!array_key_exists('sku', $model->find(2) ?? []));

    final class TenantProduct extends DataModel
    {
        public const TABLE = 'tenant_products';
        public const FIELDS = [
            'tenant_id' => ['type' => 'string', 'nullable' => false],
            'owner_id' => ['type' => 'string', 'nullable' => false],
            'name' => ['type' => 'string', 'nullable' => false]
        ];
    }
    foreach (
        SchemaDefinition::migration('003_tenants', 'tenant_products', TenantProduct::FIELDS)['up'][
            'sqlite'
        ]
        as $sql
    ) {
        $db->execute($sql);
    }
    $active = true;
    $scopeA = new \Corevia\Core\TenantScope('tenant-a', 'actor', static function () use (
        &$active
    ): bool {
        return $active;
    });
    $scopeB = new \Corevia\Core\TenantScope('tenant-b', 'actor', static fn(): bool => true);
    $tenantModel = new TenantProduct($db);
    $a = $tenantModel->forTenant($scopeA)->scoped(['owner_id' => 'actor']);
    $b = $tenantModel->forTenant($scopeB)->scoped(['owner_id' => 'actor']);
    $recordA = $a->create(['name' => 'A']);
    $recordB = $b->create(['name' => 'B']);
    check($a->find($recordB['id']) === null && $b->find($recordA['id']) === null);
    rejects(fn() => $a->scoped(['tenant_id' => $scopeB->namespace('sql-records')]));
    rejects(fn() => $a->update($recordA['id'], ['tenant_id' => $scopeB->namespace('sql-records')]));
    $active = false;
    rejects(fn() => $a->find($recordA['id']));
    rejects(fn() => $a->create(['name' => 'Revoked']));
    rejects(fn() => $a->delete($recordA['id']));
}
$validator = new Validator();
check($validator->validate(['value' => null], ['value' => ['nullable', 'string']]) === []);
check($validator->validate(['value' => '2026-02-30'], ['value' => ['date']]) !== []);
check($validator->validate(['value' => '2026-02-28'], ['value' => ['date']]) === []);
check($validator->validate(['value' => 'a'], ['value' => ['enum' => ['a', 'b']]]) === []);
check($validator->validate(['value' => 5], ['value' => ['range' => [1, 4]]]) !== []);
$nested = (new RequestValidator())->validate(
    ['items' => [['email' => 'not email']]],
    ['items.*.email' => ['required', 'email']]
);
check(isset($nested['items.0.email']));

$root = dirname(__DIR__, 2) . '/storage/views-' . bin2hex(random_bytes(6));
mkdir($root, 0700, true);
mkdir($root . '/layouts');
file_put_contents(
    $root . '/layouts/root.php',
    '<title><?= $__layout->yield("title", "Default") ?></title><main><?= $__layout->yield("content") ?></main>'
);
file_put_contents(
    $root . '/layouts/middle.php',
    '<?php $__layout->extend("layouts.root"); ?><section><?= $__layout->yield("content") ?></section>'
);
file_put_contents(
    $root . '/page.php',
    '<?php $__layout->extend("layouts.middle"); $__layout->section("title", $title); ?><h1><?= $e($title) ?></h1>'
);
$view = new View($root);
$html = $view->render('page', ['title' => '<script>bad</script>']);
check(str_contains($html, '<section><h1>&lt;script&gt;bad&lt;/script&gt;</h1></section>'));
check(!str_contains($html, '<script>'));
file_put_contents($root . '/missing.php', '<?php $__layout->extend("layouts.absent"); ?>content');
rejects(fn() => $view->render('missing'));
file_put_contents($root . '/cycle.php', '<?php $__layout->extend("cycle"); ?>content');
rejects(fn() => $view->render('cycle'));
rejects(fn() => $view->render('../secret'));

$sections = dirname(__DIR__, 2) . '/storage/sections-' . bin2hex(random_bytes(6));
mkdir($sections, 0700, true);
try {
    file_put_contents($sections . '/root.php', '<main><?= $__layout->yield("content") ?></main>');
    file_put_contents(
        $sections . '/child.php',
        '<?php $__layout->extend("root"); $__layout->section("content", "<script>unsafe</script>"); ?>'
    );
    $rendered = (new View($sections))->render('child');
    check(str_contains($rendered, '&lt;script&gt;') && !str_contains($rendered, '<script>'));
} finally {
    foreach (glob($sections . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($sections);
}
echo $databaseAvailable
    ? "PASS V402 real data mapper lifecycle, typed fields, constraints, transactions, nested validation and escaped nested layouts\n"
    : "SKIP V402 SQL mapper (pdo_sqlite unavailable); PASS V402 validation and escaped nested layouts\n";
