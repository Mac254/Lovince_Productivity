<?php

namespace App\Modules\Dashboard\Tests\Feature;

use App\Modules\Dashboard\Services\DashboardSummary;
use App\Modules\Goals\Models\Goal;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_each_widget_loads_on_its_own_and_matches_the_v1_summary(): void
    {
        Carbon::setTestNow('2026-10-28 10:00:00');
        $user = User::factory()->create();
        Task::factory()->for($user)->dueOn('2026-10-28')->create();
        Task::factory()->for($user)->dueOn('2026-10-20')->create();
        Goal::factory()->for($user)->weekly()->create();
        Task::factory()->dueOn('2026-10-28')->count(3)->create();
        $this->actingAs($user);

        $v1 = $this->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $merged = [];
        foreach (DashboardSummary::WIDGETS as $widget) {
            $merged += $this->getJson("/api/v2/dashboard/widgets/{$widget}")->assertOk()->json('data');
        }

        unset($v1['quote'], $merged['quote']);
        $this->assertEqualsCanonicalizing(array_keys($v1), array_keys($merged));
        $this->assertSame($v1['stats'], $merged['stats']);
        $this->assertCount(1, $merged['overdue_tasks']);
        $this->assertSame(1, $merged['stats']['due_today']);
    }

    public function test_unknown_widgets_and_guests_are_refused(): void
    {
        $this->getJson('/api/v2/dashboard/widgets/summary')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v2/dashboard/widgets/secrets')->assertNotFound();
        $this->getJson('/api/v2/dashboard/widgets/SUMMARY')->assertNotFound();
    }

    public function test_the_layout_is_saved_per_user_and_validated(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $default = $this->actingAs($user)->getJson('/api/v2/dashboard/layout')->assertOk();
        $default->assertJsonPath('data.customised', false)->assertJsonPath('data.widgets.0', ['id' => 'plan', 'hidden' => false, 'size' => 'full']);
        $this->assertSame([0], $this->halfRuns($default->json('data.widgets')));

        $this->putJson('/api/v2/dashboard/layout', ['widgets' => [
            ['id' => 'goals', 'hidden' => false, 'size' => 'full'],
            ['id' => 'quote', 'hidden' => true, 'size' => 'half'],
        ]])->assertOk()
            ->assertJsonPath('data.customised', true)
            ->assertJsonPath('data.widgets.0.id', 'goals')
            ->assertJsonPath('data.widgets.1', ['id' => 'quote', 'hidden' => true, 'size' => 'half'])
            ->assertJsonCount(12, 'data.widgets');

        $this->putJson('/api/v2/dashboard/layout', ['widgets' => [['id' => 'evil', 'hidden' => false, 'size' => 'half']]])->assertUnprocessable();
        $this->putJson('/api/v2/dashboard/layout', ['widgets' => [
            ['id' => 'goals', 'hidden' => false, 'size' => 'half'],
            ['id' => 'goals', 'hidden' => false, 'size' => 'half'],
        ]])->assertUnprocessable();
        $this->putJson('/api/v2/dashboard/layout', ['widgets' => [['id' => 'goals', 'hidden' => 'yes', 'size' => 'huge']]])->assertUnprocessable();

        $this->actingAs($other)->getJson('/api/v2/dashboard/layout')->assertJsonPath('data.customised', false);

        $this->actingAs($user)->deleteJson('/api/v2/dashboard/layout')->assertOk()->assertJsonPath('data.customised', false);
    }

    private function halfRuns(array $widgets): array
    {
        $runs = [];
        $count = 0;
        foreach ($widgets as $widget) {
            if ($widget['size'] === 'half') {
                $count++;

                continue;
            }
            if ($count > 0) {
                $runs[] = $count % 2;
            }
            $count = 0;
        }
        if ($count > 0) {
            $runs[] = $count % 2;
        }

        return array_values(array_unique($runs));
    }
}
