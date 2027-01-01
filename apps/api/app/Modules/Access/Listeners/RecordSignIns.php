<?php

namespace App\Modules\Access\Listeners;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Support\SessionAddress;
use App\Modules\Users\Events\PasswordChanged;
use App\Modules\Users\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

class RecordSignIns
{
    private const UNKNOWN = 'An email with no account';

    public function handleLogin(Login $event): void
    {
        SessionAddress::bind(request());
        AccessEvent::record($event->user, 'auth.signed_in', $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            AccessEvent::record($event->user, 'auth.signed_out', $event->user);
        }
    }

    public function handlePasswordChanged(PasswordChanged $event): void
    {
        AccessEvent::record($event->user, 'auth.password_changed', $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        AccessEvent::record(null, 'auth.failed', $user, $user ? null : self::UNKNOWN);
    }

    public function handleLockout(Lockout $event): void
    {
        $email = $event->request->input('email');
        $user = is_string($email) ? User::query()->where('email', mb_strtolower(trim($email)))->first() : null;
        AccessEvent::record(null, 'auth.locked_out', $user, $user ? null : self::UNKNOWN);
    }
}
