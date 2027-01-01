<?php

namespace App\Shared\Database;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

trait OwnedByUser
{
    public static function bootOwnedByUser(): void
    {
        static::addGlobalScope(new OwnerScope);

        $check = function (Model $model): void {
            $owner = OwnerScope::owner();
            $row = $model->getAttributes()['user_id'] ?? null;
            if ($owner !== null && $row !== null && (int) $row !== $owner) {
                throw new AuthorizationException('That record belongs to someone else.');
            }
        };

        static::creating($check);
        static::updating($check);
    }
}
