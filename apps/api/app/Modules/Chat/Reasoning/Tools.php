<?php

namespace App\Modules\Chat\Reasoning;

use App\Modules\Accounting\Enums\TransactionStatus;
use App\Modules\Accounting\Models\Budget;
use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Accounting\Models\RecurringTransaction;
use App\Modules\Accounting\Models\Transaction;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Accounting\Services\Overview;
use App\Modules\Accounting\Services\Statement;
use App\Modules\Accounting\Support\Money;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

final class Tools
{
    private const ROWS = 40;

    private const LONGEST_RANGE = 400;

    private const RANGE = [
        'type' => 'object',
        'properties' => [
            'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD'],
            'to' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD'],
        ],
        'required' => ['from', 'to'],
    ];

    public function __construct(private readonly Ledger $ledger, private readonly Statement $statement) {}

    public function for(User $user, bool $money): array
    {
        $tools = [];
        if ($money && $user->can('accounting.view')) {
            $tools[] = $this->tool('account_balances', 'Current balance of every open account: wallets, savings, debts owed and owed to the user.', ['type' => 'object']);
            $tools[] = $this->tool('income_and_spending', 'Income and spending totals by category between two dates.', self::RANGE);
            $tools[] = $this->tool('transactions', 'Recorded transactions between two dates, newest first, optionally only those whose description contains a word.', [
                'type' => 'object',
                'properties' => self::RANGE['properties'] + ['contains' => ['type' => 'string', 'description' => 'Optional word the description must contain']],
                'required' => ['from', 'to'],
            ]);
            $tools[] = $this->tool('budgets', 'Monthly budgets by category with what was spent this month.', ['type' => 'object']);
            $tools[] = $this->tool('recurring_payments', 'Active recurring income and payments with their next date.', ['type' => 'object']);
        }
        if ($user->can('tasks.view')) {
            $tools[] = $this->tool('tasks', 'Tasks finished between two dates and tasks still open.', self::RANGE);
        }

        return $tools;
    }

    public function run(User $user, string $name, array $input, Carbon $today): array
    {
        $allowed = array_column($this->for($user, true), 'name');
        if (! in_array($name, $allowed, true)) {
            throw new InvalidArgumentException("Unknown tool {$name}.");
        }

        return match ($name) {
            'account_balances' => $this->balances($user),
            'income_and_spending' => $this->incomeAndSpending($user, ...$this->range($input)),
            'transactions' => $this->transactions($user, ...[...$this->range($input), (string) ($input['contains'] ?? '')]),
            'budgets' => $this->budgets($user, $today),
            'recurring_payments' => $this->recurring($user),
            'tasks' => $this->tasks($user, ...$this->range($input)),
        };
    }

    private function tool(string $name, string $description, array $schema): array
    {
        return ['name' => $name, 'description' => $description, 'inputSchema' => $schema];
    }

    private function range(array $input): array
    {
        try {
            $from = Carbon::createFromFormat('!Y-m-d', (string) ($input['from'] ?? ''));
            $to = Carbon::createFromFormat('!Y-m-d', (string) ($input['to'] ?? ''));
        } catch (\Throwable) {
            throw new InvalidArgumentException('Dates must be YYYY-MM-DD.');
        }
        if ($to->lt($from) || $from->diffInDays($to) > self::LONGEST_RANGE) {
            throw new InvalidArgumentException('Give a range of at most '.self::LONGEST_RANGE.' days, from before to.');
        }

        return [$from, $to];
    }

    private function balances(User $user): array
    {
        $accounts = $this->ledger->balances(FinancialAccount::query()->whereBelongsTo($user)->whereNull('archived_at')->orderBy('name')->get());

        return $accounts->map(fn (FinancialAccount $account) => [
            'account' => $account->name,
            'type' => $account->type->value,
            'balance' => $this->amount($account->balance, $account->currency),
        ])->values()->all();
    }

    private function incomeAndSpending(User $user, Carbon $from, Carbon $to): array
    {
        $currency = Overview::currencyFor($user, null);
        $statement = $this->statement->incomeStatement($user, $from, $to, $currency);
        $rows = fn (array $side) => array_map(fn (array $row) => ['category' => $row['name'], 'amount' => $this->amount($row['amount'], $currency)], $side['categories']);

        return [
            'income' => $this->amount($statement['income']['total'], $currency),
            'spending' => $this->amount($statement['expenses']['total'], $currency),
            'net' => $this->amount($statement['net'], $currency),
            'income_by_category' => $rows($statement['income']),
            'spending_by_category' => $rows($statement['expenses']),
        ];
    }

    private function transactions(User $user, Carbon $from, Carbon $to, string $contains): array
    {
        return Transaction::query()->whereBelongsTo($user)
            ->where('status', '!=', TransactionStatus::Voided)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($contains !== '', fn ($query) => $query->where('description', 'like', '%'.addcslashes($contains, '%_\\').'%'))
            ->with('category:id,name')->latest('date')->latest('id')->limit(self::ROWS)->get()
            ->map(fn (Transaction $transaction) => [
                'date' => $transaction->date->toDateString(),
                'type' => $transaction->type->value,
                'amount' => $this->amount($transaction->amount, $transaction->currency),
                'description' => $transaction->description,
                'category' => $transaction->category?->name,
            ])->all();
    }

    private function budgets(User $user, Carbon $today): array
    {
        $from = $today->copy()->startOfMonth();
        $budgets = Budget::query()->whereBelongsTo($user)->with('category:id,name')->get();
        $spent = $budgets->pluck('currency')->unique()->mapWithKeys(fn (string $currency) => [$currency => $this->statement->spending($user, $from, $today, $currency)]);

        return $budgets->map(fn (Budget $budget) => [
            'category' => $budget->category?->name,
            'budget' => $this->amount($budget->amount, $budget->currency),
            'spent_this_month' => $this->amount((int) ($spent[$budget->currency][$budget->category_id] ?? 0), $budget->currency),
        ])->all();
    }

    private function recurring(User $user): array
    {
        return RecurringTransaction::query()->whereBelongsTo($user)->whereNull('paused_at')->whereNotNull('next_date')
            ->orderBy('next_date')->limit(self::ROWS)->get()
            ->map(fn (RecurringTransaction $recurring) => [
                'description' => $recurring->description,
                'type' => $recurring->type->value,
                'amount' => $this->amount($recurring->amount, $recurring->currency),
                'every' => $recurring->frequency->value,
                'next' => $recurring->next_date->toDateString(),
            ])->all();
    }

    private function tasks(User $user, Carbon $from, Carbon $to): array
    {
        $finished = Task::query()->whereBelongsTo($user)->where('status', TaskStatus::Completed)
            ->whereBetween('completed_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with('type:id,name')->latest('completed_at')->limit(self::ROWS)->get()
            ->map(fn (Task $task) => ['title' => $task->title, 'finished' => $task->completed_at?->toDateString(), 'type' => $task->type?->name])->all();
        $open = Task::query()->whereBelongsTo($user)->open()->orderBy('due_date')->limit(self::ROWS)->get()
            ->map(fn (Task $task) => ['title' => $task->title, 'due' => $task->due_date?->toDateString(), 'status' => $task->status->value])->all();

        return ['finished' => $finished, 'open' => $open];
    }

    private function amount(int $minor, string $currency): string
    {
        return $currency.' '.Money::format($minor, $currency);
    }
}
