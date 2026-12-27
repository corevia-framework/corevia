<?php
declare(strict_types=1);
namespace CoreviaV404Data;
require dirname(__DIR__, 2) . '/autoload.php';
require dirname(__DIR__) . '/support/Services.php';
use Corevia\Persistence\{DataModel, DataValidation, SchemaDefinition, SqlConnection};
use CoreviaTests\Services;
final class TypedRecord extends DataModel
{
    public const TABLE = 'cv404_typed_records';
    public const FIELDS = [
        'reference' => ['type' => 'string', 'unique' => true],
        'notes' => ['type' => 'text', 'nullable' => true],
        'amount' => ['type' => 'decimal(18,4)'],
        'active' => ['type' => 'boolean'],
        'quantity' => ['type' => 'integer'],
        'email' => ['type' => 'email'],
        'day' => ['type' => 'date'],
        'occurred' => ['type' => 'datetime'],
        'uuid' => ['type' => 'uuid'],
        'metadata' => ['type' => 'json'],
        'revision' => ['type' => 'integer']
    ];
}
$checks = 0;
function check(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) {
        throw new \RuntimeException($message);
    }
    $checks++;
}
function contract(SqlConnection $db): void
{
    $created = false;
    try {
        foreach (
            SchemaDefinition::migration('001_typed', TypedRecord::TABLE, TypedRecord::FIELDS)['up'][
                $db->driver()
            ]
            as $statement
        ) {
            $db->execute($statement);
        }
        $created = true;
        $model = new TypedRecord($db);
        $input = [
            'reference' => 'fixture',
            'notes' => null,
            'amount' => '12345678901234.1200',
            'active' => false,
            'quantity' => 12,
            'email' => 'fixture@example.test',
            'day' => '2024-02-29',
            'occurred' => '2024-02-29T12:30:00Z',
            'uuid' => '550e8400-e29b-41d4-a716-446655440000',
            'metadata' => ['nested' => ['ok' => true]],
            'revision' => 0
        ];
        $row = $model->create($input);
        foreach ($input as $key => $value) {
            check($row[$key] === $value, 'Typed roundtrip failed: ' . $key);
        }
        try {
            $model->create($input);
            check(false, 'Duplicate unique reference accepted.');
        } catch (\PDOException) {
            check($model->paginate()['total'] === 1, 'Failed insert changed existing data.');
        }
        try {
            $db->transaction(function () use ($model, $input): void {
                $model->create([...$input, 'reference' => 'rolled-back']);
                throw new \RuntimeException('fixture rollback');
            });
        } catch (\RuntimeException) {
        }
        check($model->paginate()['total'] === 1, 'Transaction rollback lost.');
        foreach (
            [
                'amount' => 12.34,
                'active' => 'yes',
                'quantity' => [],
                'email' => 'bad',
                'day' => '2024-02-30',
                'occurred' => '2024-02-30T12:00:00Z',
                'uuid' => 'bad',
                'metadata' => '{bad}'
            ]
            as $field => $invalid
        ) {
            try {
                $model->update($row['id'], [$field => $invalid]);
                check(false, 'Invalid field accepted: ' . $field);
            } catch (DataValidation) {
                check(
                    $model->find($row['id'])[$field] === $input[$field],
                    'Invalid update mutated data.'
                );
            }
        }
        try {
            $model->update($row['id'], ['undeclared' => 'value']);
            check(false, 'Mass assignment accepted.');
        } catch (DataValidation) {
            check(true, '');
        }
        // Opt-in CAS uses the existing prepared Query API, with no mandatory schema change.
        $query = $db->table(TypedRecord::TABLE)->where('id', $row['id'])->where('revision', 0);
        check(
            $query->update(['revision' => 1, 'notes' => 'first editor']) === 1,
            'Initial optimistic write failed.'
        );
        check(
            $query->update(['revision' => 1, 'notes' => 'stale editor']) === 0,
            'Stale optimistic write accepted.'
        );
        check(
            $model->find($row['id'])['notes'] === 'first editor',
            'Stale editor overwrote a record.'
        );
        foreach (
            [['page' => 0], ['per_page' => -1], ['sort' => 'name; DROP TABLE x']]
            as $options
        ) {
            try {
                $model->paginate($options);
                check(false, 'Unsafe pagination accepted.');
            } catch (DataValidation) {
                check(true, '');
            }
        }
        check(
            $model->find(0) === null && !$model->delete(0),
            'Invalid resource id changed records.'
        );
        check(
            $model->delete($row['id']) && !$model->delete($row['id']),
            'Delete result is inconsistent.'
        );
        check($model->paginate()['data'] === [], 'Empty pagination failed.');
        echo 'PASS ',
            $db->driver(),
            ' ',
            $db->pdo()->getAttribute(\PDO::ATTR_SERVER_VERSION),
            " typed CRUD/precision/constraints/rollback/CAS/pagination\n";
    } finally {
        if ($created) {
            $db->execute('DROP TABLE ' . $db->quoteIdentifier(TypedRecord::TABLE));
        }
    }
}
if (class_exists(\PDO::class) && in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
    contract(new SqlConnection(new \PDO('sqlite::memory:')));
} else {
    echo "SKIP SQLite data: pdo_sqlite unavailable\n";
}
if (getenv('COREVIA_DB_TESTS') === '1') {
    foreach (Services::drivers() as $driver) {
        contract(SqlConnection::connect(Services::sql($driver)));
    }
}
echo json_encode(
    ['passed' => true, 'checks' => $checks, 'real_services' => getenv('COREVIA_DB_TESTS') === '1'],
    JSON_THROW_ON_ERROR
),
    PHP_EOL;
