<?php

namespace Modules\RulesEngine\Support;

class RuleVersionNumber
{
    public static function parse(string $version): array
    {
        $parts = explode('.', ltrim($version, 'vV'));

        return [
            (int) ($parts[0] ?? 0),
            (int) ($parts[1] ?? 0),
        ];
    }

    public static function format(int $major, int $minor): string
    {
        return "v{$major}.{$minor}";
    }
}
