<?php

declare(strict_types=1);

namespace Corevia\Persistence;

use Corevia\Core\Validator;

/** Small typed data mapper built on RecordRepository/Query, with explicit writable fields. */
abstract class DataModel
{
    public const TABLE = '';
    public const FIELDS = [];
    public const TIMESTAMPS = false;
    public const PER_PAGE = 20;
    public const MAX_PER_PAGE = 100;

    private RecordRepository $records;
    private array $scope = [];
    private ?\Corevia\Core\TenantScope $tenant = null;

    public function forTenant(\Corevia\Core\TenantScope $tenant): static
    {
        if (!isset(static::FIELDS['tenant_id'])) {
            throw new \LogicException('Declare tenant_id before applying tenant authority.');
        }
        $copy = $this->scoped([...$this->scope, 'tenant_id' => $tenant->namespace('sql-records')]);
        $copy->tenant = $tenant;
        return $copy;
    }

    private function checkAuthority(): void
    {
        if (
            $this->tenant !== null &&
            ($this->scope['tenant_id'] ?? null) !== $this->tenant->namespace('sql-records')
        ) {
            throw new \DomainException('Tenant authority constraints were changed.');
        }
    }

    public function __construct(protected readonly SqlConnection $connection)
    {
        SchemaDefinition::identifier(static::TABLE);
        foreach (array_keys(static::FIELDS) as $field) {
            SchemaDefinition::identifier($field);
        }
        $writable = [
            ...array_keys(static::FIELDS),
            ...static::TIMESTAMPS ? ['created_at', 'updated_at'] : []
        ];
        $this->records = new RecordRepository($connection, static::TABLE, $writable);
    }

    /** Server-supplied authority constraints; never pass untrusted request values here. */
    public function scoped(array $where): static
    {
        foreach ($where as $field => $value) {
            if (array_key_exists($field, $this->scope) && $this->scope[$field] !== $value) {
                throw new \DomainException('Existing authority constraints cannot be replaced.');
            }
            if (!array_key_exists($field, static::FIELDS) || !is_scalar($value)) {
                throw new \InvalidArgumentException('Invalid model authority scope.');
            }
        }
        $copy = clone $this;
        $copy->scope = [...$this->scope, ...$where];
        return $copy;
    }

    private function query(): Query
    {
        $this->checkAuthority();
        $query = $this->records->query();
        foreach ($this->scope as $field => $value) {
            $query = $query->where($field, $value);
        }
        return $query;
    }

