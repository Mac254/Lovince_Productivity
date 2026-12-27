<?php

namespace App\Modules\Access\Services;

use Illuminate\Support\Facades\DB;

final class Registration
{
    public const CLOSED = 'closed';

    public const APPROVAL = 'approval';

    public const OPEN = 'open';

    public const MODES = [self::CLOSED, self::APPROVAL, self::OPEN];

    private const KEY = 'registration';

    public function mode(): string
    {
        $mode = DB::table('access_settings')->where('key', self::KEY)->value('value');

        return in_array($mode, self::MODES, true) ? $mode : self::APPROVAL;
    }

    public function change(string $mode): void
    {
        DB::table('access_settings')->updateOrInsert(['key' => self::KEY], ['value' => $mode]);
    }
}
