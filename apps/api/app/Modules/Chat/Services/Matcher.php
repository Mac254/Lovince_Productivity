<?php

namespace App\Modules\Chat\Services;

use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class Matcher
{
    private const CLOSE_ENOUGH = 0.5;

    public function open(User $user, string $title, Carbon $date): Collection
    {
        $said = Words::key($title);
        if (! $said) {
            return collect();
        }

        $day = $date->toDateString();

        return Task::query()->whereBelongsTo($user)->open()
            ->where(fn ($query) => $query->whereNull('habit')->orWhereDate('due_date', $day))
            ->get()
            ->map(fn (Task $task) => ['task' => $task, 'score' => $this->score($said, Words::key($task->title))])
            ->filter(fn (array $match) => $match['score'] >= self::CLOSE_ENOUGH)
            ->sortBy(fn (array $match) => $this->distance($match['task'], $date))
            ->unique(fn (array $match) => Words::plain($match['task']->title))
            ->pipe(fn (Collection $matches) => $matches->where('score', $matches->max('score')))
            ->pluck('task')
            ->values();
    }

    public function alreadyDone(User $user, string $title, Carbon $date): bool
    {
        $said = Words::key($title);

        return $said && Task::query()->whereBelongsTo($user)
            ->where('status', TaskStatus::Completed)
            ->whereBetween('completed_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->pluck('title')
            ->contains(fn (string $done) => $this->score($said, Words::key($done)) === 1.0);
    }

    private function score(array $said, array $known): float
    {
        $shared = count(array_intersect($said, $known));
        $smaller = min(count($said), count($known));
        $all = count(array_unique([...$said, ...$known]));
        if ($shared === 0 || $shared < $smaller || ($shared < 2 && $all > 1)) {
            return 0.0;
        }

        return (float) ($shared / $all);
    }

    private function distance(Task $task, Carbon $date): int
    {
        return $task->due_date ? (int) abs($task->due_date->copy()->startOfDay()->diffInDays($date)) : PHP_INT_MAX;
    }
}
