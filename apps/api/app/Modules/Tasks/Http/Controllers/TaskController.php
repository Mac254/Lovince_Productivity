<?php

namespace App\Modules\Tasks\Http\Controllers;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Http\Requests\IndexTaskRequest;
use App\Modules\Tasks\Http\Requests\MoveTasksToTodayRequest;
use App\Modules\Tasks\Http\Requests\StoreTaskRequest;
use App\Modules\Tasks\Http\Requests\UpdateTaskRequest;
use App\Modules\Tasks\Http\Resources\TaskResource;
use App\Modules\Tasks\Models\Task;
use App\Shared\Http\Controllers\Controller;
use App\Shared\Support\Like;
use App\Support\Contract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    public function index(IndexTaskRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $today = today();

        $query = Task::query()
            ->whereBelongsTo($request->user())
            ->with(Task::RELATIONS)
            ->withSum('notes', 'minutes')
            ->withChecklistCounts()
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where(
                fn (Builder $q) => Like::any($q, ['title', 'description'], Like::pattern($search))
            ))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $status === 'open'
                ? $q->open()
                : $q->where('status', $status))
            ->when($filters['priority'] ?? null, fn (Builder $q, string $priority) => $q->where('priority', $priority))
            ->when($filters['category'] ?? null, fn (Builder $q, string $category) => $q->where('category', $category))
            ->when($filters['goal_id'] ?? null, fn (Builder $q, int|string $goalId) => $q->where('goal_id', $goalId))
            ->when($request->boolean('has_goal'), fn (Builder $q) => $q->whereNotNull('goal_id'))
            ->when($filters['year'] ?? null, fn (Builder $q, int|string $year) => $q
                ->whereDate('due_date', '>=', "{$year}-01-01")
                ->whereDate('due_date', '<=', "{$year}-12-31"))
            ->when($filters['task_type_id'] ?? null, fn (Builder $q, int|string $typeId) => $q->where('task_type_id', $typeId))
            ->when($request->boolean('highlighted'), fn (Builder $q) => $q->where('is_highlighted', true))
            ->when($filters['habits'] ?? null, fn (Builder $q, string $habits) => match ($habits) {
                'hide' => $q->whereNull('habit'),
                'only' => $q->whereNotNull('habit'),
                'current' => $q->where(fn (Builder $q) => $q->whereNull('habit')->orWhereDate('due_date', '>=', $today)),
            })
            ->when($request->boolean('hide_planned_ahead'), fn (Builder $q) => $q->where(
                fn (Builder $q) => $q
                    ->whereNull('due_date')
                    ->orWhereDate('due_date', '<=', $today)
                    ->orWhereDoesntHave('timeBlocks', fn (Builder $q) => $q->whereColumn('time_blocks.date', 'tasks.due_date'))
            ))
            ->when($filters['due'] ?? null, fn (Builder $q, string $due) => match ($due) {
                'today' => $q->whereDate('due_date', $today),
                'overdue' => $q->open()->whereDate('due_date', '<', $today),
                'week' => $q->whereDate('due_date', '>=', $today->copy()->startOfWeek())->whereDate('due_date', '<=', $today->copy()->endOfWeek()),
                'upcoming' => $q->whereDate('due_date', '>', $today),
                'none' => $q->whereNull('due_date'),
            });

        $this->applySort($query, $filters['sort'] ?? null, $filters['direction'] ?? null);

        return TaskResource::collection(
            $query->paginate($filters['per_page'] ?? Contract::PER_PAGE_DEFAULT)->withQueryString()
        );
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $request->user()->tasks()->create($request->validated());

        return TaskResource::make($task->load(Task::RELATIONS)->loadSum('notes', 'minutes')->loadChecklistCounts())->response()->setStatusCode(201);
    }

    public function show(Task $task): TaskResource
    {
        Gate::authorize('view', $task);

        return TaskResource::make($task->load(Task::RELATIONS)->loadSum('notes', 'minutes')->loadChecklistCounts());
    }

    public function update(UpdateTaskRequest $request, Task $task): TaskResource
    {
        $validated = $request->validated();
        abort_if(
            isset($validated['base_updated_at']) && $task->updated_at->gt(Carbon::parse($validated['base_updated_at'])),
            409,
            'This task was changed somewhere else since.',
        );
        $task->fill(Arr::except($validated, ['completed_at', 'base_updated_at']));
        if (isset($validated['completed_at'])) {
            $day = Carbon::createFromFormat('!Y-m-d', $validated['completed_at']);
            $task->completed_at = $day->isToday() ? now() : $day->endOfDay()->startOfSecond();
        }
        $task->save();

        return TaskResource::make($task->load(Task::RELATIONS)->loadSum('notes', 'minutes')->loadChecklistCounts());
    }

    /**
     * Brings open tasks the user picked onto today's plan, typically after a missed day.
     */
    public function moveToToday(MoveTasksToTodayRequest $request): JsonResponse
    {
        $today = today()->toDateString();

        $tasks = Task::query()
            ->whereBelongsTo($request->user())
            ->open()
            ->whereIn('id', $request->validated('ids'))
            ->get();

        DB::transaction(fn () => $tasks->each(function (Task $task) use ($today) {
            $task->due_date = $today;
            if ($task->start_date?->toDateString() > $today) {
                $task->start_date = $today;
            }
            $task->save();
        }));

        return response()->json(['moved' => $tasks->count()]);
    }

    public function destroy(Task $task): Response
    {
        Gate::authorize('delete', $task);

        // The task, its work log and the reports that listed it change together or not at all.
        DB::transaction(fn () => $task->delete());

        return response()->noContent();
    }

    /**
     * Default ordering surfaces open work first, then the nearest deadlines.
     *
     * @param  Builder<Task>  $query
     */
    private function applySort(Builder $query, ?string $sort, ?string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if ($sort === 'priority') {
            $query->orderByPriority();
        } elseif ($sort !== null) {
            $query->orderBy($sort, $direction);
        } else {
            $closed = collect([TaskStatus::Completed, TaskStatus::Cancelled])
                ->map(fn (TaskStatus $s) => "'{$s->value}'")
                ->implode(',');
            $query->orderByRaw("CASE WHEN status IN ({$closed}) THEN 1 ELSE 0 END")
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date');
        }

        $query->orderByDesc('id');
    }
}
