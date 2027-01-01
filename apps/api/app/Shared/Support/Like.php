<?php

namespace App\Shared\Support;

use Illuminate\Contracts\Database\Query\Builder;
use InvalidArgumentException;

final class Like
{
    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    public static function any(Builder $query, array $columns, string $pattern): void
    {
        foreach ($columns as $column) {
            if (preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/i', $column) !== 1) {
                throw new InvalidArgumentException("Not a column name: {$column}");
            }
            $query->orWhereRaw("lower({$column}) like lower(?) escape '!'", [$pattern]);
        }
    }
}
