<?php

namespace App\Modules\Access\Providers;

use App\Modules\Access\Console\Commands\MakeSuperAdmin;
use App\Modules\Access\Http\Middleware\AuthorizeModule;
use App\Modules\Access\Listeners\RecordSignIns;
use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\AccessControl;
use App\Modules\Users\Events\AccountProvisioned;
use App\Modules\Users\Events\PasswordChanged;
use App\Modules\Users\Models\User;
use App\Shared\Support\ModuleProvider;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class AccessServiceProvider extends ModuleProvider
{
    public function boot(): void
    {
        parent::boot();

        Route::aliasMiddleware('module', AuthorizeModule::class);
        $this->commands([MakeSuperAdmin::class]);

        User::resolveRelationUsing('role', fn (User $user) => $user->belongsTo(Role::class, 'role_id'));
        User::creating(function (User $user) {
            if (($user->getAttributes()['role_id'] ?? null) === null) {
                $user->setAttribute('role_id', Role::named(Role::MEMBER)->id);
            }
        });

        Gate::before(fn (User $user, string $ability) => str_contains($ability, '.')
            ? $this->app->make(AccessControl::class)->allows($user, $ability)
            : null);

        Event::listen(Login::class, [RecordSignIns::class, 'handleLogin']);
        Event::listen(Logout::class, [RecordSignIns::class, 'handleLogout']);
        Event::listen(Failed::class, [RecordSignIns::class, 'handleFailed']);
        Event::listen(Lockout::class, [RecordSignIns::class, 'handleLockout']);
        Event::listen(PasswordChanged::class, [RecordSignIns::class, 'handlePasswordChanged']);

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->call(fn () => AccessEvent::query()->where('action', AccessEvent::USAGE)->where('created_at', '<', today()->subDays(AccessEvent::USAGE_KEPT_DAYS))->delete())
            ->daily()->name('access:prune-usage'));

        Event::listen(function (AccountProvisioned $event) {
            $role = Role::named(Role::SUPER_ADMIN);
            if (! $role->users()->exists()) {
                $event->user->forceFill(['role_id' => $role->id])->save();
            }
        });
    }
}
