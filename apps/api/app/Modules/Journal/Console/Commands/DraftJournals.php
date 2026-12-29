<?php

namespace App\Modules\Journal\Console\Commands;

use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Journal\Services\DayDraft;
use App\Modules\Settings\Services\SettingsRegistry;
use App\Modules\Users\Models\User;
use App\Modules\Users\Services\AccountTimezone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

#[Signature('focus:journal-draft
    {--date= : Day to draft (YYYY-MM-DD), defaults to each account\'s today}
    {--due : Only accounts whose day is ending (23:55–23:59 there)}')]
#[Description('Write the day\'s journal entry from what it recorded, for accounts with the nightly draft on and no entry yet')]
class DraftJournals extends Command
{
    public function handle(DayDraft $draft, SettingsRegistry $settings): int
    {
        $date = $this->option('date') ? Carbon::createFromFormat('!Y-m-d', $this->option('date')) : null;
        if ($this->option('date') && (! $date || $date->isFuture())) {
            $this->components->error('Use a valid date that is not in the future.');

            return self::FAILURE;
        }

        $count = 0;
        User::query()->with('role')->lazyById()->each(function (User $user) use ($date, $draft, $settings, &$count) {
            AccountTimezone::run($user, function () use ($user, $date, $draft, $settings, &$count) {
                if ($this->option('due') && now()->format('H:i') < '23:55') {
                    return;
                }
                if (! $settings->resolve($user->settings)['journal']['nightly_draft'] || ! $user->can('journal.write')) {
                    return;
                }

                $day = $date ?? today();
                if (JournalEntry::query()->whereBelongsTo($user)->whereDate('date', $day)->exists()) {
                    return;
                }
                $body = $draft->for($user, $day);
                if ($body === '') {
                    return;
                }

                try {
                    $user->journalEntries()->create(['date' => $day->toDateString(), 'body' => $body]);
                    $count++;
                } catch (UniqueConstraintViolationException) {
                    return;
                }
            });
        });

        $this->components->info("Drafted {$count} journal ".str('entry')->plural($count).'.');

        return self::SUCCESS;
    }
}
