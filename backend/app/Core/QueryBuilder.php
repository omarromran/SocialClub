<?php

declare(strict_types=1);

namespace SocialClub\Core;

use PDO;
use PDOStatement;
use InvalidArgumentException;

final class QueryBuilder
{
    private array $wheres = [];
    private array $bindings = [];
    private array $orders = [];
    private ?int $limitValue = null;
    private int $parameterIndex = 0;

    public function __construct(private readonly PDO $db, private readonly string $table)
    {
        self::identifier($table);
    }

    public function where(string $column, string $operator, mixed $value): self
    {
        self::identifier($column);
        $operator = strtoupper(trim($operator));
        if (!in_array($operator, ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'IS', 'IS NOT'], true)) {
            throw new InvalidArgumentException('Unsupported query operator.');
        }

        if (in_array($operator, ['IS', 'IS NOT'], true) && $value === null) {
            $this->wheres[] = "$column $operator NULL";
            return $this;
        }

        $placeholder = $this->parameter($value);
        $this->wheres[] = "$column $operator $placeholder";
        return $this;
    }

    public function whereAny(array $conditions): self
    {
        $parts = [];
        foreach ($conditions as $column => $value) {
            self::identifier((string) $column);
            $parts[] = $column . ' = ' . $this->parameter($value);
        }
        if ($parts !== []) {
            $this->wheres[] = '(' . implode(' OR ', $parts) . ')';
        }
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        self::identifier($column);
        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Unsupported order direction.');
        }
        $this->orders[] = "$column $direction";
        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limitValue = max(1, $limit);
        return $this;
    }

    public function get(array $columns = ['*']): array
    {
        $statement = $this->execute('SELECT ' . $this->columns($columns) . ' FROM ' . $this->table);
        return $statement->fetchAll();
    }

    public function first(array $columns = ['*']): ?array
    {
        $this->limit(1);
        $row = $this->get($columns);
        return $row[0] ?? null;
    }

    public function count(): int
    {
        return (int) $this->execute('SELECT COUNT(*) FROM ' . $this->table)->fetchColumn();
    }

    public function insert(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Cannot insert an empty record.');
        }
        $columns = array_keys($values);
        foreach ($columns as $column) {
            self::identifier((string) $column);
        }
        $placeholders = array_map(fn (string $column): string => $this->parameter($values[$column]), $columns);
        $sql = 'INSERT INTO ' . $this->table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $this->execute($sql);
        return (int) $this->db->lastInsertId();
    }

    public function update(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Cannot update with an empty record.');
        }
        $assignments = [];
        foreach ($values as $column => $value) {
            self::identifier((string) $column);
            $assignments[] = $column . ' = ' . $this->parameter($value);
        }
        return $this->execute('UPDATE ' . $this->table . ' SET ' . implode(', ', $assignments))->rowCount();
    }

    public function delete(): int
    {
        return $this->execute('DELETE FROM ' . $this->table)->rowCount();
    }

    private function execute(string $sql): PDOStatement
    {
        if ($this->wheres !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $this->wheres);
        }
        if ($this->orders !== []) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orders);
        }
        if ($this->limitValue !== null) {
            $sql .= ' LIMIT ' . $this->limitValue;
        }

        $statement = $this->db->prepare($sql);
        $statement->execute($this->bindings);
        return $statement;
    }

    private function parameter(mixed $value): string
    {
        $name = ':orm_' . $this->parameterIndex++;
        $this->bindings[$name] = $value;
        return $name;
    }

    private function columns(array $columns): string
    {
        foreach ($columns as $column) {
            if ($column !== '*') {
                self::identifier((string) $column);
            }
        }
        return implode(', ', $columns);
    }

    private static function identifier(string $identifier): void
    {
        if ($identifier !== '*' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $identifier) !== 1) {
            throw new InvalidArgumentException('Unsafe SQL identifier.');
        }
    }
}
