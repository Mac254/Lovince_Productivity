<?php

namespace App\Modules\Chat\Services;

use App\Modules\Accounting\Enums\AccountType;
use App\Modules\Accounting\Enums\CategoryKind;
use App\Modules\Accounting\Enums\TransactionStatus;
use App\Modules\Accounting\Enums\TransactionType;
use App\Modules\Accounting\Models\Budget;
use App\Modules\Accounting\Models\Category;
use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Accounting\Models\Transaction;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Accounting\Services\Overview;
use App\Modules\Accounting\Services\Statement;
use App\Modules\Accounting\Support\Money;
use App\Modules\Users\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class MoneyAnswers
{
    private const DEBTS = [AccountType::Credit, AccountType::Other];

    private const TOP = 3;

    public function __construct(private readonly Statement $statement, private readonly Ledger $ledger) {}

    public function answer(User $user, string $question, Carbon $today): ?string
    {
        $asked = Words::plain($question);
        $is = fn (string $pattern) => preg_match("/\\b(?:{$pattern})\\b/", $asked) === 1;
        if ($is('average|compare|compared|afford|predict|will|should|than|per')) {
            return null;
        }

        $currency = Overview::currencyFor($user, null);
        $period = Period::of($asked, $today, 'this month');

        return match (true) {
            $is('owe|owes|owed|owing|debts?') => $this->debts($user, $asked),
            $is('in total|altogether|in all|net worth|total') && ! $is('spen[dt]|spending|expenses|cost|paid|earn|earned|income|received?|saved?|owe|owed|budgets?') => $this->balances($user, $asked),
            $is('balances?|how much (?:money )?(?:do i have|have i got)|money do i have|do i have in|is in my|is in|left in|have i got') => $this->balances($user, $asked),
            $is('budgets?|left for|left to spend|left on') => $this->budgets($user, $asked, $period),
            $period === null => null,
            $is('earn|earned|income|received?|come in|came in') => $this->income($user, $period, $currency),
            $is('saved?|net|left over') => $this->net($user, $period, $currency),
            $is('spen[dt]|spending|expenses|cost|money go|money went|paid|pay|how much (?:on|for)') => $this->spending($user, $asked, $period, $currency),
            default => null,
        };
    }

    private function spending(User $user, string $asked, array $period, string $currency): ?string
    {
        $expenses = $this->statement->incomeStatement($user, $period['from'], $period['to'], $currency)['expenses'];
        $amounts = array_column($expenses['categories'], 'amount', 'id');
        $categories = $this->categories($user, $asked);
        if ($categories->isNotEmpty()) {
            $lines = $categories->map(fn (Category $category) => $this->money($amounts[$category->id] ?? 0, $currency)." on {$category->name}")->all();

            return 'You spent '.Arr::join($lines, ', ', ' and ')." {$period['label']}.";
        }

        $subject = $this->subject($asked);
        if ($subject) {
            return $this->mentions($user, $subject, $period, $currency);
        }
        if (! $expenses['total']) {
            return "You have no spending recorded {$period['label']}.";
        }

        $top = array_map(fn (array $row) => "{$row['name']}: {$this->money($row['amount'], $currency)}", array_slice($expenses['categories'], 0, self::TOP));

        return "You spent {$this->money($expenses['total'], $currency)} {$period['label']}. Most went on:\n".implode("\n", $top);
    }

    private function mentions(User $user, string $name, array $period, string $currency): string
    {
        $subject = Words::key($name);
        $found = Transaction::query()->whereBelongsTo($user)
            ->whereIn('type', [TransactionType::Expense, TransactionType::Fee])
            ->whereIn('status', [TransactionStatus::Posted, TransactionStatus::Reconciled])
            ->whereNull('reversal_of_id')->whereDoesntHave('reversal')
            ->where('currency', $currency)
            ->whereDate('date', '>=', $period['from'])->whereDate('date', '<=', $period['to'])
            ->get(['description', 'amount'])
            ->filter(fn (Transaction $transaction) => ! array_diff($subject, Words::key($transaction->description)));
        if ($found->isEmpty()) {
            return "I found no spending {$period['label']} that mentions “{$name}”.";
        }

        return "You spent {$this->money($found->sum('amount'), $currency)} {$period['label']} across {$found->count()} ".($found->count() === 1 ? 'entry that mentions' : 'entries that mention')." “{$name}”.";
    }

    private function subject(string $asked): string
    {
        if (! preg_match('/\b(?:spen[dt]|spending|paid|pay|cost|how much)\b.*?\b(?:on|for)\s+(.+)$/', $asked, $match)) {
            return '';
        }
        $words = preg_replace('/\b(?:today|yesterday|this|last|week|month|year|days?|in|during|so far|far|\d+|'.implode('|', Period::MONTHS).')\b/', ' ', $match[1]);

        return Words::key($words) ? trim(preg_replace('/\s+/', ' ', $words)) : '';
    }

    private function income(User $user, array $period, string $currency): string
    {
        $income = $this->statement->incomeStatement($user, $period['from'], $period['to'], $currency)['income'];
        if (! $income['total']) {
            return "You have no income recorded {$period['label']}.";
        }
        $lines = array_map(fn (array $row) => "{$row['name']}: {$this->money($row['amount'], $currency)}", $income['categories']);

        return "You received {$this->money($income['total'], $currency)} {$period['label']}.\n".implode("\n", $lines);
    }

    private function net(User $user, array $period, string $currency): string
    {
        $statement = $this->statement->incomeStatement($user, $period['from'], $period['to'], $currency);
        $result = $statement['net'] >= 0
            ? "You kept {$this->money($statement['net'], $currency)}"
            : "You spent {$this->money(-$statement['net'], $currency)} more than you received";

        return "{$result} {$period['label']}: {$this->money($statement['income']['total'], $currency)} in, {$this->money($statement['expenses']['total'], $currency)} out.";
    }

    private function budgets(User $user, string $asked, ?array $period): ?string
    {
        if ($period === null) {
            return null;
        }
        $from = $period['from']->copy()->startOfMonth();
        $to = $from->copy()->endOfMonth()->startOfDay();
        $wanted = $this->categories($user, $asked);
        $budgets = Budget::query()->whereBelongsTo($user)->with('category')->get()
            ->when($wanted->isNotEmpty(), fn (Collection $all) => $all->whereIn('category_id', $wanted->modelKeys()));
        if ($budgets->isEmpty()) {
            return $wanted->isEmpty() ? 'You have no budgets yet. Add one in Money, under Budgets.' : 'You have no budget for '.$wanted->pluck('name')->join(', ', ' or ').'.';
        }

        $spent = $budgets->pluck('currency')->unique()->mapWithKeys(fn (string $currency) => [$currency => $this->statement->spending($user, $from, $to, $currency)]);
        $rows = $budgets->map(function (Budget $budget) use ($spent) {
            $used = $spent[$budget->currency][$budget->category_id] ?? 0;
            $left = $budget->amount - $used;

            return [
                'name' => $budget->category->name,
                'left' => $left,
                'line' => "{$budget->category->name}: {$this->money($used, $budget->currency)} of {$this->money($budget->amount, $budget->currency)}, ".($left < 0 ? $this->money(-$left, $budget->currency).' over' : $this->money($left, $budget->currency).' left'),
            ];
        })->sortBy('left');
        $over = $rows->where('left', '<', 0)->pluck('name');
        $summary = $over->isEmpty() ? 'You’re within budget' : 'You’re over budget on '.$over->join(', ', ' and ');

        return "{$summary} for {$from->format('F')}.\n".$rows->pluck('line')->implode("\n");
    }

    private function balances(User $user, string $asked): string
    {
        $accounts = $this->withBalances(FinancialAccount::query()->whereBelongsTo($user)->whereNull('archived_at')->orderBy('name')->get());
        $named = $accounts->filter(fn (FinancialAccount $account) => $this->mentioned($account->name, $asked));
        $shown = $named->isNotEmpty() ? $named : $accounts->filter(fn (FinancialAccount $account) => ! in_array($account->type, self::DEBTS, true) && $account->balance !== 0);
        if ($shown->isEmpty()) {
            return 'Your open accounts are all at zero.';
        }

        $currencies = $shown->pluck('currency')->unique();
        $total = $shown->count() > 1 && $currencies->count() === 1 ? "\nTotal: {$this->money($shown->sum('balance'), $currencies->first())}" : '';

        return "Balances from what you’ve recorded:\n".$this->list($shown).$total;
    }

    private function debts(User $user, string $asked): string
    {
        $accounts = $this->withBalances(FinancialAccount::query()->whereBelongsTo($user)->whereIn('type', self::DEBTS)->orderBy('name')->get());
        $named = $accounts->filter(fn (FinancialAccount $account) => $this->mentioned($account->name, $asked));
        $theirs = preg_match('/\bowes?\b.*\bme\b|\bowed to me\b|\bam i owed\b/', $asked) === 1;
        $mine = ! $theirs && preg_match('/\bi owe\b/', $asked) === 1;
        $found = ($named->isNotEmpty() ? $named : $accounts)
            ->filter(fn (FinancialAccount $account) => $theirs ? $account->balance > 0 : ($mine ? $account->balance < 0 : $account->balance !== 0));
        if ($found->isEmpty()) {
            return $theirs ? 'Nothing you’ve recorded is owed to you.' : 'Nothing you’ve recorded is still owed.';
        }

        return $found->map(fn (FinancialAccount $account) => $account->balance < 0
            ? "{$account->name}: you owe {$this->money(-$account->balance, $account->currency)}"
            : "{$account->name}: {$this->money($account->balance, $account->currency)} is owed to you")->implode("\n");
    }

    private function withBalances(Collection $accounts): Collection
    {
        return $this->ledger->balances($accounts);
    }

    private function list(Collection $accounts): string
    {
        return $accounts->map(fn (FinancialAccount $account) => "{$account->name}: {$this->money($account->balance, $account->currency)}")->implode("\n");
    }

    private function mentioned(string $name, string $asked): bool
    {
        $words = array_diff(Words::key(preg_replace('/\(.*$/', '', $name)), ['owed', 'account', 'income']);

        return (bool) array_intersect($words, Words::key($asked));
    }

    private function categories(User $user, string $asked): Collection
    {
        $said = Words::key($asked);

        return Category::query()->whereBelongsTo($user)->where('kind', CategoryKind::Expense)->orderBy('name')->get()
            ->filter(fn (Category $category) => (bool) array_intersect(Words::key($category->name), $said))->values();
    }

    private function money(int $minor, string $currency): string
    {
        $decimals = $minor % 10 ** Money::decimals($currency) === 0 ? 0 : Money::decimals($currency);

        return ($minor < 0 ? '−' : '').$currency.' '.number_format(abs($minor) / 10 ** Money::decimals($currency), $decimals);
    }
}
