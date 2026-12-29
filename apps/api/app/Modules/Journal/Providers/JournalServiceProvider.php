<?php

namespace App\Modules\Journal\Providers;

use App\Modules\Journal\Console\Commands\DraftJournals;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Users\Models\User;
use App\Shared\Support\ModuleProvider;
use Illuminate\Console\Scheduling\Schedule;

class JournalServiceProvider extends ModuleProvider
{
    public function boot(): void
    {
        parent::boot();

        User::resolveRelationUsing('journalEntries', fn (User $user) => $user->hasMany(JournalEntry::class));

        $this->commands([DraftJournals::class]);

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->command('focus:journal-draft --due')->everyFiveMinutes()->withoutOverlapping());
    }
}
