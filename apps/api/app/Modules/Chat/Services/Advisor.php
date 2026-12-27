<?php

namespace App\Modules\Chat\Services;

use App\Modules\Accounting\Enums\AccountType;
use App\Modules\Accounting\Enums\TransactionStatus;
use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\Category;
use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Accounting\Models\Transaction;
use App\Modules\Books\Enums\BookKind;
use App\Modules\Books\Models\Book;
use App\Modules\Goals\Models\Goal;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskType;
use App\Modules\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class Advisor
{
    public const TYPE_CONFIDENCE = 0.8;

    public const CATEGORY_CONFIDENCE = 0.5;

    public const GOAL_CONFIDENCE = 0.8;

    public const GOAL_TYPE_SHARE = 0.9;

    public const GOAL_TYPED_TASKS = 5;

    private const EXAMPLE_WEIGHT = 3;

    private const SEEN_BEFORE = 2;

    private const EVERYDAY = ['lunch', 'fare', 'airtime', 'rent', 'food', 'breakfast', 'supper', 'dinner', 'groceries', 'shopping', 'snacks', 'tokens', 'electricity', 'taxi', 'matatu', 'fuel', 'parking'];

    public function __construct(private readonly Examples $examples = new Examples) {}

    public function taskType(User $user, string $title): ?array
    {
        $examples = Task::query()->whereBelongsTo($user)
            ->where('status', '!=', TaskStatus::Cancelled)
            ->whereNotNull('task_type_id')
            ->distinct()->toBase()->get(['title', 'task_type_id'])
            ->map(fn (object $task) => [$task->title, $task->task_type_id])
            ->concat($this->examples->labelled('task_types', TaskType::query()->whereBelongsTo($user)->pluck('name', 'id'), self::EXAMPLE_WEIGHT));

        $guess = (new Learner($examples))->guess($title, self::TYPE_CONFIDENCE) ?? $this->goalType($user, $title);

        return $guess ? TaskType::query()->whereBelongsTo($user)->find($guess)?->only(['id', 'name']) : null;
    }

    private function goalType(User $user, string $title): ?int
    {
        $tasks = Task::query()->whereBelongsTo($user)
            ->where('status', '!=', TaskStatus::Cancelled)
            ->whereNotNull('goal_id')
            ->toBase()->get(['title', 'goal_id', 'task_type_id']);
        $goals = Goal::query()->whereBelongsTo($user)->whereIn('id', $tasks->pluck('goal_id')->unique())->pluck('title', 'id');
        $examples = $tasks->map(fn (object $task) => [$task->title, $task->goal_id])
            ->concat($goals->map(fn (string $goal, int $id) => [$goal, $id])->values());

        $goal = (new Learner($examples))->guess($title, self::GOAL_CONFIDENCE);
        $types = $tasks->where('goal_id', $goal)->whereNotNull('task_type_id')->countBy('task_type_id');
        if (! $goal || $types->sum() < self::GOAL_TYPED_TASKS || $types->max() / $types->sum() < self::GOAL_TYPE_SHARE) {
            return null;
        }

        return (int) $types->sort()->keys()->last();
    }

    public function spends(User $user, string $title): bool
    {
        $words = array_filter(Words::key($title), fn (string $word) => ! is_numeric($word));
        if (array_intersect($words, array_merge(...array_map(Words::key(...), self::EVERYDAY)))) {
            return true;
        }
        $seen = Transaction::query()->whereBelongsTo($user)->where('type', TransactionType::Expense)
            ->where('status', '!=', TransactionStatus::Voided)->pluck('description')
            ->flatMap(fn (string $description) => Words::key($description))->countBy();

        return collect($words)->contains(fn (string $word) => ($seen[$word] ?? 0) >= self::SEEN_BEFORE);
    }

    public function money(User $user, array $entry): array
    {
        $accounts = FinancialAccount::query()->whereBelongsTo($user)->whereNull('archived_at')->get();
        $usual = $this->usual($user, $accounts);
        $from = $this->named($accounts, $entry['text'], 'from|with|using|via|through');
        $to = $this->named($accounts, $entry['text'], 'to|into|in');
        $type = $entry['type'];
        if (isset($entry['loan'])) {
            return $this->loan($user, $accounts, $entry, $entry['loan'] === 'repaid' || $entry['loan'] === 'lent' ? $from ?? $usual : $to ?? $usual);
        }

        if ($type === 'transfer') {
            $account = $from ?? $usual;
            $target = $to ?? ($from !== null && $from !== $usual ? $usual : null);

            return ['account_id' => $account, 'to_account_id' => $target === $account ? null : $target, 'category_id' => null];
        }

        return [
            'account_id' => $type === 'income' ? ($to ?? $usual) : ($from ?? $usual),
            'to_account_id' => null,
            'category_id' => $this->category($user, TransactionType::from($type), $entry['title']),
        ];
    }

    private function loan(User $user, Collection $accounts, array $entry, ?int $own): array
    {
        $mine = in_array($entry['loan'], ['borrowed', 'repaid'], true);
        $kind = $mine ? AccountType::Credit : AccountType::Other;
        $matches = fn (Collection $among) => $among->filter(fn (FinancialAccount $account) => $account->type === $kind
            && ($entry['who'] === null || in_array(Words::plain($entry['who']), Words::all($account->name), true)))->values();
        $found = $matches($accounts);
        $debt = $found->count() === 1 ? $found->first()->id : null;
        $closed = $debt === null && $found->isEmpty() && $entry['who'] !== null
            ? $matches(FinancialAccount::query()->whereBelongsTo($user)->whereNotNull('archived_at')->get())->first()
            : null;
        $outward = in_array($entry['loan'], ['repaid', 'lent'], true);
        $name = ($mine ? 'Owed to ' : 'Owed by ').Str::ucfirst($entry['who'] ?? 'someone');

        return [
            'account_id' => $outward ? $own : $debt,
            'to_account_id' => $outward ? $debt : $own,
            'category_id' => null,
            'notice' => match (true) {
                $debt !== null => null,
                $closed !== null => "“{$closed->name}” is archived. Restore it in Money, under Accounts, to use it here.",
                $found->count() > 1 => 'Choose which debt this belongs to.',
                default => "This needs an account for the debt. Add one such as “{$name}” in Money, under Accounts, as ".($mine ? 'Credit' : 'Other').'.',
            },
        ];
    }

    public function book(User $user, string $text): ?Book
    {
        $said = ' '.Words::plain($text).' ';
        $listening = preg_match('/\b(?:listen\w*|podcast|episode)\b/i', $text) === 1;
        $matches = Book::query()->whereBelongsTo($user)->get()
            ->filter(fn (Book $book) => ($book->kind === BookKind::Podcast) === $listening)
            ->filter(function (Book $book) use ($said) {
                $names = $book->kind === BookKind::Podcast ? [$book->title, $book->author] : [$book->title, preg_split('/[:(]/', $book->title)[0]];

                return collect($names)->map(Words::plain(...))
                    ->contains(fn (string $name) => strlen($name) >= 4 && str_contains($said, " {$name} "));
            });

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function category(User $user, TransactionType $type, string $title): ?int
    {
        $names = Category::query()->whereBelongsTo($user)->whereNull('archived_at')->where('kind', $type->categoryKind())->pluck('name', 'id');
        $open = $names->keys();
        $examples = Transaction::query()->whereBelongsTo($user)
            ->where('status', '!=', TransactionStatus::Voided)
            ->whereIn('category_id', $open)
            ->toBase()->get(['description', 'category_id'])
            ->map(fn (object $row) => [$row->description, $row->category_id])
            ->concat($this->examples->labelled('categories', $names, self::EXAMPLE_WEIGHT));

        return (new Learner($examples))->guess($title, self::CATEGORY_CONFIDENCE);
    }

    private function named(Collection $accounts, string $text, string $lead): ?int
    {
        $said = ' '.Words::plain($text).' ';
        $matches = $accounts->filter(function (FinancialAccount $account) use ($said, $lead) {
            $names = [preg_quote(Words::plain(preg_split('/\(/', $account->name)[0]), '/'), ...match ($account->type) {
                AccountType::MobileMoney => ['m ?pesa'],
                AccountType::Cash => ['cash'],
                AccountType::Bank => ['bank'],
                default => [],
            }];

            return preg_match("/ (?:{$lead}) (?:my |the )?(?:".implode('|', array_filter($names)).') /', $said) === 1;
        });
        if ($matches->count() > 1) {
            $matches = $matches->filter(fn (FinancialAccount $account) => (bool) array_intersect(
                Words::key(preg_split('/\(/', $account->name)[1] ?? ''),
                Words::key($text),
            ));
        }

        return $matches->count() === 1 ? $matches->first()->id : null;
    }

    private function usual(User $user, Collection $accounts): ?int
    {
        return Transaction::query()->whereBelongsTo($user)
            ->whereIn('account_id', $accounts->modelKeys())
            ->toBase()->selectRaw('account_id, count(*) as uses')
            ->groupBy('account_id')->orderByDesc('uses')->value('account_id')
            ?? ($accounts->count() === 1 ? $accounts->first()->id : null);
    }
}
