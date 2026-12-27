<?php

namespace App\Modules\Users\Services;

use App\Modules\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SessionControl
{
    public static function open(User $user): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::connection(config('session.connection'))->table(config('session.table'))
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    public static function end(User $user, ?string $except = null): void
    {
        $user->newQuery()->toBase()->where('id', $user->id)->update(['remember_token' => $token = Str::random(60)]);
        $user->setRememberToken($token);
        $user->syncOriginalAttribute($user->getRememberTokenName());

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)
                ->when($except, fn ($sessions) => $sessions->where('id', '!=', $except))
                ->delete();
        }
    }
}
