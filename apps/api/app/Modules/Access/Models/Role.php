<?php

namespace App\Modules\Access\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'permissions'])]
class Role extends Model
{
    public const SUPER_ADMIN = 'super_admin';

    public const ADMINISTRATOR = 'administrator';

    public const MEMBER = 'member';

    protected $attributes = ['key' => null, 'description' => null];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    public static function named(string $key): self
    {
        return self::query()->where('key', $key)->sole();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->key === self::SUPER_ADMIN;
    }
}
