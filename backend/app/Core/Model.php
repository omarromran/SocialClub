<?php

declare(strict_types=1);

namespace SocialClub\Core;

use PDO;

require_once __DIR__ . '/QueryBuilder.php';

abstract class Model
{
    protected static string $table;

    public static function query(): QueryBuilder
    {
        return new QueryBuilder(self::connection(), static::$table);
    }

    public static function find(int $id): ?array
    {
        return static::query()->where('id', '=', $id)->first();
    }

    public static function create(array $values): int
    {
        return static::query()->insert($values);
    }

    protected static function connection(): PDO
    {
        require_once dirname(__DIR__, 2) . '/config/db.php';
        return \getDB();
    }
}
