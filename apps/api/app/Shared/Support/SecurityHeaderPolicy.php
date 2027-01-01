<?php

namespace App\Shared\Support;

use Illuminate\Support\Str;

final class SecurityHeaderPolicy
{
    private const ALLOWED_FEATURES = ['fullscreen', 'clipboard-write'];

    private const BLOCKED_FEATURES = [
        'accelerometer', 'autoplay', 'bluetooth', 'browsing-topics', 'camera', 'display-capture',
        'encrypted-media', 'geolocation', 'gyroscope', 'hid', 'idle-detection', 'magnetometer',
        'microphone', 'midi', 'payment', 'picture-in-picture', 'publickey-credentials-get',
        'screen-wake-lock', 'serial', 'usb', 'xr-spatial-tracking',
    ];

    private const REQUIRED_DIRECTIVES = [
        'default-src' => "'self'",
        'script-src' => "'self'",
        'object-src' => "'none'",
        'frame-ancestors' => "'none'",
        'base-uri' => "'self'",
        'form-action' => "'self'",
    ];

    public static function fixed(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'X-XSS-Protection' => '0',
            'X-Permitted-Cross-Domain-Policies' => 'none',
            'X-DNS-Prefetch-Control' => 'off',
            'Referrer-Policy' => 'same-origin',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Origin-Agent-Cluster' => '?1',
            'Permissions-Policy' => self::permissions(),
        ];
    }

    public static function permissions(): string
    {
        return collect(self::ALLOWED_FEATURES)->map(fn (string $feature) => "{$feature}=(self)")
            ->merge(collect(self::BLOCKED_FEATURES)->map(fn (string $feature) => "{$feature}=()"))
            ->implode(', ');
    }

    public static function contentSecurityPolicy(string $socketOrigin = ''): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'".$socketOrigin,
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    public static function hsts(): string
    {
        return 'max-age=31536000; includeSubDomains';
    }

    public static function audit(array $headers, bool $api, bool $secure): array
    {
        $headers = collect($headers)->mapWithKeys(fn ($value, $name) => [strtolower($name) => (array) $value]);
        $one = fn (string $name) => $headers->get(strtolower($name))[0] ?? null;
        $findings = [];
        $check = function (string $header, bool $ok, string $detail) use (&$findings): void {
            $findings[] = ['header' => $header, 'ok' => $ok, 'detail' => $detail];
        };

        foreach (self::fixed() as $name => $expected) {
            $actual = $one($name);
            $check($name, $actual === $expected, $actual === null ? 'missing' : ($actual === $expected ? $actual : "is {$actual}, expected {$expected}"));
        }

        $policy = $one('Content-Security-Policy');
        $directives = collect(explode(';', (string) $policy))->map(fn ($part) => trim($part))->filter()
            ->mapWithKeys(fn (string $part) => [Str::before($part, ' ') => Str::after($part, ' ')]);
        foreach (self::REQUIRED_DIRECTIVES as $directive => $source) {
            $value = $directives->get($directive);
            $check("CSP {$directive}", $value !== null && Str::contains($value, $source), $value === null ? 'missing' : $value);
        }
        $scripts = (string) $directives->get('script-src', $directives->get('default-src', ''));
        $check('CSP script-src is strict', ! Str::contains($scripts, ["'unsafe-inline'", "'unsafe-eval'", '*', 'data:', 'http:']), $scripts ?: 'missing');

        $check('X-Powered-By', $one('X-Powered-By') === null, $one('X-Powered-By') ?? 'absent');
        $server = $one('Server');
        $check('Server', $server === null || preg_match('/\d/', $server) !== 1, $server ?? 'absent');

        if ($secure) {
            $maxAge = (int) Str::match('/max-age=(\d+)/', (string) $one('Strict-Transport-Security'));
            $check('Strict-Transport-Security', $maxAge >= 31536000, $one('Strict-Transport-Security') ?? 'missing');
        }

        if ($api) {
            $cache = (string) $one('Cache-Control');
            $check('Cache-Control', Str::contains($cache, 'no-store'), $cache ?: 'missing');
        }

        foreach ($headers->get('set-cookie', []) as $cookie) {
            $name = Str::before($cookie, '=');
            $flags = strtolower($cookie);
            $check("Cookie {$name} SameSite", Str::contains($flags, 'samesite=lax') || Str::contains($flags, 'samesite=strict'), Str::match('/samesite=\w+/i', $cookie) ?: 'missing');
            if ($name !== 'XSRF-TOKEN') {
                $check("Cookie {$name} HttpOnly", Str::contains($flags, 'httponly'), Str::contains($flags, 'httponly') ? 'set' : 'missing');
            }
            if ($secure) {
                $check("Cookie {$name} Secure", Str::contains($flags, '; secure'), Str::contains($flags, '; secure') ? 'set' : 'missing');
            }
        }

        return $findings;
    }
}
