<?php

namespace App\Modules\Chat\Services;

use App\Modules\Metrics\Services\MetricsService;
use App\Modules\Reports\Services\DailyReportGenerator;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use App\Shared\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class WorkAnswers
{
    private const NAMED = 5;

    private const TOP = 3;

    private const INSIGHTS = 4;

    private const TIME_ON = '/^how (?:long|much time|many hours) (?:did|have) i (?:spend |spent |work |worked |put )?(?:in )?on (.+?)(?: (?:today|yesterday|this \w+|last .+|in \w+(?: \d{4})?))?$/';

    private const MONEY = 'spen[dt]|spending|expenses?|money|cash|income|earn(?:ed)?|budgets?|balances?|owe[sd]?|debts?|paid|pay|cost|afford|saved?|savings';

    private const REPORT = 'reports?|summary|summari[sz]e|recap|analysis|analy[sz]e|analytics|insights?|trends?|progress|productive|productivity|overview|compare|stats|statistics|performance|performing';

    public function __construct(
        private readonly MetricsService $metrics,
        private readonly DailyReportGenerator $reports,
        private readonly MoneyAnswers $money,
    ) {}

    public static function isRequest(string $text): bool
    {
        $said = Words::plain($text);
        $about = preg_match('/\b(?:my|me|i|todays?|yesterdays?|daily|week(?:ly|s)?|month(?:ly|s)?|year(?:ly|s)?|last \d+ days)\b/', $said) === 1;
        $topic = '(?:'.self::REPORT.')';

        return preg_match('/^(?:please |can you |could you |kindly )*(?:give|show|make|generate|create|prepare|write|tell|do|get|help me with|analy[sz]e|summari[sz]e|recap|compare)\b.*\b(?:'.self::REPORT.'|week|day|month)\b/', $said) === 1 && $about && ! str_contains($said, 'journal')
            || preg_match("/^(?:my |the |todays |yesterdays |daily |weekly |monthly |yearly |this (?:week|month|year)s? |last (?:week|month|year)s? )*{$topic}(?: (?:of|for|on|about) .{1,40}| (?:today|yesterday|this .+|last .+))?$/", $said) === 1
            || preg_match('/^(?:my |the )?(?:yesterdays|todays|unfinished|overdue|pending|remaining) (?:tasks|work)$/', $said) === 1;
    }

    public function answer(User $user, string $question, Carbon $today, bool $money): ?string
    {
        $asked = Words::plain($question);
        $is = fn (string $pattern) => preg_match("/\\b(?:{$pattern})\\b/", $asked) === 1;
        $period = Period::of($asked, $today, match (true) {
            $is(self::MONEY) => 'this month',
            $is('trends?|insights?|analysis|analy[sz]e|productive|productivity') => 'this week',
            default => 'today',
        });
        if ($period === null) {
            return null;
        }

        if (preg_match(self::TIME_ON, $asked, $match)) {
            return $this->timeOn($user, $match[1], $period);
        }
        if ($is(self::MONEY)) {
            return $is('reports?|summary|overview') && $money && $user->can('accounting.view') ? $this->moneyReport($user, $period, $today) : null;
        }

        return match (true) {
            $is('make|generate|create|prepare|write') && $is('reports?') && $period['from']->isSameDay($period['to']) => $this->saveReport($user, $period, $money),
            $is('overdue') => $this->overdue($user, $today),
            preg_match('/^(?:what about )?(?:my |the )?(?:yesterdays|unfinished|pending|remaining) (?:tasks|work)$/', $asked) === 1,
            $is('(?:didnt|did not|not) (?:i )?(?:finish|do|complete)|unfinished') => $this->unfinished($user, $today),
            preg_match('/\b(?:whats|what is|what are|what do i|what should i|what else|anything|show)\b.*\b(?:left|next|remaining|planned|plan|to do|todo|pending|do now|do today|today)\b|^(?:my |the )?todays (?:tasks|work)$/', $asked) === 1 && ! $is(self::REPORT) => $this->left($user, $today),
            $is('what (?:did|have) i (?:do|done|finish|finished|complete|completed|get done|work on|worked on|achieved?|been doing)|what i did|how many (?:tasks|things)|how (?:was|is|did|am|was|has|were) (?:my|i|the)\b.*'),
            $is(self::REPORT),
            self::isRequest($question) => $this->summary($user, $period, $money),
            default => null,
        };
    }

    public function open(User $user, Carbon $day): Collection
    {
        return Task::query()->whereBelongsTo($user)->open()->whereDate('due_date', $day)->orderBy('id')->pluck('title');
    }

    public function carried(User $user, Carbon $today): Builder
    {
        return Task::query()->whereBelongsTo($user)->open()->whereNull('habit')->whereDate('due_date', $today->copy()->subDay())->orderBy('id');
    }

    public function finished(User $user, Carbon $from, Carbon $to): Builder
    {
        return Task::query()->whereBelongsTo($user)->where('status', TaskStatus::Completed)
            ->whereBetween('completed_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
    }

    public static function length(int $minutes): string
    {
        return trim(($minutes >= 60 ? intdiv($minutes, 60).'h ' : '').($minutes % 60 ? ($minutes % 60).'m' : '')) ?: '0m';
    }

    public static function names(Collection $titles): string
    {
        $titles = $titles->map(fn (string $title) => Str::limit($title, 70));
        $more = $titles->count() - self::NAMED;

        return Arr::join([...$titles->take(self::NAMED), ...($more > 0 ? ["{$more} more"] : [])], ', ', ' and ');
    }

    private function left(User $user, Carbon $today): string
    {
        $titles = $this->open($user, $today);
        $answer = $titles->isEmpty()
            ? 'Nothing is left for today.'
            : 'You have '.$this->things($titles->count()).' left today: '.self::names($titles).'.';

        return $answer.$this->fromYesterday($user, $today);
    }

    public function fromYesterday(User $user, Carbon $today): string
    {
        $count = $this->carried($user, $today)->count();

        return $count ? ' '.ucfirst($this->things($count)).' from yesterday '.($count === 1 ? 'is' : 'are').' still open. Say “move them to today” and I’ll bring them over.' : '';
    }

    private function unfinished(User $user, Carbon $today): string
    {
        $done = $this->finished($user, $today->copy()->subDay(), $today->copy()->subDay())->count();
        $titles = $this->carried($user, $today)->pluck('title');

        return "You finished {$this->things($done)} yesterday. ".($titles->isEmpty()
            ? 'Nothing was left open.'
            : 'Still open: '.self::names($titles).'. Say “move them to today” and I’ll bring them over.');
    }

    private function overdue(User $user, Carbon $today): string
    {
        $titles = Task::query()->whereBelongsTo($user)->open()->whereDate('due_date', '<', $today)->orderBy('due_date')->pluck('title');

        return $titles->isEmpty() ? 'Nothing is overdue.' : ucfirst($this->things($titles->count())).' overdue: '.self::names($titles).'.';
    }

    private function timeOn(User $user, string $name, array $period): string
    {
        $like = Like::pattern($name);
        $logged = (int) TaskNote::query()->whereBelongsTo($user)
            ->whereDate('logged_on', '>=', $period['from'])->whereDate('logged_on', '<=', $period['to'])
            ->where(fn ($query) => $query->where(fn ($q) => Like::any($q, ['body'], $like))
                ->orWhereIn('task_id', Task::query()->whereBelongsTo($user)->where(fn ($q) => Like::any($q, ['title'], $like))->select('id')))
            ->sum('minutes');
        $tracked = $user->can('tracker.view') ? (int) round($this->tracked($user, $period)
            ->filter(fn (int $seconds, string $project) => str_contains(Words::plain($project), $name))->sum() / 60) : 0;
        $label = $period['label'];

        return match (true) {
            $logged === 0 && $tracked === 0 => "I have no time recorded on {$name} {$label}.",
            $tracked === 0 => 'You logged '.self::length($logged)." on {$name} {$label}.",
            $logged === 0 => 'Your computer shows '.self::length($tracked)." on {$name} {$label}. None of it is in the work log.",
            default => 'You logged '.self::length($logged)." on {$name} {$label}. Your computer shows ".self::length($tracked).'.',
        };
    }

    private function moneyReport(User $user, array $period, Carbon $today): ?string
    {
        return implode("\n\n", array_filter([
            $this->money->answer($user, "how much did i earn {$period['label']}", $today),
            $this->money->answer($user, "how much did i spend {$period['label']}", $today),
            $this->money->answer($user, 'what are my balances', $today),
        ])) ?: null;
    }

    private function saveReport(User $user, array $period, bool $money): string
    {
        abort_unless($user->can('reports.generate'), 403, 'Your account doesn’t have access to reports.');
        $this->reports->generate($user, $period['from']);

        return 'Your report for '.$period['from']->format('l j F')." is saved in Reports.\n\n".$this->summary($user, $period, $money);
    }

    private function summary(User $user, array $period, bool $money): string
    {
        ['from' => $from, 'to' => $to, 'label' => $label] = $period;
        $days = (int) $from->diffInDays($to) + 1;
        $before = [$from->copy()->subDays($days), $from->copy()->subDay()];
        $done = $this->finished($user, $from, $to)->with('type:id,name')->orderBy('completed_at')->get();
        $routine = $done->whereNotNull('habit')->count();
        $previous = $this->finished($user, ...$before)->count();
        $minutes = $this->logged($user, $from, $to);

        $lines = [ucfirst($label).' you finished '.$this->things($done->count())
            .($routine ? ", {$routine} of them routine" : '')
            .$this->change($done->count(), $previous, $days).'.'];
        $lines[] = match (true) {
            $done->isEmpty() => null,
            $days === 1 => 'Done: '.self::names($done->pluck('title')).'.',
            default => $this->most('Top types: ', $done->whereNotNull('task_type_id')->countBy(fn (Task $task) => $task->type->name)->sortDesc(), fn (int $count) => (string) $count),
        };
        $lines[] = $minutes ? 'You logged '.self::length($minutes).' of work'.($days > 1 ? ', about '.self::length((int) round($minutes / $days)).' a day' : '').'.' : null;
        $lines[] = $user->can('tracker.view')
            ? $this->most('On the computer, most time went to ', $this->tracked($user, $period), fn (int $seconds) => self::length((int) round($seconds / 60)))
            : null;
        $lines[] = $money && ! str_starts_with($label, 'on ') && $user->can('accounting.view') ? $this->money->answer($user, "how much did i spend {$label}", today()) : null;
        $lines[] = $to->isToday() ? $this->waiting($user, $to) : null;
        $lines[] = $days > 1 && $to->isToday() && $user->can('metrics.view') ? $this->insights($user, $days) : null;

        return implode("\n\n", array_filter($lines));
    }

    private function insights(User $user, int $days): ?string
    {
        $range = $days <= 7 ? 7 : ($days <= 31 ? 30 : 90);
        $texts = collect($this->metrics->for($user, $range)['insights'])->whereNotIn('key', ['pace', 'overdue', 'category'])->pluck('text')->take(self::INSIGHTS);

        return $texts->isEmpty() ? null : 'What stands out: '.$texts->implode(' ');
    }

    private function waiting(User $user, Carbon $today): ?string
    {
        $open = $this->open($user, $today)->count();
        $carried = $this->carried($user, $today)->count();

        return $open + $carried === 0 ? null : 'Still open: '.Arr::join(array_filter([
            $open ? "{$open} for today" : null,
            $carried ? "{$carried} from yesterday" : null,
        ]), ', ', ' and ').'.';
    }

    private function change(int $count, int $previous, int $days): string
    {
        $span = $days === 1 ? 'the day before' : "the {$days} days before";

        return match (true) {
            $previous === 0 => '',
            $count === $previous => ", the same as {$span}",
            default => ($count > $previous ? ', up from ' : ', down from ')."{$previous} {$span}",
        };
    }

    private function most(string $lead, Collection $amounts, callable $show): ?string
    {
        return $amounts->isEmpty() ? null : $lead.Arr::join(
            $amounts->take(self::TOP)->map(fn (int $amount, string $name) => "{$name} ({$show($amount)})")->values()->all(), ', ', ' and ',
        ).'.';
    }

    private function tracked(User $user, array $period): Collection
    {
        return TrackedTime::query()->whereBelongsTo($user)->where('kind', 'project')
            ->whereDate('date', '>=', $period['from'])->whereDate('date', '<=', $period['to'])
            ->groupBy('name')->selectRaw('name, SUM(seconds) AS total')->orderByDesc('total')->pluck('total', 'name')
            ->map(fn ($seconds) => (int) $seconds)->filter(fn (int $seconds) => $seconds >= 60);
    }

    private function logged(User $user, Carbon $from, Carbon $to): int
    {
        return (int) TaskNote::query()->whereBelongsTo($user)
            ->whereDate('logged_on', '>=', $from)->whereDate('logged_on', '<=', $to)->sum('minutes');
    }

    private function things(int $count): string
    {
        return match ($count) {
            0 => 'nothing',
            1 => '1 thing',
            default => "{$count} things",
        };
    }
}
