<?php

namespace App\Modules\Chat\Services;

use App\Modules\Journal\Services\DayContext;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class JournalDraft
{
    private const NOTE_LENGTH = 400;

    private const SHORTEST_PROJECT = 300;

    public function __construct(private readonly DayContext $context) {}

    public function for(User $user, Carbon $day): string
    {
        $context = $this->context->for($user, $day);
        $done = array_values(array_unique(array_column($context['completed'], 'title')));
        $notes = collect($context['work_log'])->pluck('body')
            ->reject(fn (string $body) => collect($done)->contains(fn (string $title) => Str::startsWith($body, $title)))
            ->map(fn (string $body) => Str::limit(trim($body), self::NOTE_LENGTH));
        $projects = TrackedTime::query()->whereBelongsTo($user)->where('kind', 'project')->whereDate('date', $day)
            ->where('seconds', '>=', self::SHORTEST_PROJECT)->orderByDesc('seconds')->get()
            ->map(fn (TrackedTime $time) => "{$time->name} ({$this->length($time->seconds)})")->all();

        return collect([
            $done ? 'Done: '.implode('; ', $done).'.' : null,
            ...$notes,
            $projects ? 'Time on '.Arr::join($projects, ', ', ' and ').'.' : null,
        ])->filter()->implode("\n\n");
    }

    private function length(int $seconds): string
    {
        $minutes = (int) round($seconds / 60);

        return trim(($minutes >= 60 ? intdiv($minutes, 60).'h ' : '').($minutes % 60 ? ($minutes % 60).'m' : ''));
    }
}
