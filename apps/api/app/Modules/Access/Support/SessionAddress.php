<?php

namespace App\Modules\Access\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

final class SessionAddress
{
    public const KEY = 'access.ip';

    private const LOOPBACK = ['127.0.0.0/8', '::1', '::ffff:127.0.0.0/104'];

    public static function of(Request $request): string
    {
        $ip = (string) $request->ip();

        return IpUtils::checkIp($ip, self::LOOPBACK) ? 'loopback' : $ip;
    }

    public static function bind(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::KEY, self::of($request));
        }
    }
}
