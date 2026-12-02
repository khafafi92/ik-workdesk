<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

class RequestMemo
{
    private static ?int $requestId = null;

    /** @var array<string, mixed> */
    private static array $items = [];

    /**
     * Memoize a value for the lifetime of the current HTTP request instance.
     */
    public static function remember(string $key, callable $callback): mixed
    {
        if (! app()->bound('request')) {
            return $callback();
        }

        $currentRequestId = spl_object_id(app('request'));

        if (self::$requestId !== $currentRequestId) {
            self::$requestId = $currentRequestId;
            self::$items = [];
        }

        if (array_key_exists($key, self::$items)) {
            return self::$items[$key];
        }

        return self::$items[$key] = $callback();
    }

    public static function hasTable(string $table): bool
    {
        return self::remember("schema.table.{$table}", static fn (): bool => Schema::hasTable($table));
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return self::remember("schema.column.{$table}.{$column}", static fn (): bool => Schema::hasColumn($table, $column));
    }
}
