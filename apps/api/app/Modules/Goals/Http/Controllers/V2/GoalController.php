<?php

namespace App\Modules\Goals\Http\Controllers\V2;

use App\Modules\Goals\Enums\GoalStatus;
use App\Modules\Goals\Enums\GoalTimeframe;
use App\Modules\Goals\Models\Goal;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GoalController extends Controller
{
    private const PER_PAGE = 50;

    private const PROGRESS_BATCH = 100;

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::enum(GoalStatus::class)],
            'timeframe' => ['sometimes', 'nullable', Rule::enum(GoalTimeframe::class)],
            'year' => ['sometimes', 'nullable', 'integer', 'between:2000,2100'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:512'],
        ]);

        $page = Goal::query()
            ->whereBelongsTo($request->user())
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when($filters['timeframe'] ?? null, fn ($q, string $timeframe) => $q->where('timeframe', $timeframe))
            ->when($filters['year'] ?? null, fn ($q, int $year) => $q->where(fn ($q) => $q
                ->whereYear('target_date', $year)
                ->orWhere(fn ($q) => $q->whereNull('target_date')->whereYear('created_at', $year))))
            ->orderBy('id', 'desc')
            ->cursorPaginate(self::PER_PAGE, ['id', 'title', 'description', 'status', 'timeframe', 'tone', 'start_date', 'target_date', 'created_at', 'updated_at']);

        return response()->json([
            'data' => collect($page->items())->map(fn (Goal $goal) => [
                'id' => $goal->id,
                'title' => $goal->title,
                'description' => $goal->description,
                'status' => $goal->status,
                'timeframe' => $goal->timeframe,
                'tone' => $goal->tone,
                'start_date' => $goal->start_date?->toDateString(),
                'target_date' => $goal->target_date?->toDateString(),
                'created_at' => $goal->created_at?->toIso8601String(),
                'updated_at' => $goal->updated_at?->toIso8601String(),
            ])->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function progress(Request $request): JsonResponse
    {
        $input = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::PROGRESS_BATCH],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $goals = Goal::query()->whereBelongsTo($request->user())->whereKey($input['ids'])->withProgress()->get();

        return response()->json(['data' => $goals->mapWithKeys(fn (Goal $goal) => [$goal->id => [
            'progress' => $goal->progress(),
            'tasks_count' => (int) ($goal->eligible_tasks_count ?? 0),
            'completed_tasks_count' => (int) ($goal->completed_tasks_count ?? 0),
        ]])]);
    }
}
