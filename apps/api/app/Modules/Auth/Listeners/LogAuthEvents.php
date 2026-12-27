<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Users\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Log;

class LogAuthEvents
{
    public function handleLogin(Login $event): void
    {
        User::query()->toBase()->where('id', $event->user->getAuthIdentifier())->update(['last_login_at' => now()]);
        Log::info('auth.login', ['user_id' => $event->user->getAuthIdentifier(), 'ip' => request()->ip(), 'remember' => $event->remember]);
    }

    public function handleFailed(Failed $event): void
    {
        Log::warning('auth.failed', ['email' => $event->credentials['email'] ?? null, 'ip' => request()->ip()]);
    }

    public function handleLockout(Lockout $event): void
    {
        Log::warning('auth.lockout', ['email' => $event->request->input('email'), 'ip' => $event->request->ip()]);
    }

    public function handleLogout(Logout $event): void
    {
        Log::info('auth.logout', ['user_id' => $event->user?->getAuthIdentifier(), 'ip' => request()->ip()]);
    }
}
