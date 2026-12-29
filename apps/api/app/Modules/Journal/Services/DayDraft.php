<?php

namespace App\Modules\Journal\Services;

use App\Modules\Accounting\Enums\TransactionStatus;
use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\Transaction;
use App\Modules\Planner\Models\TimeBlock;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class DayDraft
{
    private const SECTIONS = ['Morning', 'Work', 'Reading', 'Afternoon', 'Chores', 'Money', 'Evening'];

    private const TYPED = ['chores' => 'Chores', 'read' => 'Reading', 'reading' => 'Reading'];

    private const NOON = 720;

    private const LATE = 1020;

    private const SHORTEST_PROJECT = 300;

    private const MOMENT = 10;

    private const UNFINISHED = '/\\b(?:still|not (?:yet |)(?:finished|done)|in progress|ongoing)\\b/i';

    private const CLOSING = "## Three good things\n1. \n2. \n3. \n---\n## Belief check\n- What did I believe today because someone I like said it?";

    public function for(User $user, Carbon $day): string
    {
        $start = $day->copy()->startOfDay();
        $end = $start->copy()->endOfDay();
        $sections = array_fill_keys(self::SECTIONS, []);

        foreach ($this->tasks($user, $start, $end) as [$section, $line]) {
            $sections[$section][] = $line;
        }
        $projects = $this->projects($user, $start);
        if ($projects) {
            $sections['Work'][] = '- **Time tracked:** '.Arr::join($projects, ', ', ' and ').'.';
        }
        if ($user->can('accounting.view')) {
            $sections['Money'] = $this->money($user, $start);
        }

        $filled = array_filter($sections);
        if (! $filled) {
            return '';
        }

        return collect(['# '.$start->format('l, j F')])
            ->concat(collect($filled)->map(fn (array $lines, string $name) => "## {$name}\n".implode("\n", $lines)))
            ->push(self::CLOSING)
            ->implode("\n---\n");
    }

    /**
     * @return Collection<int, array{0: string, 1: string}>
     */
    private function tasks(User $user, Carbon $start, Carbon $end): Collection
    {
        $notes = TaskNote::query()->whereBelongsTo($user)->whereDate('logged_on', $start)->orderBy('id')->get()->groupBy('task_id');
        $blocks = TimeBlock::query()->whereBelongsTo($user)->whereDate('date', $start)->whereNotNull('task_id')
            ->orderBy('start_minute')->get()->groupBy('task_id');

        return Task::query()->whereBelongsTo($user)->with('type:id,name')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('status', TaskStatus::Completed)->whereBetween('completed_at', [$start, $end]))
                ->orWhereIn('id', $notes->keys()))
            ->get()
            ->map(function (Task $task) use ($notes, $blocks, $start, $end) {
                $own = $blocks->get($task->id, collect());
                $minute = $own->first()?->start_minute ?? ($task->completed_at?->between($start, $end) ? $task->completed_at->hour * 60 + $task->completed_at->minute : self::NOON);
                $finished = $task->status === TaskStatus::Completed && $task->completed_at?->between($start, $end);
                $open = ! in_array($task->status, [TaskStatus::Completed, TaskStatus::Cancelled], true);

                return [$minute, $this->section($task, $minute), $this->line($task, $own, $notes->get($task->id, collect()), (bool) $finished, $open)];
            })
            ->sortBy(0)
            ->map(fn (array $row) => [$row[1], $row[2]])
            ->values();
    }

    private function section(Task $task, int $minute): string
    {
        $type = Str::lower((string) $task->type?->name);
        if (isset(self::TYPED[$type])) {
            return self::TYPED[$type];
        }
        if ($task->goal_id || $task->type) {
            return 'Work';
        }

        return $minute < self::NOON ? 'Morning' : ($minute < self::LATE ? 'Afternoon' : 'Evening');
    }

    /**
     * @param  Collection<int, TimeBlock>  $blocks
     * @param  Collection<int, TaskNote>  $notes
     */
    private function line(Task $task, Collection $blocks, Collection $notes, bool $finished, bool $open): string
    {
        $times = $blocks->isEmpty() ? '' : ' ('.Arr::join($blocks->map(fn (TimeBlock $b) => $this->range($b->start_minute, $b->start_minute + $b->minutes))->all(), ', ', ' and ').')';
        $detail = $notes->pluck('body')->map(fn (string $body) => Str::finish(trim($body), '.'))->implode(' ');
        if ($detail === '' && $finished && $task->description) {
            $detail = Str::finish(trim($task->description), '.');
        }
        if ($open && ! preg_match(self::UNFINISHED, $detail)) {
            $detail = trim($detail.' Still in progress.');
        }

        return $detail === '' ? "- **{$task->title}{$times}.**" : "- **{$task->title}{$times}:** {$detail}";
    }

    private function range(int $from, int $to): string
    {
        if ($to - $from <= self::MOMENT) {
            return $this->clock($from, true);
        }
        $same = ($from < self::NOON) === ($to % 1440 < self::NOON);

        return $same ? $this->clock($from, false).'–'.$this->clock($to, true) : $this->clock($from, true).'–'.$this->clock($to, true);
    }

    private function clock(int $minute, bool $meridiem): string
    {
        $minute %= 1440;
        $hour = intdiv($minute, 60) % 12 ?: 12;

        return sprintf('%d:%02d', $hour, $minute % 60).($meridiem ? ($minute < self::NOON ? ' am' : ' pm') : '');
    }

    /**
     * @return list<string>
     */
    private function projects(User $user, Carbon $start): array
    {
        return TrackedTime::query()->whereBelongsTo($user)->where('kind', 'project')->whereDate('date', $start)
            ->where('seconds', '>=', self::SHORTEST_PROJECT)->orderByDesc('seconds')->get()
            ->map(fn (TrackedTime $time) => "{$time->name} ({$this->length($time->seconds)})")->all();
    }

    private function length(int $seconds): string
    {
        $minutes = (int) round($seconds / 60);

        return trim(($minutes >= 60 ? intdiv($minutes, 60).'h ' : '').($minutes % 60 ? ($minutes % 60).'m' : ''));
    }

    /**
     * @return list<string>
     */
    private function money(User $user, Carbon $start): array
    {
        return Transaction::query()->whereBelongsTo($user)->whereDate('date', $start)->whereNull('voided_at')
            ->whereIn('status', [TransactionStatus::Posted, TransactionStatus::Reconciled])
            ->whereIn('type', [TransactionType::Expense, TransactionType::Income, TransactionType::Refund])
            ->orderBy('id')->get()
            ->map(function (Transaction $tx) {
                $label = trim((string) $tx->description) ?: ($tx->type === TransactionType::Expense ? 'Spent' : 'Received');
                $amount = 'KES '.number_format($tx->amount / 100, $tx->amount % 100 ? 2 : 0);

                return "- **{$label}:** ".($tx->type === TransactionType::Expense ? $amount : "{$amount} received").'.';
            })
            ->all();
    }
}
