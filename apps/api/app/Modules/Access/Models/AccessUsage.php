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
class AccessUsage extends Model
{
    public const KEPT_DAYS = 90;

    protected $table = 'access_usage';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['date' => 'date', 'last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function count(User $user, Request $request, string $area): void
    {
        $column = $request->isMethodSafe() ? 'views' : 'changes';

        self::query()->toBase()->upsert([[
            'user_id' => $user->id,
            'date' => today()->toDateString(),
            'area' => $area,
            'ip' => (string) $request->ip(),
            'device' => Device::name($request->userAgent()),
            $column => 1,
            'last_used_at' => now()->toDateTimeString(),
        ]], ['user_id', 'date', 'area', 'ip', 'device'], [$column => DB::raw("access_usage.{$column} + 1"), 'last_used_at']);
    }
}
