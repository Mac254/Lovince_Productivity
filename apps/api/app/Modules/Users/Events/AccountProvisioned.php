<?php

namespace App\Modules\Users\Events;

use App\Modules\Users\Models\User;

final readonly class AccountProvisioned
{
    public function __construct(public User $user) {}
}
