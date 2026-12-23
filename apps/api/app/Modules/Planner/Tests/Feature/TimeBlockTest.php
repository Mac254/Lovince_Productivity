<?php

namespace App\Modules\Planner\Tests\Feature;

use App\Modules\Planner\Models\TimeBlock;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeBlockTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocks_are_created_listed_moved_and_deleted(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create(['title' => 'Write the spec']);
        $this->actingAs($user);
        $today = today()->toDateString();

        $id = $this->postJson('/api/v1/time-blocks', ['task_id' => $task->id, 'date' => $today, 'start_minute' => 540, 'minutes' => 90])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Write the spec')
            ->assertJsonPath('data.task.id', $task->id)
            ->json('data.id');
        $this->postJson('/api/v1/time-blocks', ['title' => 'Lunch', 'date' => $today, 'start_minute' => 720, 'minutes' => 60])->assertCreated();

        $this->getJson("/api/v1/time-blocks?date={$today}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.title', 'Lunch');

        $this->patchJson("/api/v1/time-blocks/{$id}", ['start_minute' => 600])->assertOk()->assertJsonPath('data.start_minute', 600);
        $this->deleteJson("/api/v1/time-blocks/{$id}")->assertNoContent();
        $this->assertSame(1, TimeBlock::count());
    }

    public function test_blocks_are_listed_for_a_week_with_their_task_type_and_goal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $monday = today()->startOfWeek();
        $task = Task::factory()->for($user)->create();
        TimeBlock::factory()->for($user)->create(['date' => $monday->toDateString(), 'start_minute' => 300, 'minutes' => 30, 'task_id' => $task->id]);
        TimeBlock::factory()->for($user)->create(['date' => $monday->copy()->addDays(6)->toDateString(), 'start_minute' => 600, 'minutes' => 30]);
        TimeBlock::factory()->for($user)->create(['date' => $monday->copy()->addDays(7)->toDateString(), 'start_minute' => 600, 'minutes' => 30]);
        TimeBlock::factory()->for(User::factory())->create(['date' => $monday->toDateString(), 'start_minute' => 600, 'minutes' => 30]);
        $from = $monday->toDateString();
        $to = $monday->copy()->addDays(6)->toDateString();

        $this->getJson("/api/v1/time-blocks?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.date', $from)
            ->assertJsonPath('data.0.task.task_type_id', $task->task_type_id)
            ->assertJsonPath('data.0.task.goal_id', $task->goal_id)
            ->assertJsonPath('data.1.date', $to);

        $this->getJson("/api/v1/time-blocks?from={$to}&to={$from}")->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson("/api/v1/time-blocks?from={$from}")->assertUnprocessable()->assertJsonValidationErrors('to');
        $far = $monday->copy()->addDays(60)->toDateString();
        $this->getJson("/api/v1/time-blocks?from={$from}&to={$far}")->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_a_listed_block_says_whether_work_was_logged_on_its_task_that_day(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $yesterday = today()->subDay()->toDateString();
        $worked = Task::factory()->for($user)->create(['status' => 'in_progress']);
        $planned = Task::factory()->for($user)->create(['status' => 'in_progress']);
        TaskNote::factory()->for($user)->for($worked)->create(['logged_on' => $yesterday]);
        TaskNote::factory()->for($user)->for($planned)->create(['logged_on' => today()->subDays(2)->toDateString()]);
        TimeBlock::factory()->for($user)->create(['date' => $yesterday, 'start_minute' => 400, 'minutes' => 60, 'task_id' => $worked->id]);
        TimeBlock::factory()->for($user)->create(['date' => $yesterday, 'start_minute' => 600, 'minutes' => 60, 'task_id' => $planned->id]);
        TimeBlock::factory()->for($user)->create(['date' => $yesterday, 'start_minute' => 720, 'minutes' => 30]);

        $this->getJson("/api/v1/time-blocks?date={$yesterday}")
            ->assertOk()
            ->assertJsonPath('data.0.logged', true)
            ->assertJsonPath('data.1.logged', false)
            ->assertJsonPath('data.2.logged', false);
    }

    public function test_blocks_may_not_overlap_or_run_past_midnight(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $today = today()->toDateString();
        $block = TimeBlock::factory()->for($user)->create(['start_minute' => 540, 'minutes' => 60]);

        $this->postJson('/api/v1/time-blocks', ['title' => 'Clash', 'date' => $today, 'start_minute' => 570, 'minutes' => 60])
            ->assertUnprocessable()->assertJsonValidationErrors('start_minute');
        $this->postJson('/api/v1/time-blocks', ['title' => 'Late', 'date' => $today, 'start_minute' => 1410, 'minutes' => 60])
            ->assertUnprocessable()->assertJsonValidationErrors('minutes');
        $this->postJson('/api/v1/time-blocks', ['date' => $today, 'start_minute' => 600, 'minutes' => 30])
            ->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson('/api/v1/time-blocks', ['title' => 'Next', 'date' => $today, 'start_minute' => 600, 'minutes' => 30])->assertCreated();
        $this->patchJson("/api/v1/time-blocks/{$block->id}", ['minutes' => 30])->assertOk();

        $missed = TimeBlock::factory()->for($user)->create(['date' => today()->subDay()->toDateString(), 'start_minute' => 600, 'minutes' => 30]);
        $this->patchJson("/api/v1/time-blocks/{$missed->id}", ['date' => $today])
            ->assertUnprocessable()->assertJsonValidationErrors('start_minute');
        $this->patchJson("/api/v1/time-blocks/{$missed->id}", ['date' => $today, 'start_minute' => 660])->assertOk();
    }

    public function test_a_carried_block_may_touch_but_not_overlap_finished_blocks(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $today = today()->toDateString();
        $done = Task::factory()->for($user)->completed()->create();
        TimeBlock::factory()->for($user)->create(['date' => $today, 'start_minute' => 300, 'minutes' => 270, 'task_id' => $done->id]);
        TimeBlock::factory()->for($user)->create(['date' => $today, 'start_minute' => 570, 'minutes' => 450]);
        $open = Task::factory()->for($user)->create();
        $missed = TimeBlock::factory()->for($user)->create([
            'date' => today()->subDay()->toDateString(), 'start_minute' => 600, 'minutes' => 60, 'task_id' => $open->id,
        ]);

        $this->patchJson("/api/v1/time-blocks/{$missed->id}", ['date' => $today])
            ->assertUnprocessable()->assertJsonValidationErrors('start_minute');
        $this->patchJson("/api/v1/time-blocks/{$missed->id}", ['date' => $today, 'start_minute' => 510])
            ->assertUnprocessable()->assertJsonValidationErrors('start_minute');
        $this->patchJson("/api/v1/time-blocks/{$missed->id}", ['date' => $today, 'start_minute' => 1020])
            ->assertOk()->assertJsonPath('data.date', $today)->assertJsonPath('data.start_minute', 1020);
        $this->patchJson("/api/v1/time-blocks/{$missed->id}", ['date' => $today, 'start_minute' => 240])
            ->assertOk()->assertJsonPath('data.start_minute', 240);
        $this->getJson("/api/v1/time-blocks?date={$today}")->assertJsonCount(3, 'data');
    }

    public function test_blocks_are_private(): void
    {
        $block = TimeBlock::factory()->create();
        $other = Task::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/v1/time-blocks')->assertJsonCount(0, 'data');
        $this->patchJson("/api/v1/time-blocks/{$block->id}", ['minutes' => 30])->assertNotFound();
        $this->deleteJson("/api/v1/time-blocks/{$block->id}")->assertNotFound();
        $this->postJson('/api/v1/time-blocks', ['task_id' => $other->id, 'date' => today()->toDateString(), 'start_minute' => 0, 'minutes' => 30])
            ->assertUnprocessable()->assertJsonValidationErrors('task_id');
    }

    public function test_deleting_a_task_keeps_its_block(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create(['title' => 'Gone']);
        $this->actingAs($user);
        $this->postJson('/api/v1/time-blocks', ['task_id' => $task->id, 'date' => today()->toDateString(), 'start_minute' => 0, 'minutes' => 30])->assertCreated();

        $this->deleteJson("/api/v1/tasks/{$task->id}")->assertNoContent();
        $this->getJson('/api/v1/time-blocks')->assertJsonPath('data.0.task', null)->assertJsonPath('data.0.title', 'Gone');
    }

    public function test_a_block_says_whether_its_task_is_a_routine(): void
    {
        $user = User::factory()->create();
        $routine = Task::factory()->for($user)->create(['title' => 'Unwind', 'habit' => 'Unwind after the commute']);
        $work = Task::factory()->for($user)->create(['title' => 'Write the spec']);
        $this->actingAs($user);
        $today = today()->toDateString();
        $this->postJson('/api/v1/time-blocks', ['task_id' => $routine->id, 'date' => $today, 'start_minute' => 0, 'minutes' => 30])->assertCreated();
        $this->postJson('/api/v1/time-blocks', ['task_id' => $work->id, 'date' => $today, 'start_minute' => 60, 'minutes' => 30])->assertCreated();

        $this->getJson("/api/v1/time-blocks?date={$today}")
            ->assertJsonPath('data.0.task.habit', 'Unwind after the commute')
            ->assertJsonPath('data.1.task.habit', null);
    }
}
