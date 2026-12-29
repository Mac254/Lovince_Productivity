<?php

namespace App\Modules\Goals\Tests\Feature;

use App\Modules\Goals\Models\Goal;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_is_light_and_progress_loads_separately(): void
    {
        $user = User::factory()->create();
        $goal = Goal::factory()->for($user)->create(['target_date' => '2027-03-01']);
        Task::factory()->for($user)->completed()->create(['goal_id' => $goal->id]);
        Task::factory()->for($user)->create(['goal_id' => $goal->id]);
        Goal::factory()->for($user)->create(['target_date' => '2026-06-01']);
        Goal::factory()->create();
        $this->actingAs($user);

        $list = $this->getJson('/api/v2/goals')->assertOk()->assertJsonCount(2, 'data');
        $this->assertArrayNotHasKey('progress', $list->json('data.0'));

        $this->getJson('/api/v2/goals?year=2027')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $goal->id);

        $this->getJson("/api/v2/goals/progress?ids[]={$goal->id}")
            ->assertOk()
            ->assertJsonPath("data.{$goal->id}", ['progress' => 50, 'tasks_count' => 2, 'completed_tasks_count' => 1]);
    }

    public function test_progress_never_reveals_another_users_goals(): void
    {
        $mine = Goal::factory()->for(User::factory()->create())->create();
        $theirs = Goal::factory()->create();

        $this->actingAs($mine->user)->getJson("/api/v2/goals/progress?ids[]={$theirs->id}&ids[]={$mine->id}")
            ->assertOk()
            ->assertJsonMissingPath("data.{$theirs->id}")
            ->assertJsonPath("data.{$mine->id}.progress", 0);
        $this->getJson('/api/v2/goals/progress?ids[]=abc')->assertUnprocessable();
        $this->getJson('/api/v2/goals/progress?'.http_build_query(['ids' => range(1, 101)]))->assertUnprocessable();
    }

    public function test_the_list_pages_with_a_cursor(): void
    {
        $user = User::factory()->create();
        Goal::factory()->for($user)->count(55)->create();
        $this->actingAs($user);

        $first = $this->getJson('/api/v2/goals')->assertJsonCount(50, 'data');
        $this->getJson('/api/v2/goals?cursor='.$first->json('next_cursor'))->assertJsonCount(5, 'data')->assertJsonPath('next_cursor', null);
    }
}
