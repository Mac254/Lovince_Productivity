<?php

namespace App\Shared\Database;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class OwnerScope implements Scope
{
    private static ?int $owner = null;

    private static int $bypassed = 0;

    public static function actFor(?int $owner): void
    {
        self::$owner = $owner;
    }

    public static function owner(): ?int
    {
        return self::$bypassed > 0 ? null : self::$owner;
    }

    public static function bypass(callable $callback): mixed
    {
        self::$bypassed++;

        try {
            return $callback();
        } finally {
            self::$bypassed--;
        }
    }

    public function apply(Builder $builder, Model $model): void
    {
        $owner = self::owner();
        if ($owner !== null) {
            $builder->where($model->qualifyColumn('user_id'), $owner);
        }
    }
}
