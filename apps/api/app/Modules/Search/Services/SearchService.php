<?php

namespace App\Modules\Search\Services;

use App\Modules\Achievements\Models\Achievement;
use App\Modules\Blockers\Models\Blocker;
use App\Modules\Books\Models\Book;
use App\Modules\Goals\Models\Goal;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Planner\Models\Schedule;
use App\Modules\Reviews\Models\Review;
use App\Modules\Roadmap\Models\RoadmapItem;
use App\Modules\Settings\Services\SettingsRegistry;
use App\Modules\Suggestions\Enums\SuggestionStatus;
use App\Modules\Suggestions\Models\Suggestion;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use App\Shared\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SearchService
{
    public const PER_KIND = 5;

    public function __construct(private readonly SettingsRegistry $settings) {}

    public function for(User $user, string $query): array
    {
        $pattern = Like::pattern($query);
        $journal = $this->settings->resolve($user->settings)['journal']['searchable'];
        $may = fn (string $permission, callable $find) => $user->can($permission) ? $find($user, $pattern, $query) : [];

        return [
            ...$may('tasks.view', $this->tasks(...)),
            ...$may('goals.view', $this->goals(...)),
            ...$may('blockers.view', $this->blockers(...)),
            ...($journal ? $may('journal.view', $this->journal(...)) : []),
            ...$may('achievements.view', $this->achievements(...)),
            ...$may('books.view', $this->books(...)),
            ...$may('roadmap.view', $this->roadmap(...)),
            ...$may('suggestions.view', $this->suggestions(...)),
            ...$may('reviews.view', $this->reviews(...)),
            ...$may('planner.view_schedules', $this->schedules(...)),
        ];
    }

    private function achievements(User $user, string $pattern, string $query): array
    {
        return Achievement::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['title', 'description'], $pattern))
            ->latest('achieved_on')->limit(self::PER_KIND)->get()
            ->map(fn (Achievement $achievement) => $this->result('achievement', $achievement->id, $achievement->title, $achievement->description, $query, $achievement->achieved_on->toDateString(), $achievement->task_id))
            ->all();
    }

    private function books(User $user, string $pattern, string $query): array
    {
        return Book::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['title', 'author', 'notes'], $pattern))
            ->latest('updated_at')->limit(self::PER_KIND)->get()
            ->map(fn (Book $book) => $this->result('book', $book->id, $book->title, $book->author ?? $book->notes, $query, $book->finished_on?->toDateString()))
            ->all();
    }

    private function roadmap(User $user, string $pattern, string $query): array
    {
        return RoadmapItem::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['title', 'details', 'area'], $pattern))
            ->latest('updated_at')->limit(self::PER_KIND)->get()
            ->map(fn (RoadmapItem $item) => $this->result('roadmap', $item->id, $item->title, $item->details ?? $item->area, $query, $item->done_on?->toDateString()))
            ->all();
    }

    private function suggestions(User $user, string $pattern, string $query): array
    {
        return Suggestion::query()->whereBelongsTo($user)
            ->where('status', '!=', SuggestionStatus::Dismissed)
            ->where(fn (Builder $q) => Like::any($q, ['title', 'body'], $pattern))
            ->latest('updated_at')->limit(self::PER_KIND)->get()
            ->map(fn (Suggestion $suggestion) => $this->result('suggestion', $suggestion->id, $suggestion->title, $suggestion->body, $query, null, $suggestion->task_id))
            ->all();
    }

    private function reviews(User $user, string $pattern, string $query): array
    {
        return Review::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['wins', 'challenges', 'next_focus'], $pattern))
            ->latest('starts_on')->limit(self::PER_KIND)->get()
            ->map(fn (Review $review) => [
                ...$this->result(
                    'review',
                    $review->id,
                    $review->label(),
                    collect([$review->wins, $review->challenges, $review->next_focus])->first(fn (?string $text) => $text !== null && Str::contains($text, $query, true)),
                    $query,
                    $review->starts_on->toDateString(),
                ),
                'period' => $review->period->value,
            ])
            ->all();
    }

    private function schedules(User $user, string $pattern, string $query): array
    {
        return Schedule::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['name'], $pattern))
            ->orderBy('name')->limit(self::PER_KIND)->get()
            ->map(fn (Schedule $schedule) => $this->result('schedule', $schedule->id, $schedule->name, null, $query, null))
            ->all();
    }

    private function tasks(User $user, string $pattern, string $query): array
    {
        return Task::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['title', 'description'], $pattern))
            ->orderByRaw('completed_at IS NOT NULL')->latest('updated_at')
            ->limit(self::PER_KIND)->get()
            ->map(fn (Task $task) => $this->result('task', $task->id, $task->title, $task->description, $query, $task->due_date?->toDateString(), $task->id))
            ->all();
    }

    private function goals(User $user, string $pattern, string $query): array
    {
        return Goal::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['title', 'description'], $pattern))
            ->latest('updated_at')->limit(self::PER_KIND)->get()
            ->map(fn (Goal $goal) => $this->result('goal', $goal->id, $goal->title, $goal->description, $query, $goal->target_date?->toDateString()))
            ->all();
    }

    private function blockers(User $user, string $pattern, string $query): array
    {
        return Blocker::query()->whereBelongsTo($user)->with('task:id,title')
            ->where(fn (Builder $q) => Like::any($q, ['description'], $pattern))
            ->latest('updated_at')->limit(self::PER_KIND)->get()
            ->map(fn (Blocker $blocker) => $this->result('blocker', $blocker->id, $blocker->task->title ?? 'Blocker', $blocker->description, $query, null, $blocker->task_id))
            ->all();
    }

    private function journal(User $user, string $pattern, string $query): array
    {
        return JournalEntry::query()->whereBelongsTo($user)
            ->where(fn (Builder $q) => Like::any($q, ['body'], $pattern))
            ->latest('date')->limit(self::PER_KIND)->get()
            ->map(fn (JournalEntry $entry) => $this->result('journal', $entry->id, $entry->date->toFormattedDateString(), $entry->body, $query, $entry->date->toDateString()))
            ->all();
    }

    private function result(string $kind, int $id, string $title, ?string $text, string $query, ?string $date, ?int $taskId = null): array
    {
        $excerpt = $text === null ? null : Str::excerpt(Str::squish($text), $query, ['radius' => 60]);

        return [
            'kind' => $kind,
            'id' => $id,
            'title' => $title,
            'excerpt' => $excerpt === '' ? null : ($excerpt ?? Str::limit(Str::squish($text), 120)),
            'date' => $date,
            'task_id' => $taskId,
        ];
    }
}
