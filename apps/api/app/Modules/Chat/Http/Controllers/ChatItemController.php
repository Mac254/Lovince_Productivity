<?php

namespace App\Modules\Chat\Http\Controllers;

use App\Modules\Accounting\Actions\RecordTransaction;
use App\Modules\Accounting\Http\Requests\TransactionRequest;
use App\Modules\Chat\Actions\SaveItem;
use App\Modules\Chat\Actions\UndoItem;
use App\Modules\Chat\Http\Resources\ChatItemResource;
use App\Modules\Chat\Models\ChatItem;
use App\Modules\Tasks\Models\Task;
use App\Shared\Http\Controllers\Controller;
use App\Support\Contract;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChatItemController extends Controller
{
    public function confirm(Request $request, int $item, SaveItem $save): ChatItemResource
    {
        $input = $request->validate(['task_id' => ['sometimes', 'nullable', 'integer']]);

        return $this->change($request, $item, function (ChatItem $item) use ($request, $input, $save) {
            $question = $item->data['question'] ?? null;
            abort_unless($item->state === ChatItem::DRAFT && in_array($question, ['which', 'again', 'save'], true), 409, 'This was already handled.');

            $task = isset($input['task_id'])
                ? Task::query()->whereBelongsTo($request->user())->open()
                    ->whereIn('id', array_column($item->data['choices'] ?? [], 'id'))->findOrFail($input['task_id'])
                : null;
            Gate::authorize(match ($item->kind) {
                'reading' => 'books.create',
                'moved' => 'tasks.update',
                default => 'tasks.create',
            });
            $save->confirm($request->user(), $item, $task);
        });
    }

    public function keep(Request $request, int $item, SaveItem $save): ChatItemResource
    {
        $as = $request->validate(['as' => ['required', 'in:journal,task']])['as'];

        return $this->change($request, $item, function (ChatItem $item) use ($request, $as, $save) {
            abort_unless($item->state === ChatItem::DRAFT && $item->kind === 'moment', 409, 'This was already handled.');

            Gate::authorize($as === 'journal' ? 'journal.write' : 'tasks.create');
            $save->keep($request->user(), $item, $as);
        });
    }

    public function journal(Request $request, int $item, SaveItem $save): ChatItemResource
    {
        $input = $request->validate(['body' => ['required', 'string', 'max:'.Contract::JOURNAL_MAX]]);

        return $this->change($request, $item, function (ChatItem $item) use ($request, $input, $save) {
            abort_unless($item->state === ChatItem::DRAFT && ($item->data['question'] ?? null) === 'journal', 409, 'This was already handled.');

            Gate::authorize('journal.write');
            $save->confirmJournal($request->user(), $item, trim($input['body']));
        });
    }

    public function transaction(TransactionRequest $request, int $item, RecordTransaction $record): ChatItemResource
    {
        return $this->change($request, $item, function (ChatItem $item) use ($request, $record) {
            abort_unless($item->state === ChatItem::DRAFT && $item->kind === 'money', 409, 'This was already handled.');

            Gate::authorize('accounting.create');
            [$transaction] = $record->handle($request->user(), $request->fields(), "chat-item-{$item->id}");
            $item->fill([
                'state' => ChatItem::SAVED,
                'title' => $transaction->description,
                'date' => $transaction->date,
                'data' => [
                    ...$item->data,
                    'amount' => $request->validated('amount'),
                    'type' => $transaction->type->value,
                    'account_id' => $transaction->account_id,
                    'to_account_id' => $transaction->to_account_id,
                    'category_id' => $transaction->category_id,
                    'transaction_id' => $transaction->id,
                ],
            ])->save();
        });
    }

    public function type(Request $request, int $item, SaveItem $save): ChatItemResource
    {
        return $this->change($request, $item, function (ChatItem $item) use ($request, $save) {
            abort_unless($item->state === ChatItem::SAVED && isset($item->data['suggested_type']), 409, 'This was already handled.');

            Gate::authorize('tasks.update');
            $save->setType($request->user(), $item);
        });
    }

    public function time(Request $request, int $item, SaveItem $save): ChatItemResource
    {
        return $this->change($request, $item, function (ChatItem $item) use ($request, $save) {
            abort_unless($item->state === ChatItem::SAVED && isset($item->data['suggested_time']), 409, 'This was already handled.');

            Gate::authorize('tasks.log_work');
            $save->addTrackedTime($request->user(), $item);
        });
    }

    public function undo(Request $request, int $item, UndoItem $undo): ChatItemResource
    {
        return $this->change($request, $item, fn (ChatItem $item) => $undo->handle($request->user(), $item));
    }

    private function change(Request $request, int $id, Closure $change): ChatItemResource
    {
        return DB::transaction(function () use ($request, $id, $change) {
            $item = ChatItem::query()->whereBelongsTo($request->user())->lockForUpdate()->findOrFail($id);
            $change($item);

            return ChatItemResource::make($item);
        });
    }
}
