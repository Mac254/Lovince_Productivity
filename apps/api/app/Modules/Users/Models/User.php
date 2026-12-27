<?php

namespace App\Modules\Users\Models;

use App\Modules\Users\Database\Factories\UserFactory;
use App\Modules\Users\Enums\AccountStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'avatar_path', 'settings', 'notes'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $attributes = [
        'settings' => null,
        'timezone' => null,
        'status' => AccountStatus::Active->value,
        'must_change_password' => false,
        'last_login_at' => null,
    ];

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $email) => mb_strtolower(trim($email)));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'notes_updated_at' => 'datetime',
            'password' => 'hashed',
            'settings' => 'array',
            'status' => AccountStatus::class,
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
