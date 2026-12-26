<?php

namespace App\Modules\Tracker\Actions;

use App\Modules\Books\Models\Book;
use App\Modules\Books\Models\BookReading;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Tracker\Services\Shelf;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportTrackedTime
{
    public const KINDS = ['project', 'unsorted', 'browsing', 'document', 'podcast', 'music'];

    private const SHORTEST_SITTING = 300;

    public function handle(User $user, array $days): int
    {
        return DB::transaction(function () use ($user, $days) {
            $shelf = Shelf::of($user);

            return collect($days)->sum(fn (array $day) => $this->importDay($user, $shelf, $day['date'], $day['entries']));
        });
    }

    private function importDay(User $user, Shelf $shelf, string $date, array $entries): int
    {
        $rows = [];
        foreach ($entries as $entry) {
            $row = $this->describe($shelf, $entry);
            $key = "{$row['kind']}|{$row['name']}";
            $row['seconds'] += $rows[$key]['seconds'] ?? 0;
            $rows[$key] = $row;
        }

        $kept = [];
        foreach ($rows as $row) {
            $tracked = TrackedTime::query()->whereBelongsTo($user)
                ->where(['date' => $date, 'kind' => $row['kind'], 'name' => $row['name']])
                ->firstOrNew();
            $tracked->fill([...collect($row)->except('book')->all(), 'date' => $date]);
            $tracked->user()->associate($user)->setUpdatedAt(now())->save();
            $kept[] = $tracked->id;

            if ($row['book'] && $row['seconds'] >= self::SHORTEST_SITTING) {
                $this->log($user, $row['book'], $tracked);
            }
        }

        TrackedTime::query()->whereBelongsTo($user)->where('date', $date)->whereNotIn('id', $kept)->delete();

        return count($kept);
    }

    private function describe(Shelf $shelf, array $entry): array
    {
        $seconds = (int) $entry['seconds'];
        $name = Str::limit($entry['name'], 200, '');
        $kind = $entry['kind'];

        if ($kind === 'document') {
            $book = $shelf->book($name);

            return $book
                ? ['kind' => 'book', 'name' => $book->title, 'detail' => $book->author, 'seconds' => $seconds, 'book' => $book]
                : ['kind' => 'document', 'name' => 'Other documents', 'detail' => null, 'seconds' => $seconds, 'book' => null];
        }

        if ($kind === 'podcast' || $kind === 'music') {
            $channel = $entry['detail'] ?? null;
            $podcast = $shelf->podcast($channel);
            if ($podcast || $kind === 'podcast') {
                return ['kind' => 'podcast', 'name' => $name, 'detail' => $podcast?->title ?? ($channel ? Str::limit($channel, 200, '') : null), 'seconds' => $seconds, 'book' => $podcast];
            }

            return ['kind' => 'music', 'name' => 'Music and short clips', 'detail' => null, 'seconds' => $seconds, 'book' => null];
        }

        return ['kind' => $kind, 'name' => $name, 'detail' => null, 'seconds' => $seconds, 'book' => null];
    }

    private function log(User $user, Book $book, TrackedTime $tracked): void
    {
        $minutes = (int) round($tracked->seconds / 60);

        if ($tracked->logged_minutes !== null) {
            $reading = $tracked->reading;
            if ($reading && $reading->minutes === $tracked->logged_minutes && $minutes !== $tracked->logged_minutes) {
                $reading->update(['minutes' => $minutes]);
                $tracked->forceFill(['logged_minutes' => $minutes])->save();
            }

            return;
        }

        if ($this->loggedByHand($user, $book, $tracked->date)) {
            return;
        }

        $reading = new BookReading([
            'read_on' => $tracked->date,
            'episode' => $tracked->kind === 'podcast' ? $tracked->name : null,
            'minutes' => $minutes,
        ]);
        $reading->user()->associate($user);
        $reading->book()->associate($book);
        $reading->save();

        $tracked->forceFill(['book_reading_id' => $reading->id, 'logged_minutes' => $minutes])->save();
    }

    private function loggedByHand(User $user, Book $book, string $date): bool
    {
        return BookReading::query()->whereBelongsTo($user)->whereBelongsTo($book)
            ->whereDate('read_on', $date)
            ->whereNotIn('id', TrackedTime::query()->whereBelongsTo($user)->whereNotNull('book_reading_id')->select('book_reading_id'))
            ->exists();
    }
}
