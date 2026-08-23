<?php

namespace App\Support;

use Carbon\Carbon;

final class BreakGlass
{
    private const SESSION_REASON = 'break_glass_reason';

    private const SESSION_EXPIRES_AT = 'break_glass_expires_at';

    private const DURATION_MINUTES = 30;

    public static function isActive(): bool
    {
        if (!app()->bound('session') || !session()->isStarted()) {
            return false;
        }

        $expiresAt = session(self::SESSION_EXPIRES_AT);

        return $expiresAt !== null && now()->lt(Carbon::parse($expiresAt));
    }

    public static function reason(): ?string
    {
        return self::isActive() ? session(self::SESSION_REASON) : null;
    }

    public static function activate(string $reason): void
    {
        session([
            self::SESSION_REASON     => $reason,
            self::SESSION_EXPIRES_AT => now()->addMinutes(self::DURATION_MINUTES)->toISOString(),
        ]);
    }

    public static function deactivate(): void
    {
        session()->forget([self::SESSION_REASON, self::SESSION_EXPIRES_AT]);
    }
}
