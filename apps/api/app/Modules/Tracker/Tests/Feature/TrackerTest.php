<?php

namespace App\Modules\Tracker\Tests\Feature;

use App\Modules\Books\Models\Book;
use App\Modules\Books\Models\BookReading;
use App\Modules\Tracker\Actions\ImportTrackedTime;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackerTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-12-20';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function import(array ...$entries): void
    {
        $this->app->make(ImportTrackedTime::class)->handle($this->user, [['date' => self::DAY, 'entries' => $entries]]);
    }

    private function listen(int $seconds, string $name = 'Episode 12', string $channel = 'Alex Hormozi'): array
    {
        return ['kind' => 'podcast', 'name' => $name, 'detail' => $channel, 'seconds' => $seconds];
    }

    private function podcast(): Book
    {
        return Book::factory()->for($this->user)->create(['kind' => 'podcast', 'title' => 'Alex Hormozi', 'author' => null, 'status' => 'reading']);
    }

    public function test_importing_a_day_again_replaces_it(): void
    {
        $this->import(['kind' => 'project', 'name' => 'furniture', 'seconds' => 600], ['kind' => 'project', 'name' => 'old', 'seconds' => 60]);
        $this->import(['kind' => 'project', 'name' => 'furniture', 'seconds' => 1200]);

        $this->assertSame([['furniture', 1200]], TrackedTime::all()->map(fn ($row) => [$row->name, $row->seconds])->all());
    }

    public function test_a_podcast_on_the_shelf_is_logged_once_and_grows(): void
    {
        $podcast = $this->podcast();
        $this->import($this->listen(120));
        $this->assertSame(0, BookReading::count());

        $this->import($this->listen(600));
        $this->import($this->listen(1800));
        $this->import($this->listen(1800), $this->listen(900, 'Episode 13'));

        $this->assertSame([['Episode 12', 30], ['Episode 13', 15]], $podcast->readings()->orderBy('id')->get()->map(fn ($r) => [$r->episode, $r->minutes])->all());
    }

    public function test_hand_written_entries_edits_and_deletions_win(): void
    {
        $podcast = $this->podcast();
        $this->import($this->listen(600));
        $reading = $podcast->readings()->sole();
        $reading->update(['minutes' => 45]);
        $this->import($this->listen(1200));
        $this->assertSame(45, $reading->fresh()->minutes);

        $reading->delete();
        $this->import($this->listen(2400));
        $this->assertSame(0, $podcast->readings()->count());

        $manual = new BookReading(['read_on' => self::DAY, 'minutes' => 50]);
        $manual->user()->associate($this->user);
        $manual->book()->associate($podcast);
        $manual->save();
        $this->import($this->listen(2400), $this->listen(2400, 'Episode 14'));
        $this->assertSame(1, $podcast->readings()->count());
    }

    public function test_a_book_is_matched_and_other_titles_are_not_kept(): void
    {
        $book = Book::factory()->for($this->user)->create(['kind' => 'book', 'title' => 'Deep Work', 'status' => 'reading', 'chapters_read' => 0]);
        Book::factory()->for(User::factory())->create(['kind' => 'book', 'title' => 'Payslip']);
        $this->import(
            ['kind' => 'document', 'name' => 'deep-work.epub', 'seconds' => 400],
            ['kind' => 'document', 'name' => 'Deep Work - page 12', 'seconds' => 500],
            ['kind' => 'document', 'name' => 'Payslip.pdf', 'seconds' => 700],
            ['kind' => 'music', 'name' => 'Private song', 'detail' => 'Someone', 'seconds' => 200],
        );

        $this->assertSame(15, $book->readings()->sole()->minutes);
        $this->assertSame(0, $book->fresh()->chapters_read);
        $this->assertEqualsCanonicalizing(['Deep Work', 'Other documents', 'Music and short clips'], TrackedTime::pluck('name')->all());
    }

    public function test_an_unchanged_import_still_moves_the_sync_time(): void
    {
        $entry = ['kind' => 'project', 'name' => 'furniture', 'seconds' => 600];
        $this->travelTo('2026-12-20 10:00:00');
        $this->import($entry);
        $this->travelTo('2026-12-20 10:10:00');
        $this->import($entry);

        $this->actingAs($this->user)->getJson('/api/v1/tracked-time?from=2026-12-20&to=2026-12-20')
            ->assertJsonPath('data.synced_at', '2026-12-20T10:10:00+00:00');
    }

    public function test_the_api_returns_only_your_own_time(): void
    {
        $this->podcast();
        $this->import(['kind' => 'project', 'name' => 'furniture', 'seconds' => 3600], ['kind' => 'browsing', 'name' => 'Reading and browsing', 'seconds' => 600], $this->listen(1800));
        $url = '/api/v1/tracked-time?from=2026-12-14&to=2026-12-20';

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->user)->getJson($url)->assertOk()
            ->assertJsonPath('data.total', 70)
            ->assertJsonPath('data.listening_total', 30)
            ->assertJsonPath('data.work.0.name', 'furniture')
            ->assertJsonPath('data.listening.0.logged', true);
        $this->actingAs(User::factory()->create())->getJson($url)->assertOk()->assertJsonPath('data.total', 0);
        $this->actingAs($this->user)->getJson('/api/v1/tracked-time?from=2026-12-20&to=2026-12-14')->assertUnprocessable();
    }

    public function test_the_command_reads_json_and_rejects_bad_input(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'tracker');
        file_put_contents($file, json_encode(['days' => [['date' => self::DAY, 'entries' => [['kind' => 'project', 'name' => 'furniture', 'seconds' => 60]]]]]));
        $this->artisan('tracker:import', ['user' => $this->user->id, '--file' => $file])->assertSuccessful();
        $this->assertSame(1, TrackedTime::count());

        file_put_contents($file, '{"days":[{"date":"nope","entries":[]}]}');
        $this->artisan('tracker:import', ['user' => $this->user->id, '--file' => $file])->assertFailed();
        $this->artisan('tracker:import', ['user' => 9999, '--file' => $file])->assertFailed();
        unlink($file);
    }
}
