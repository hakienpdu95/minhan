<?php

namespace Modules\Organization\Support;

final class MembershipWriteGuard
{
    private static int $depth = 0;

    public static function runUnguarded(callable $callback): mixed
    {
        static::$depth++;

        try {
            return $callback();
        } finally {
            static::$depth--;
        }
    }

    public static function isActive(): bool
    {
        return static::$depth > 0;
    }
}
