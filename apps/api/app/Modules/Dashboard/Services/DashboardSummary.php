<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Achievements\Http\Resources\AchievementResource;
use App\Modules\Achievements\Models\Achievement;
use App\Modules\Blockers\Http\Resources\BlockerResource;
use App\Modules\Blockers\Models\Blocker;
use App\Modules\Clock\Services\FocusStats;
use App\Modules\Goals\Enums\GoalStatus;
use App\Modules\Goals\Enums\GoalTimeframe;
use App\Modules\Goals\Http\Resources\GoalResource;
use App\Modules\Goals\Models\Goal;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Metrics\Services\ActivityDays;
use App\Modules\Quotes\Http\Resources\QuoteResource;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Reviews\Services\ReviewPrompt;
use App\Modules\Tasks\Enums\TaskCategory;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Http\Resources\TaskResource;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TypeBreakdown;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DashboardSummary
{
    public function __construct(
        private readonly FocusStats $focus,
        private readonly ReviewPrompt $review,
        private readonly ActivityDays $activity,
    ) {}

    private const LIST_LIMIT = 8;

    public const WIDGETS = ['summary', 'plan', 'highlights', 'upcoming', 'activity', 'types', 'integration', 'goals', 'achievements', 'journal', 'blockers', 'quote'];

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        return array_merge(...array_map(fn (string $widget) => $this->widget($user, $widget), self::WIDGETS));
    }

    /**
     * @return array<string, mixed>
     */
    public function widget(User $user, string $widget): array
    {
        return match ($widget) {
            'summary' => $this->summary($user),
            'plan' => $this->plan($user),
            'highlights' => ['highlighted_tasks' => TaskResource::collection(
                $this->tasks($user)->where('is_highlighted', true)->where('status', '!=', TaskStatus::Cancelled)
                    ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")
                    ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('due_date')
                    ->limit(self::LIST_LIMIT)
                    ->get()
            )],
            'upcoming' => ['upcoming_tasks' => TaskResource::collection(
                $this->tasks($user)->open()
                    ->whereDate('due_date', '>', today())
                    ->whereDate('due_date', '<=', today()->addDays(14))
                    ->orderBy('due_date')
                    ->limit(self::LIST_LIMIT)
                    ->get()
            )],
            'activity' => ['recent_activity' => TaskResource::collection(
                $this->tasks($user)->latest('updated_at')->limit(self::LIST_LIMIT)->get()
            )],
            'types' => ['by_type' => TypeBreakdown::rows(
                $user,
                $this->tasks($user)->where('completed_at', '>=', today()->startOfWeek())->get(),
                $this->tasks($user)->open()->get(),
            )],
            'integration' => ['integration' => $this->integrationSummary($user)],
            'goals' => $this->goals($user),
            'achievements' => ['achievements' => [
                'this_week' => Achievement::query()->whereBelongsTo($user)->whereDate('achieved_on', '>=', today()->startOfWeek())->count(),
                'total' => Achievement::query()->whereBelongsTo($user)->count(),
                'latest' => AchievementResource::collection(
                    Achievement::query()->whereBelongsTo($user)->with('goal')->latest('achieved_on')->latest('id')->limit(3)->get()
                ),
            ]],
            'journal' => ['journal' => [
                'written_today' => JournalEntry::query()->whereBelongsTo($user)->whereDate('date', today())->exists(),
                'this_week' => JournalEntry::query()->whereBelongsTo($user)->whereDate('date', '>=', today()->startOfWeek())->whereDate('date', '<=', today()->endOfWeek())->count(),
            ]],
            'blockers' => ['open_blockers' => BlockerResource::collection(
                Blocker::query()->whereBelongsTo($user)->open()->with('task:id,title')->latest()->limit(5)->get()
            )],
            'quote' => ['quote' => ($quote = Quote::pickRandom()) ? QuoteResource::make($quote)->resolve() : null],
        };
    }

    private function tasks(User $user): Builder
    {
        return Task::query()->whereBelongsTo($user)->with(Task::RELATIONS);
    }

    private function planned(User $user): Builder
    {
        return $this->tasks($user)->open()->where(fn (Builder $q) => $q->whereDate('due_date', today())->orWhere('is_highlighted', true));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(User $user): array
    {
        $today = today();
        $weekStart = $today->copy()->startOfWeek();
        $weekEnd = $today->copy()->endOfWeek();
        $dueThisWeek = $this->tasks($user)
            ->whereDate('due_date', '>=', $weekStart)
            ->whereDate('due_date', '<=', $weekEnd)
            ->where('status', '!=', TaskStatus::Cancelled);
        $weekTotal = (clone $dueThisWeek)->count();
        $weekCompleted = (clone $dueThisWeek)->where('status', TaskStatus::Completed)->count();

        return [
            'date' => $today->toDateString(),
            'week' => ['start' => $weekStart->toDateString(), 'end' => $weekEnd->toDateString()],
            'focus' => $this->focus->today($user),
            'streak' => $this->activity->streak($user),
            'review' => $this->review->for($user),
            'stats' => [
                'due_today' => $this->tasks($user)->open()->whereDate('due_date', $today)->count(),
                'planned_today' => $this->planned($user)->count(),
                'planned_completed_today' => $this->tasks($user)->where('completed_at', '>=', $today)->where('status', TaskStatus::Completed)->count(),
                'planned_worked_today' => $this->planned($user)->whereHas('notes', fn (Builder $q) => $q->whereDate('logged_on', $today))->count(),
                'overdue' => $this->tasks($user)->open()->whereDate('due_date', '<', $today)->count(),
                'in_progress' => $this->tasks($user)->where('status', TaskStatus::InProgress)->count(),
                'open' => $this->tasks($user)->open()->count(),
                'completed_today' => $this->tasks($user)->where('completed_at', '>=', $today)->count(),
                'completed_this_week' => $this->tasks($user)->where('completed_at', '>=', $weekStart)->count(),
                'completed_total' => $this->tasks($user)->where('status', TaskStatus::Completed)->count(),
                'active_goals' => Goal::query()->whereBelongsTo($user)->where('status', GoalStatus::Active)->count(),
                'open_blockers' => Blocker::query()->whereBelongsTo($user)->open()->count(),
                'week_due_total' => $weekTotal,
                'week_due_completed' => $weekCompleted,
                'weekly_completion_rate' => $weekTotal > 0 ? (int) round($weekCompleted / $weekTotal * 100) : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function plan(User $user): array
    {
        $today = today();

        return [
            'today_tasks' => TaskResource::collection($this->tasks($user)->open()->whereDate('due_date', $today)->orderByPriority()->get()),
            'planned_tasks' => TaskResource::collection($this->planned($user)->orderByPriority()->orderBy('due_date')->get()),
            'overdue_tasks' => TaskResource::collection(
                $this->tasks($user)->open()->whereDate('due_date', '<', $today)->orderBy('due_date')->limit(self::LIST_LIMIT)->get()
            ),
            'completed_today_tasks' => TaskResource::collection($this->tasks($user)->where('completed_at', '>=', $today)->latest('completed_at')->get()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function goals(User $user): array
    {
        $active = fn () => Goal::query()->whereBelongsTo($user)->where('status', GoalStatus::Active)->withProgress();

        return [
            'weekly_goals' => GoalResource::collection($active()->where('timeframe', GoalTimeframe::Weekly)->orderBy('target_date')->get()),
            'active_goals' => GoalResource::collection(
                $active()->orderByRaw('CASE WHEN target_date IS NULL THEN 1 ELSE 0 END')->orderBy('target_date')->limit(5)->get()
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function integrationSummary(User $user): array
    {
        $base = fn (): Builder => Task::query()->whereBelongsTo($user);

        return [
            'development_completed' => $base()->where('category', TaskCategory::Development)->where('status', TaskStatus::Completed)->count(),
            'development_open' => $base()->where('category', TaskCategory::Development)->open()->count(),
            'integration_completed' => $base()->where('category', TaskCategory::Integration)->where('status', TaskStatus::Completed)->count(),
            'integration_pending' => TaskResource::collection(
                $base()
                    ->with(Task::RELATIONS)
                    ->where('category', TaskCategory::Integration)
                    ->open()
                    ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('due_date')
                    ->limit(self::LIST_LIMIT)
                    ->get()
            ),
        ];
    }
}
