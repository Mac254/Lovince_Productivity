<?php

namespace App\Modules\Access\Models;

use App\Modules\Access\Support\Device;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

#[Unguarded]
class AccessEvent extends Model
{
    public const UPDATED_AT = null;

    public const USAGE = 'usage';

    public const USAGE_KEPT_DAYS = 90;

    protected function casts(): array
    {
        return ['details' => 'array', 'updated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(?User $actor, string $action, ?User $user = null, ?string $subject = null, array $details = []): void
    {
        self::query()->create([
            'actor_id' => $actor?->id,
            'actor' => $actor?->email,
            'actor_role' => $actor?->role?->name,
            'user_id' => $user?->id,
            'subject' => $subject ?? $user?->email,
            'action' => $action,
            'details' => $details ?: null,
            'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
            'device' => app()->runningInConsole() && ! app()->runningUnitTests() ? 'Command line' : Device::name(request()->userAgent()),
        ]);
    }

    public static function tally(User $user, Request $request, string $area): void
    {
        $column = $request->isMethodSafe() ? 'views' : 'changes';
        $ip = (string) $request->ip();
        $device = Device::name($request->userAgent());
        $now = now()->toDateTimeString();

        self::query()->toBase()->upsert([[
            'actor_id' => $user->id,
            'actor' => $user->email,
            'actor_role' => $user->role?->name,
            'user_id' => $user->id,
            'subject' => $area,
            'action' => self::USAGE,
            'ip' => $ip,
            'device' => $device,
            'views' => $column === 'views' ? 1 : 0,
            'changes' => $column === 'changes' ? 1 : 0,
            'tally' => implode('|', [$user->id, today()->toDateString(), $area, $ip, $device]),
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['tally'], [$column => DB::raw("access_events.{$column} + 1"), 'updated_at']);
    }
}
