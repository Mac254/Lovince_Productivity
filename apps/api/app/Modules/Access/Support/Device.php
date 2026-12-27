<?php

namespace App\Modules\Access\Support;

final class Device
{
    private const BROWSERS = ['Edg' => 'Edge', 'OPR|Opera' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox|FxiOS' => 'Firefox', 'Chrome|CriOS|Chromium' => 'Chrome', 'Safari' => 'Safari', 'curl' => 'curl'];

    private const SYSTEMS = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS X|Macintosh' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'];

    public static function name(?string $agent): string
    {
        $browser = self::first(self::BROWSERS, (string) $agent);
        $system = self::first(self::SYSTEMS, (string) $agent);

        return match (true) {
            $browser !== null && $system !== null => "{$browser} on {$system}",
            default => $browser ?? $system ?? 'Unknown device',
        };
    }

    private static function first(array $names, string $agent): ?string
    {
        foreach ($names as $pattern => $name) {
            if (preg_match("/{$pattern}/", $agent)) {
                return $name;
            }
        }

        return null;
    }
}
