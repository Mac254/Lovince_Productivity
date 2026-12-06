<?php

namespace App\Modules\Users\Tests\Feature;

use App\Modules\Users\Models\User;
use App\Modules\Users\Services\ExpiredNotes;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_notes_are_kept_privately_and_cleared_when_empty(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->getJson('/api/v1/profile/notes')->assertOk()->assertJsonPath('data.notes', '')->assertJsonPath('data.updated_at', null);

        $this->putJson('/api/v1/profile/notes', ['notes' => "## Work on\n- Sleep by 10:30\n\n"])
            ->assertOk()
            ->assertJsonPath('data.notes', "## Work on\n- Sleep by 10:30");
        $this->getJson('/api/v1/profile/notes')->assertJsonPath('data.notes', "## Work on\n- Sleep by 10:30");
        $this->assertArrayNotHasKey('notes', $this->getJson('/api/v1/auth/me')->json('data') ?? []);

        $this->putJson('/api/v1/profile/notes', ['notes' => str_repeat('a', 20001)])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->putJson('/api/v1/profile/notes', ['notes' => '   '])->assertOk()->assertJsonPath('data.notes', '');
        $this->assertNull($user->fresh()->notes);

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/profile/notes')->assertJsonPath('data.notes', '');
    }

    public function test_dated_note_sections_clear_once_their_period_is_over(): void
    {
        $page = "## What to work on\n1. Sleep first.\n\n## This week's rules (23–29 Nov)\n- In bed by 10:30 pm.\n### Money\n- Log every shilling.\n\n## Quick notes\n- Call Mum";
        $user = User::factory()->create(['notes' => $page]);
        $this->actingAs($user);

        $this->travelTo('2026-11-29 22:00');
        $this->getJson('/api/v1/profile/notes')->assertJsonPath('data.notes', $page);

        $this->travelTo('2026-11-30 06:00');
        $this->getJson('/api/v1/profile/notes')->assertJsonPath('data.notes', "## What to work on\n1. Sleep first.\n\n## Quick notes\n- Call Mum");
        $this->assertSame("## What to work on\n1. Sleep first.\n\n## Quick notes\n- Call Mum", $user->fresh()->notes);
    }

    public function test_dated_headings_read_their_last_day(): void
    {
        $today = Carbon::parse('2026-12-06');
        $end = fn (string $heading, ?Carbon $on = null) => ExpiredNotes::endDate($heading, $on ?? $today)?->toDateString();

        $this->assertSame('2026-12-13', $end("## This week's rules (7–13 Dec)"));
        $this->assertSame('2026-12-06', $end('## Rules (30 Nov – 6 Dec)'));
        $this->assertSame('2026-12-13', $end('## Rules (Dec 7–13)'));
        $this->assertSame('2027-01-03', $end('## Budget (until 3 Jan 2027)'));
        $this->assertSame('2027-01-03', $end('## Holiday rules (28 Dec – 3 Jan)', Carbon::parse('2026-12-20')));
        $this->assertSame('2026-12-27', $end('## Last week (21–27 Dec)', Carbon::parse('2027-01-02')));
        $this->assertNull($end('## Quick notes'));
        $this->assertNull($end('## Work on (Nexus)'));
    }

    public function test_password_change_requires_the_current_password_and_the_policy(): void
    {
        $user = User::factory()->create(['password' => 'Old-Password-123']);
        $this->actingAs($user);

        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'wrong', 'password' => 'New-Password-456', 'password_confirmation' => 'New-Password-456',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'Old-Password-123', 'password' => 'weak', 'password_confirmation' => 'weak',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'Old-Password-123', 'password' => 'New-Password-456', 'password_confirmation' => 'New-Password-456',
        ])->assertNoContent();

        $this->assertTrue(Hash::check('New-Password-456', $user->fresh()->password));
    }

    public function test_avatar_upload_is_private_and_replaces_the_previous_file(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $this->actingAs($user);

        $first = $this->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 200, 200)], ['Accept' => 'application/json'])
            ->assertOk()->json('data.avatar_url');
        $firstPath = $user->fresh()->avatar_path;
        $this->assertStringStartsWith('/api/v1/profile/avatar', $first);

        $this->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('me2.jpg', 200, 200)], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($user->fresh()->avatar_path);
        $this->assertStringEndsWith('.webp', $user->fresh()->avatar_path);

        $this->get('/api/v1/profile/avatar')->assertOk();
        $this->deleteJson('/api/v1/profile/avatar')->assertJsonPath('data.avatar_url', null);
        $this->getJson('/api/v1/profile/avatar')->assertNotFound();
    }

    public function test_avatar_rejects_svg_and_non_images(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());

        $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post('/api/v1/profile/avatar', ['avatar' => $svg], ['Accept' => 'application/json'])->assertUnprocessable();

        $txt = UploadedFile::fake()->create('notes.txt', 1, 'text/plain');
        $this->post('/api/v1/profile/avatar', ['avatar' => $txt], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_goal_tone_and_task_highlight_round_trip(): void
    {
        $this->actingAs(User::factory()->create());

        $goal = $this->postJson('/api/v1/goals', ['title' => 'Client A', 'tone' => 'violet'])->assertJsonPath('data.tone', 'violet')->json('data.id');
        $this->postJson('/api/v1/goals', ['title' => 'Bad', 'tone' => 'neon'])->assertUnprocessable();

        $this->postJson('/api/v1/tasks', ['title' => 'Star me', 'goal_id' => $goal, 'is_highlighted' => true])
            ->assertJsonPath('data.is_highlighted', true)
            ->assertJsonPath('data.goal.tone', 'violet');

        $this->getJson('/api/v1/tasks?highlighted=1')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/dashboard')->assertJsonCount(1, 'data.highlighted_tasks');
    }
}
