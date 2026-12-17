<?php

namespace App\Modules\Dashboard\Tests\Feature;

use App\Modules\Achievements\Models\Achievement;
use App\Modules\Goals\Models\Goal;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Quotes\Database\Seeders\QuoteSeeder;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_aggregates_only_the_users_data(): void
    {
        Carbon::setTestNow('2026-10-28 10:00:00'); // A Wednesday.

        $user = User::factory()->create();
        $today = '2026-10-28';

        Task::factory()->for($user)->dueOn($today)->create();
        Task::factory()->for($user)->dueOn($today)->create(['status' => 'in_progress']);
        Task::factory()->for($user)->dueOn('2026-10-20')->create();
        Task::factory()->for($user)->dueOn('2026-10-27')->completed()->create();
        Task::factory()->for($user)->dueOn('2026-10-30')->create(['status' => 'cancelled']);
        Goal::factory()->for($user)->weekly()->create();
        Task::factory()->dueOn($today)->count(5)->create();

        $this->actingAs($user)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.date', $today)
            ->assertJsonPath('data.stats.due_today', 2)
            ->assertJsonPath('data.stats.overdue', 1)
            ->assertJsonPath('data.stats.in_progress', 1)
            ->assertJsonPath('data.stats.completed_today', 1)
            ->assertJsonPath('data.stats.active_goals', 1)
            ->assertJsonPath('data.stats.week_due_total', 3)
            ->assertJsonPath('data.stats.weekly_completion_rate', 33)
            ->assertJsonCount(2, 'data.today_tasks')
            ->assertJsonPath('data.stats.planned_today', 2)
            ->assertJsonCount(1, 'data.overdue_tasks')
            ->assertJsonCount(1, 'data.weekly_goals');
    }

    public function test_dashboard_counts_this_weeks_achievements_and_journal_entries(): void
    {
        Carbon::setTestNow('2026-10-28 10:00:00'); // A Wednesday.

        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach (['2026-10-27' => 'Shipped the release', '2026-10-20' => 'Ran 10k'] as $day => $title) {
            $user->achievements()->create(['title' => $title, 'achieved_on' => $day, 'goal_id' => Goal::factory()->for($user)->create()->id]);
        }
        $other->achievements()->create(['title' => 'Not mine', 'achieved_on' => '2026-10-28']);
        foreach (['2026-10-26', '2026-10-28', '2026-10-19'] as $day) {
            JournalEntry::query()->forceCreate(['user_id' => $user->id, 'date' => $day, 'body' => 'Notes']);
        }

        $this->actingAs($user)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.achievements.this_week', 1)
            ->assertJsonPath('data.achievements.total', 2)
            ->assertJsonPath('data.achievements.latest.0.title', 'Shipped the release')
            ->assertJsonStructure(['data' => ['achievements' => ['latest' => [['goal' => ['id', 'title', 'tone']]]]]])
            ->assertJsonPath('data.journal.written_today', true)
            ->assertJsonPath('data.journal.this_week', 2);

        $this->assertSame(1, Achievement::query()->whereBelongsTo($other)->count());
    }

    public function test_weekly_rate_is_null_when_nothing_is_due(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/dashboard')
            ->assertJsonPath('data.stats.weekly_completion_rate', null)
            ->assertJsonPath('data.quote', null);
    }

    public function test_completed_development_stays_separate_from_pending_integration(): void
    {
        $user = User::factory()->create();
        $dev = Task::factory()->for($user)->completed()->create(['title' => 'Portal V2 redesign', 'category' => 'development']);
        Task::factory()->for($user)->create(['title' => 'Portal V2 integration', 'category' => 'integration']);

        $this->actingAs($user)->getJson('/api/v1/dashboard')
            ->assertJsonPath('data.integration.development_completed', 1)
            ->assertJsonPath('data.integration.development_open', 0)
            ->assertJsonCount(1, 'data.integration.integration_pending')
            ->assertJsonPath('data.integration.integration_pending.0.title', 'Portal V2 integration');

        $this->assertSame('completed', $dev->fresh()->status->value);
    }

    public function test_random_quote_returns_text_with_attribution_and_avoids_the_excluded_one(): void
    {
        $this->seed(QuoteSeeder::class);
        $user = User::factory()->create();
        $first = Quote::firstOrFail();

        foreach (range(1, 10) as $attempt) {
            $this->actingAs($user)->getJson("/api/v1/quotes/random?exclude={$first->id}")
                ->assertOk()
                ->assertJsonStructure(['data' => ['id', 'text', 'author']])
                ->assertJsonMissingExact(['data' => ['id' => $first->id]]);
        }
    }

    public function test_random_quote_is_null_when_no_quotes_exist(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/quotes/random')
            ->assertOk()
            ->assertExactJson(['data' => null]);
    }

    public function test_todays_plan_includes_highlighted_open_tasks_without_a_due_date_today(): void
    {
        Carbon::setTestNow('2026-10-28 10:00:00');

        $user = User::factory()->create();
        Task::factory()->for($user)->dueOn('2026-10-28')->create();
        Task::factory()->for($user)->dueOn('2026-11-01')->create(['is_highlighted' => true, 'status' => 'in_progress']);
        Task::factory()->for($user)->create(['is_highlighted' => true, 'due_date' => null]);
        Task::factory()->for($user)->dueOn('2026-11-01')->completed()->create(['is_highlighted' => true]);
        Task::factory()->for($user)->dueOn('2026-11-01')->create();
        Task::factory()->create(['is_highlighted' => true]);

        $this->actingAs($user)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.planned_today', 3)
            ->assertJsonPath('data.stats.planned_completed_today', 1)
            ->assertJsonPath('data.stats.due_today', 1)
            ->assertJsonCount(3, 'data.planned_tasks');
    }

    public function test_tasks_added_and_done_today_count_towards_todays_plan(): void
    {
        Carbon::setTestNow('2026-10-28 10:00:00');

        $user = User::factory()->create();
        Task::factory()->for($user)->dueOn('2026-10-28')->create();
        Task::factory()->for($user)->completed()->create(['due_date' => null]);
        Task::factory()->for($user)->dueOn('2026-11-04')->completed()->create();
        Task::factory()->for($user)->create(['due_date' => null, 'status' => 'completed', 'completed_at' => '2026-10-27 18:00:00']);

        $this->actingAs($user)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.planned_today', 1)
            ->assertJsonPath('data.stats.planned_completed_today', 2);
    }

    public function test_planned_tasks_worked_on_today_are_counted_separately(): void
    {
        Carbon::setTestNow('2026-10-28 10:00:00');

        $user = User::factory()->create();
        $worked = Task::factory()->for($user)->dueOn('2026-10-28')->create();
        TaskNote::factory()->for($worked)->create(['user_id' => $user->id, 'logged_on' => '2026-10-28']);
        TaskNote::factory()->for($worked)->create(['user_id' => $user->id, 'logged_on' => '2026-10-28']);
        $yesterday = Task::factory()->for($user)->create(['is_highlighted' => true]);
        TaskNote::factory()->for($yesterday)->create(['user_id' => $user->id, 'logged_on' => '2026-10-27']);
        $unplanned = Task::factory()->for($user)->dueOn('2026-11-05')->create();
        TaskNote::factory()->for($unplanned)->create(['user_id' => $user->id, 'logged_on' => '2026-10-28']);

        $this->actingAs($user)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.planned_today', 2)
            ->assertJsonPath('data.stats.planned_worked_today', 1);
    }
}