    public static function rules(bool $partial = false): array
    {
        $rules = [];
        foreach (static::FIELDS as $name => $field) {
            $type = $field['type'];
            $checks = $field['nullable'] ?? false ? ['nullable'] : ($partial ? [] : ['required']);
            $checks[] = match ($type) {
                'integer', 'boolean' => $type,
                'number' => 'number',
                'json' => 'array',
                'date' => 'date',
                default => 'string'
            };
            if ($type === 'email') {
                $checks[] = 'email';
            }
            if (in_array($type, ['string', 'email', 'uuid'], true)) {
                $checks['max'] = 255;
            }
            if ($type === 'text') {
                $checks['max'] = 65536;
            }
            if ($type === 'uuid') {
                $checks[] = static fn(mixed $value): bool => is_string($value) &&
                    preg_match(
                        '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD',
                        $value
                    ) === 1;
            }
            if ($type === 'datetime') {
                $checks[] = static function (mixed $value): bool {
                    if (
                        !is_string($value) ||
                        !preg_match(
                            '/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}(?:Z|[+-]\\d{2}:\\d{2})$/D',
                            $value
                        )
                    ) {
                        return false;
                    }
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:sP', $value);
                    $errors = \DateTimeImmutable::getLastErrors();
                    return $date !== false &&
                        ($errors === false ||
                            ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
                };
            }
            if ($type === 'number') {
                $checks[] = static fn(mixed $value): bool => (is_int($value) || is_float($value)) &&
                    is_finite((float) $value);
            }
            if (preg_match('/^decimal\((\d+),(\d+)\)$/D', $type, $match)) {
                $precision = (int) $match[1];
                $scale = (int) $match[2];
                $checks[] = static function (mixed $value) use ($precision, $scale): bool {
                    if (
                        !is_string($value) ||
                        !preg_match('/^-?([0-9]+)(?:\.([0-9]+))?$/D', $value, $parts)
                    ) {
                        return false;
                    }
                    return strlen(ltrim($parts[1], '0')) <= $precision - $scale &&
                        strlen($parts[2] ?? '') <= $scale;
                };
            }
            $rules[$name] = $checks;
        }
        return $rules;
    }

    public static function validate(array $input, bool $partial = false, bool $form = false): array
    {
        $unknown = array_diff(array_keys($input), array_keys(static::FIELDS));
        if ($unknown) {
            throw new DataValidation(array_fill_keys($unknown, ['not_writable']));
        }
        foreach (static::FIELDS as $name => $field) {
            if (!array_key_exists($name, $input)) {
                if (!$partial && ($field['nullable'] ?? false)) {
                    $input[$name] = null;
                } elseif ($form && !$partial && $field['type'] === 'boolean') {
                    $input[$name] = false;
                }
                continue;
            }
            if ($form) {
                if ($input[$name] === '' && ($field['nullable'] ?? false)) {
                    $input[$name] = null;
                } elseif (
                    $field['type'] === 'integer' &&
                    is_string($input[$name]) &&
                    preg_match('/^-?[0-9]+$/D', $input[$name])
                ) {
                    $value = filter_var($input[$name], FILTER_VALIDATE_INT);
                    if ($value !== false) {
                        $input[$name] = $value;
                    }
                } elseif (
                    $field['type'] === 'number' &&
                    is_string($input[$name]) &&
                    is_numeric($input[$name])
                ) {
                    $input[$name] = (float) $input[$name];
                } elseif (
                    $field['type'] === 'boolean' &&
                    in_array($input[$name], ['1', '0', 'on', 'true', 'false'], true)
                ) {
                    $input[$name] = in_array($input[$name], ['1', 'on', 'true'], true);
                } elseif ($field['type'] === 'json' && is_string($input[$name])) {
                    try {
                        $input[$name] = json_decode($input[$name], true, 32, JSON_THROW_ON_ERROR);
                    } catch (\JsonException) {
                    }
                }
            }
        }
        $rules = static::rules($partial);
        $errors = (new Validator())->validate($input, $rules);
        if ($errors) {
            throw new DataValidation($errors);
        }
        foreach (static::FIELDS as $name => $field) {
            if (
                !isset($input[$name]) ||
                !preg_match('/^decimal\\((\\d+),(\\d+)\\)$/D', $field['type'], $digits)
            ) {
                continue;
            }
            $value = $input[$name];
            $negative = str_starts_with($value, '-');
            $value = ltrim($value, '-');
            [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
            $integer = ltrim($integer, '0') ?: '0';
            $scale = (int) $digits[2];
            $fraction = str_pad($fraction, $scale, '0');
            $zero = trim($integer . $fraction, '0') === '';
            $input[$name] =
                ($negative && !$zero ? '-' : '') . $integer . ($scale > 0 ? '.' . $fraction : '');
        }
        return $input;
    }

    private function persist(array $values): array
    {
        foreach ($values as $name => $value) {
            if ($value !== null && (static::FIELDS[$name]['type'] ?? '') === 'json') {
                $values[$name] = json_encode($value, JSON_THROW_ON_ERROR);
            }
        }
        return $values;
    }

    private function hydrate(array $row): array
    {
        $row = array_intersect_key(
            $row,
            array_fill_keys(
                [
                    'id',
                    ...array_keys(static::FIELDS),
                    ...static::TIMESTAMPS ? ['created_at', 'updated_at'] : []
                ],
                true
            )
        );
        $row['id'] = (int) $row['id'];
        foreach (static::FIELDS as $name => $field) {
            if (!array_key_exists($name, $row) || $row[$name] === null) {
                continue;
            }
            $row[$name] = match ($field['type']) {
                'integer' => (int) $row[$name],
                'number' => (float) $row[$name],
                'boolean' => in_array($row[$name], [true, 1, '1', 't', 'true'], true),
                'json' => json_decode($row[$name], true, 32, JSON_THROW_ON_ERROR),
                default => (string) $row[$name]
            };
        }
        return $row;
    }

    public function find(int $id): ?array
    {
        $row = $this->query()->where('id', $id)->first();
        return $row === null ? null : $this->hydrate($row);
    }

    public function create(array $values): array
    {
        $this->checkAuthority();
        foreach ($this->scope as $field => $value) {
            if (array_key_exists($field, $values) && $values[$field] !== $value) {
                throw new \DomainException('Authority scope cannot be changed.');
            }
            $values[$field] = $value;
        }
        $values = $this->persist(static::validate($values));
        if (static::TIMESTAMPS) {
            $values['created_at'] = $values['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
        }
        return $this->connection->transaction(function () use ($values): array {
            if ($this->connection->driver() === 'pgsql') {
                $columns = implode(
                    ',',
                    array_map($this->connection->quoteIdentifier(...), array_keys($values))
                );
                $row = $this->connection->select(
                    'INSERT INTO ' .
                        $this->connection->quoteIdentifier(static::TABLE) .
                        ' (' .
                        $columns .
                        ') VALUES (' .
                        implode(',', array_fill(0, count($values), '?')) .
                        ') RETURNING *',
                    array_values($values)
                )[0];
                return $this->hydrate($row);
            }
            $this->records->insert($values);
            return $this->find((int) $this->connection->pdo()->lastInsertId()) ??
                throw new \RuntimeException('Inserted record is unavailable.');
        });
    }

    public function update(int $id, array $values): ?array
    {
        $this->checkAuthority();
        $values = static::validate($values, true);
        foreach ($this->scope as $field => $value) {
            if (array_key_exists($field, $values) && $values[$field] !== $value) {
                throw new \DomainException('Authority scope cannot be changed.');
            }
        }
        if ($values === []) {
            throw new DataValidation(['body' => ['empty']]);
        }
        if (static::TIMESTAMPS) {
            $values['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
        }
        return $this->connection->transaction(function () use ($id, $values): ?array {
            if ($this->find($id) === null) {
                return null;
            }
            $this->query()->where('id', $id)->update($this->persist($values));
            return $this->find($id);
        });
    }

    public function delete(int $id): bool
    {
        return $this->query()->where('id', $id)->delete() === 1;
    }

    public function paginate(array $options = []): array
    {
        $page = filter_var($options['page'] ?? 1, FILTER_VALIDATE_INT);
        $size = filter_var($options['per_page'] ?? static::PER_PAGE, FILTER_VALIDATE_INT);
        if (
            $page === false ||
            $size === false ||
            $page < 1 ||
            ($page - 1) * $size > 1000000 ||
            $size < 1 ||
            $size > static::MAX_PER_PAGE
        ) {
            throw new DataValidation(['pagination' => ['bounds']]);
        }
        $sort = $options['sort'] ?? 'id';
        $direction = $options['direction'] ?? 'asc';
        if (
            !is_string($sort) ||
            !in_array($sort, ['id', ...array_keys(static::FIELDS)], true) ||
            !is_string($direction) ||
            !in_array(strtolower($direction), ['asc', 'desc'], true)
        ) {
            throw new DataValidation(['sort' => ['not_allowed']]);
        }
        $query = $this->query();
        $filters = $options['filter'] ?? [];
        if (!is_array($filters) || count($filters) > 64) {
            throw new DataValidation(['filter' => ['invalid']]);
        }
        foreach ($filters as $field => $value) {
            if (!array_key_exists($field, static::FIELDS) || !is_scalar($value)) {
                throw new DataValidation(['filter' => ['not_allowed']]);
            }
            $query = $query->where($field, $value);
        }
        if (($options['q'] ?? '') !== '') {
            if (!is_string($options['q']) || strlen($options['q']) > 255) {
                throw new DataValidation(['q' => ['invalid']]);
            }
            $field = array_key_first(
                array_filter(
                    static::FIELDS,
                    static fn(array $f): bool => in_array(
                        $f['type'],
                        ['string', 'text', 'email'],
                        true
                    )
                )
            );
            if ($field === null) {
                throw new DataValidation(['q' => ['not_supported']]);
            }
            $query = $query->where($field, '%' . $options['q'] . '%', 'LIKE');
        }
        $query = $query->orderBy($sort, $direction);
        if ($sort !== 'id') {
            $query = $query->orderBy('id', $direction);
        }
        $result = $query->paginate($page, $size);
        $result['data'] = array_map($this->hydrate(...), $result['data']);
        return $result;
    }
}
