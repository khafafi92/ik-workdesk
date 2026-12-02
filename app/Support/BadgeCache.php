<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

class BadgeCache
{
    public static function remember(string $bucket, int $userId, callable $callback, int $ttlSeconds = 30): ?string
    {
        $version = (int) Cache::get("nav_badge.version.{$bucket}", 1);

        return Cache::remember(
            "nav_badge.{$bucket}.v{$version}.u{$userId}",
            now()->addSeconds($ttlSeconds),
            $callback,
        );
    }

    public static function bump(string $bucket): void
    {
        $key = "nav_badge.version.{$bucket}";
        $next = ((int) Cache::get($key, 1)) + 1;

        Cache::put($key, $next, now()->addDay());
    }
}
