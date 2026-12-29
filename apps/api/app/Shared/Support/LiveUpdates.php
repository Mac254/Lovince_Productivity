<?php

namespace App\Shared\Support;

use App\Modules\Accounting\Models\Transaction;
use App\Modules\Clock\Models\FocusTimer;
use App\Modules\Goals\Models\Goal;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Planner\Models\TimeBlock;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Shared\Events\RecordsChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;

final class LiveUpdates
{
    public const AREAS = [
        'tasks' => [Task::class, TaskNote::class],
        'goals' => [Goal::class],
        'planner' => [TimeBlock::class],
        'money' => [Transaction::class],
        'journal' => [JournalEntry::class],
        'timer' => [FocusTimer::class],
    ];

    /** @var array<int, array<string, true>> */
    private array $pending = [];

    private bool $flushing = false;

    public function __construct(private readonly CircuitBreaker $breaker) {}

    public static function watch(): void
    {
        foreach (self::AREAS as $area => $models) {
            foreach ($models as $model) {
                $notify = fn (Model $record) => app(self::class)->changed($record->getAttribute('user_id'), $area);
                $model::saved($notify);
                $model::deleted($notify);
            }
        }
    }

    public function changed(mixed $userId, string $area): void
    {
        if (! is_int($userId) && ! ctype_digit((string) $userId)) {
            return;
        }

        $this->pending[(int) $userId][$area] = true;

        if (app()->runningInConsole()) {
            $this->flush();

            return;
        }

        if (! $this->flushing) {
            $this->flushing = true;
            app()->terminating(fn () => $this->flush());
        }
    }

    public function flush(): void
    {
        $pending = $this->pending;
        $this->pending = [];
        $this->flushing = false;

        if ($pending === [] || in_array(config('broadcasting.default'), [null, 'null'], true)) {
            return;
        }

        foreach ($pending as $userId => $areas) {
            $this->breaker->call(
                'broadcast',
                fn () => Event::dispatch((new RecordsChanged($userId, array_keys($areas)))->dontBroadcastToCurrentUser()),
                fn () => null,
            );
        }
    }
}
