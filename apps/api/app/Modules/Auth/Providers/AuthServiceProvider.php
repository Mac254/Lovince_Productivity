<?php

namespace App\Modules\Auth\Providers;

use App\Modules\Auth\Listeners\LogAuthEvents;
use App\Shared\Support\ModuleProvider;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;

class AuthServiceProvider extends ModuleProvider
{
    public function boot(): void
    {
        parent::boot();

        Event::listen(Login::class, [LogAuthEvents::class, 'handleLogin']);
        Event::listen(Failed::class, [LogAuthEvents::class, 'handleFailed']);
        Event::listen(Lockout::class, [LogAuthEvents::class, 'handleLockout']);
        Event::listen(Logout::class, [LogAuthEvents::class, 'handleLogout']);
    }
}
