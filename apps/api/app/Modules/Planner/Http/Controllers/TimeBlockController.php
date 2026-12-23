<?php

namespace App\Modules\Planner\Http\Controllers;

use App\Modules\Planner\Http\Requests\TimeBlockRequest;
use App\Modules\Planner\Http\Resources\TimeBlockResource;
use App\Modules\Planner\Models\TimeBlock;
use App\Shared\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TimeBlockController extends Controller
{
    private const MAX_RANGE_DAYS = 41;

    public function index(Request $request): AnonymousResourceCollection
    {
        $range = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        if (isset($range['from']) && Carbon::parse($range['from'])->diffInDays($range['to']) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['to' => 'Pick a range of at most six weeks.']);
        }
        $from = $range['from'] ?? $range['date'] ?? today()->toDateString();
        $to = $range['to'] ?? $from;

        return TimeBlockResource::collection(
            TimeBlock::query()
                ->whereBelongsTo($request->user())
                ->whereDate('date', '>=', $from)
                ->whereDate('date', '<=', $to)
                ->select('time_blocks.*')
                ->selectRaw('exists(select 1 from task_notes where task_notes.task_id = time_blocks.task_id and date(task_notes.logged_on) = date(time_blocks.date)) as logged')
                ->with(TimeBlockResource::TASK)
                ->orderBy('date')
                ->orderBy('start_minute')
                ->get()
        );
    }

    public function store(TimeBlockRequest $request): JsonResponse
    {
        $block = $request->user()->timeBlocks()->create($request->blockData());

        return TimeBlockResource::make($block->load(TimeBlockResource::TASK))->response()->setStatusCode(201);
    }

    public function update(TimeBlockRequest $request, TimeBlock $block): TimeBlockResource
    {
        $block->update($request->blockData());

        return TimeBlockResource::make($block->load(TimeBlockResource::TASK));
    }

    public function destroy(TimeBlock $block): Response
    {
        Gate::authorize('delete', $block);
        $block->delete();

        return response()->noContent();
    }
}
