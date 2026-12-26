<?php

namespace App\Modules\Tracker\Services;

use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use Illuminate\Support\Collection;

class TrackedSummary
{
    private const GROUPS = [
        'work' => ['project', 'unsorted'],
        'reading' => ['book', 'document', 'browsing'],
        'listening' => ['podcast', 'music'],
    ];

    public function for(User $user, string $from, string $to): array
    {
        $rows = TrackedTime::query()->whereBelongsTo($user)
            ->where('date', '>=', $from)
            ->where('date', '<=', $to)
            ->get();
        $group = fn (string $name) => $rows->whereIn('kind', self::GROUPS[$name]);

        return [
            'total' => $this->minutes($group('work')->merge($group('reading'))),
            'listening_total' => $this->minutes($group('listening')),
            'work' => $this->items($group('work')),
            'reading' => $this->items($group('reading')),
            'listening' => $this->items($group('listening')),
            'synced_at' => TrackedTime::query()->whereBelongsTo($user)->latest('updated_at')->first()?->updated_at?->toIso8601String(),
        ];
    }

    private function items(Collection $rows): array
    {
        return $rows->groupBy(fn (TrackedTime $row) => "{$row->kind}|{$row->name}")
            ->map(fn (Collection $same) => [
                'kind' => $same->first()->kind,
                'name' => $same->first()->name,
                'detail' => $same->first()->detail,
                'minutes' => $this->minutes($same),
                'logged' => $same->contains(fn (TrackedTime $row) => $row->book_reading_id !== null),
            ])
            ->filter(fn (array $item) => $item['minutes'] > 0)
            ->sortBy([['minutes', 'desc'], ['name', 'asc']])
            ->values()->all();
    }

    private function minutes(Collection $rows): int
    {
        return (int) round($rows->sum('seconds') / 60);
    }
}
