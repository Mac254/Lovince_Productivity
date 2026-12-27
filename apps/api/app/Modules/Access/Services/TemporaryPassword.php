<?php

namespace App\Modules\Access\Services;

use Illuminate\Support\Str;

final class TemporaryPassword
{
    private const LENGTH = 16;

    public static function make(): string
    {
        do {
            $password = Str::password(self::LENGTH, symbols: false);
        } while (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password) || ! preg_match('/\d/', $password));

        return $password;
    }
}
