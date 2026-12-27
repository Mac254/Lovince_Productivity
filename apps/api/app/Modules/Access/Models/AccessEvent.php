<?php

namespace App\Modules\Access\Models;

use App\Modules\Access\Support\Device;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

#[Unguarded]
class AccessEvent extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['details' => 'array'];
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
}
