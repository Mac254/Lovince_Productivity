<?php

namespace App\Modules\Chat\Services;

use App\Modules\Accounting\Enums\TransactionStatus;
use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\Category;
use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Accounting\Models\Transaction;
use App\Modules\Books\Enums\BookKind;
use App\Modules\Books\Models\Book;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskType;
use App\Modules\Users\Models\User;

final class Advisor
{
    public const TYPE_CONFIDENCE = 0.6;

    public const CATEGORY_CONFIDENCE = 0.5;

    private const NO_TYPE = 0;

    public function taskType(User $user, string $title): ?array
    {
        $examples = Task::query()->whereBelongsTo($user)
            ->where('status', '!=', TaskStatus::Cancelled)
            ->distinct()->toBase()->get(['title', 'task_type_id'])
            ->map(fn (object $task) => [$task->title, $task->task_type_id ?? self::NO_TYPE]);

        $guess = (new Learner($examples))->guess($title, self::TYPE_CONFIDENCE);

        return $guess ? TaskType::query()->whereBelongsTo($user)->find($guess)?->only(['id', 'name']) : null;
    }

    public function money(User $user, string $type, string $title, string $text): array
    {
        $accounts = FinancialAccount::query()->whereBelongsTo($user)->whereNull('archived_at')->get();
        $from = $this->named($accounts, $text, 'from|with|using|via');
        $to = $this->named($accounts, $text, 'to|into');

        return [
            'account_id' => $type === 'income' ? ($to ?? $this->usual($user, $accounts)) : ($from ?? $this->usual($user, $accounts)),
            'to_account_id' => $type === 'transfer' ? $to : null,
            'category_id' => $type === 'transfer' ? null : $this->category($user, TransactionType::from($type), $title),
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
        $open = Category::query()->whereBelongsTo($user)->whereNull('archived_at')->where('kind', $type->categoryKind())->pluck('id');
        $examples = Transaction::query()->whereBelongsTo($user)
            ->where('status', '!=', TransactionStatus::Voided)
            ->whereIn('category_id', $open)
            ->toBase()->get(['description', 'category_id'])
            ->map(fn (object $row) => [$row->description, $row->category_id]);

        return (new Learner($examples))->guess($title, self::CATEGORY_CONFIDENCE);
    }

    private function named($accounts, string $text, string $lead): ?int
    {
        $said = ' '.Words::plain($text).' ';
        $matches = $accounts->filter(function (FinancialAccount $account) use ($said, $lead) {
            $name = preg_quote(Words::plain(preg_split('/\(/', $account->name)[0]), '/');

            return $name !== '' && preg_match("/ (?:{$lead}) (?:my |the )?{$name} /", $said) === 1;
        });

        return $matches->count() === 1 ? $matches->first()->id : null;
    }

    private function usual(User $user, $accounts): ?int
    {
        return Transaction::query()->whereBelongsTo($user)
            ->whereIn('account_id', $accounts->modelKeys())
            ->toBase()->selectRaw('account_id, count(*) as uses')
            ->groupBy('account_id')->orderByDesc('uses')->value('account_id')
            ?? ($accounts->count() === 1 ? $accounts->first()->id : null);
    }
}
