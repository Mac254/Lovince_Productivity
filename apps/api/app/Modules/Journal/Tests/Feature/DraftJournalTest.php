<?php

namespace App\Modules\Journal\Tests\Feature;

use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DraftJournalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-02 23:56:00');
        $this->user = User::factory()->create(['timezone' => 'UTC']);
    }

    public function test_the_day_is_drafted_in_sections_at_the_end_of_the_day(): void
    {
        $dev = $this->user->taskTypes()->create(['name' => 'Dev']);
        $chores = $this->user->taskTypes()->create(['name' => 'Chores']);
        $this->done('Woke up at 6:30', null, '06:30', [[390, 5]]);
        $this->done('Shop site: checkout page', $dev->id, '11:00', [[540, 60], [600, 30]], 'Cart totals and the pay button.');
        $this->done('Swept the house', $chores->id, '18:00');
        $this->done('Supper', null, '20:00');
        $open = $this->user->tasks()->create(['title' => 'Admin portal', 'task_type_id' => $dev->id]);
        $note = new TaskNote(['logged_on' => '2026-11-02', 'body' => 'Built the sign-in page', 'minutes' => 90]);
        $note->user()->associate($this->user);
        $open->notes()->save($note);

        $this->artisan('focus:journal-draft --due')->assertSuccessful();

        $this->assertSame(implode("\n---\n", [
            '# Monday, 2 November',
            "## Morning\n- **Woke up at 6:30 (6:30 am).**",
            "## Work\n- **Shop site: checkout page (9:00–10:00 am and 10:00–10:30 am):** Cart totals and the pay button.\n- **Admin portal:** Built the sign-in page. Still in progress.",
            "## Chores\n- **Swept the house.**",
            "## Evening\n- **Supper.**",
            "## Three good things\n1. \n2. \n3. ",
            "## Belief check\n- What did I believe today because someone I like said it?",
        ]), JournalEntry::query()->sole()->body);
    }

    public function test_it_never_replaces_an_entry_or_drafts_an_empty_day(): void
    {
        $this->artisan('focus:journal-draft --due')->assertSuccessful();
        $this->assertSame(0, JournalEntry::query()->count());

        $this->done('Supper', null, '20:00');
        $this->user->journalEntries()->create(['date' => '2026-11-02', 'body' => 'My own words.']);
        $this->artisan('focus:journal-draft --due')->assertSuccessful();
        $this->assertSame('My own words.', JournalEntry::query()->sole()->body);
    }

    public function test_it_waits_for_the_end_of_the_day_and_respects_the_setting(): void
    {
        $this->done('Supper', null, '20:00');
        Carbon::setTestNow('2026-11-02 23:50:00');
        $this->artisan('focus:journal-draft --due')->assertSuccessful();
        $this->assertSame(0, JournalEntry::query()->count());

        Carbon::setTestNow('2026-11-02 23:56:00');
        $this->actingAs($this->user)->patchJson('/api/v1/settings', ['journal' => ['nightly_draft' => false]])->assertOk();
        $this->artisan('focus:journal-draft --due')->assertSuccessful();
        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_missed_days_after_the_latest_entry_are_drafted_on_start(): void
    {
        $this->user->journalEntries()->create(['date' => '2026-10-29', 'body' => 'Kept.']);
        $this->done('Supper', null, '20:00');
        foreach (['2026-10-28', '2026-10-30', '2026-11-01'] as $day) {
            $task = $this->user->tasks()->create(['title' => "Read on {$day}", 'status' => 'completed']);
            $task->forceFill(['completed_at' => "{$day} 21:00:00"])->save();
        }
        Carbon::setTestNow('2026-11-02 08:00:00');

        $this->artisan('focus:journal-draft --missing=7')->assertSuccessful();

        $this->assertSame(['2026-10-29', '2026-10-30', '2026-11-01'], JournalEntry::query()->orderBy('date')->get()->map(fn (JournalEntry $entry) => $entry->date->toDateString())->all());
        $this->assertSame('Kept.', JournalEntry::query()->whereDate('date', '2026-10-29')->sole()->body);
        $this->artisan('focus:journal-draft --missing=0')->assertFailed();
    }

    private function done(string $title, ?int $type, string $at, array $blocks = [], ?string $description = null): Task
    {
        $task = $this->user->tasks()->create(['title' => $title, 'task_type_id' => $type, 'status' => 'completed', 'description' => $description]);
        $task->forceFill(['completed_at' => "2026-11-02 {$at}:00"])->save();
        foreach ($blocks as [$start, $minutes]) {
            $this->user->timeBlocks()->create(['task_id' => $task->id, 'title' => $title, 'date' => '2026-11-02', 'start_minute' => $start, 'minutes' => $minutes]);
        }

        return $task;
    }
}
