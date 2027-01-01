<?php

namespace App\Modules\Access\Support;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Users\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class Blocks
{
    public const SCRIPTED_CLIENT = 'auth.blocked_client';

    public const RATE_LIMITED = 'auth.rate_limited';

    public const IP_CHANGED = 'auth.ip_changed';

    public const CROSS_SITE = 'auth.cross_site_blocked';

    public static function record(Request $request, string $action, array $details = [], ?User $user = null): void
    {
        $key = 'access-block:'.hash('sha256', implode('|', [$action, $request->ip(), $user?->id, $details['limit'] ?? '']));
        if (! Cache::add($key, true, now()->addMinutes((int) config('protection.block_log_minutes', 10)))) {
            return;
        }

        AccessEvent::record(null, $action, $user, $user ? null : 'Address '.$request->ip(), $details + ['path' => '/'.ltrim($request->path(), '/')]);
    }

    public static function throttled(string $limit): Closure
    {
        return function (Request $request, array $headers) use ($limit): JsonResponse {
            $user = $request->user();
            self::record($request, self::RATE_LIMITED, ['limit' => $limit], $user instanceof User ? $user : null);

            return response()->json(['message' => 'Too many requests. Try again shortly.'], 429, $headers);
        };
    }
}
