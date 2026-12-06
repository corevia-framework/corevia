<?php

declare(strict_types=1);

namespace Corevia\Persistence;

/** A bounded, allowlisted application schema, not an ORM or arbitrary SQL parser. */
final class SchemaDefinition
{
    public static function identifier(string $name): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $name)) {
            throw new \InvalidArgumentException('Use a lowercase SQL identifier.');
        }
        return $name;
    }

    public static function parse(string $fields): array
    {
        $items = [];
        $item = '';
        $depth = 0;
        foreach (str_split($fields) as $character) {
            if ($character === '(') {
                $depth++;
            }
            if ($character === ')') {
                $depth--;
            }
            if ($depth < 0 || $depth > 1) {
                throw new \InvalidArgumentException('Unbalanced field declaration.');
            }
            if ($character === ',' && $depth === 0) {
                $items[] = $item;
                $item = '';
            } else {
                $item .= $character;
            }
        }
        if ($depth !== 0) {
            throw new \InvalidArgumentException('Unbalanced field declaration.');
        }
        if ($item !== '') {
            $items[] = $item;
        }
        if ($items === [] || count($items) > 64) {
            throw new \InvalidArgumentException('Declare 1..64 resource fields.');
        }
        $schema = [];
        foreach ($items as $item) {
            $parts = explode(':', trim($item));
            $name = self::identifier($parts[0] ?? '');
            if (
                isset($schema[$name]) ||
                in_array($name, ['id', 'created_at', 'updated_at', 'this'], true)
            ) {
                throw new \InvalidArgumentException('Duplicate or reserved field: ' . $name);
            }
            $type = $parts[1] ?? 'string';
            $nullable =
                str_ends_with($type, '?') || in_array('nullable', array_slice($parts, 2), true);
            $type = rtrim($type, '?');
            if (
                !in_array(
                    $type,
                    [
                        'string',
                        'text',
                        'integer',
                        'number',
                        'boolean',
                        'email',
                        'date',
                        'datetime',
                        'uuid',
                        'json'
                    ],
                    true
                ) &&
                !preg_match('/^decimal\(([1-9][0-9]?),([0-9]{1,2})\)$/D', $type, $matches)
            ) {
                throw new \InvalidArgumentException('Unsupported field type: ' . $type);
            }
            if (
                str_starts_with($type, 'decimal(') &&
                ((int) $matches[1] > 38 || (int) $matches[2] > (int) $matches[1])
            ) {
                throw new \InvalidArgumentException(
                    'Decimal precision must be 1..38 with scale <= precision.'
                );
            }
            if (array_diff(array_slice($parts, 2), ['nullable', 'unique'])) {
                throw new \InvalidArgumentException(
                    'Only nullable/unique field modifiers are supported.'
                );
            }
            $schema[$name] = [
                'type' => $type,
                'nullable' => $nullable,
                'unique' => in_array('unique', $parts, true)
            ];
        }
        return $schema;
    }

    private static function quote(string $name, string $driver): string
    {
        self::identifier($name);
        $quote = $driver === 'mysql' ? chr(96) : '"';
        return $quote . $name . $quote;
    }

    public static function column(string $name, array $field, string $driver): string
    {
        $type = $field['type'];
        $sql = match ($type) {
            'string', 'email', 'uuid' => 'VARCHAR(255)',
            'integer' => 'BIGINT',
            'number' => 'DOUBLE PRECISION',
            'boolean' => 'BOOLEAN',
            'date' => 'DATE',
            'datetime' => 'VARCHAR(32)',
            'json', 'text' => 'TEXT',
            default => str_starts_with($type, 'decimal(')
                ? ($driver === 'sqlite'
                    ? 'TEXT'
                    : strtoupper($type))
                : throw new \InvalidArgumentException('Unknown schema type.')
        };
        return self::quote($name, $driver) .
            ' ' .
            $sql .
            ($field['nullable'] ?? false ? '' : ' NOT NULL') .
            ($field['unique'] ?? false ? ' UNIQUE' : '');
    }

    public static function migration(
        string $id,
        string $table,
        array $schema,
        string $operation = 'create',
        bool $timestamps = false
    ): array {
        self::identifier($table);
        $up = [];
        $down = [];
        foreach (['sqlite', 'mysql', 'pgsql'] as $driver) {
            $quoted = self::quote($table, $driver);
            if ($operation === 'create') {
                $identity = match ($driver) {
                    'mysql' => 'BIGINT AUTO_INCREMENT PRIMARY KEY',
                    'pgsql' => 'BIGSERIAL PRIMARY KEY',
                    default => 'INTEGER PRIMARY KEY AUTOINCREMENT'
                };
                $columns = ['id ' . $identity];
                foreach ($schema as $name => $field) {
                    $columns[] = self::column($name, $field, $driver);
                }
                if ($timestamps) {
                    $columns[] = 'created_at VARCHAR(32) NOT NULL';
                    $columns[] = 'updated_at VARCHAR(32) NOT NULL';
                }
                $up[$driver] = [
                    'CREATE TABLE ' .
                    $quoted .
                    ' (' .
                    implode(', ', $columns) .
                    ')' .
                    ($driver === 'mysql' ? ' ENGINE=InnoDB' : '')
                ];
                $down[$driver] = ['DROP TABLE ' . $quoted];
            } elseif ($operation === 'add') {
                foreach ($schema as $name => $field) {
                    $column = $field;
                    if ($driver === 'sqlite' && ($field['unique'] ?? false)) {
                        $column['unique'] = false;
                    }
                    $up[$driver][] =
                        'ALTER TABLE ' .
                        $quoted .
                        ' ADD COLUMN ' .
                        self::column($name, $column, $driver);
                    $down[$driver][] =
                        'ALTER TABLE ' . $quoted . ' DROP COLUMN ' . self::quote($name, $driver);
                    if ($driver === 'sqlite' && ($field['unique'] ?? false)) {
                        $index = 'cv_u_' . substr(hash('sha256', $table . '.' . $name), 0, 32);
                        $up[$driver][] =
                            'CREATE UNIQUE INDEX ' .
                            self::quote($index, $driver) .
                            ' ON ' .
                            $quoted .
                            ' (' .
                            self::quote($name, $driver) .
                            ')';
                        $down[$driver][] = 'DROP INDEX ' . self::quote($index, $driver);
                    }
                }
                $down[$driver] = array_reverse($down[$driver]);
            } else {
                throw new \InvalidArgumentException('Migration operation must be create or add.');
            }
        }
        return ['id' => $id, 'up' => $up, 'down' => $down];
    }
}
