<?php

namespace App\Modules\Chat\Actions;

use App\Modules\Accounting\Actions\VoidTransaction;
use App\Modules\Accounting\Models\Transaction;
use App\Modules\Books\Models\BookReading;
use App\Modules\Chat\Models\ChatItem;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Planner\Models\TimeBlock;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Users\Models\User;
use Illuminate\Support\Carbon;

final class UndoItem
{
    public function __construct(private readonly VoidTransaction $void) {}

    public function handle(User $user, ChatItem $item): void
    {
        if ($item->state === ChatItem::SAVED) {
            match ($item->kind) {
                'money' => $this->money($user, $item->data['transaction_id']),
                'reading' => BookReading::query()->whereBelongsTo($user)->find($item->data['reading_id'])?->delete(),
                'journal' => $this->journal($user, $item),
                'moved' => $this->moveBack($user, $item),
                default => $this->task($user, $item->data),
            };
        }

        $item->update(['state' => ChatItem::UNDONE]);
    }

    private function moveBack(User $user, ChatItem $item): void
    {
        $from = array_column($item->data['tasks'], 'from', 'id');
        Task::query()->whereBelongsTo($user)->open()->whereDate('due_date', $item->date)->findMany(array_keys($from))
            ->each(fn (Task $task) => $task->update(['due_date' => $from[$task->id]]));
    }

    private function money(User $user, int $id): void
    {
        $transaction = Transaction::query()->whereBelongsTo($user)->find($id);
        if ($transaction) {
            $this->void->handle($user, $transaction);
        }
    }

    private function task(User $user, array $data): void
    {
        $task = Task::query()->whereBelongsTo($user)->find($data['task_id']);
        if (! $task) {
            return;
        }

        if ($data['created']) {
            $edited = $task->updated_at->gt(Carbon::parse($data['saved_at']))
                || $task->notes()->when($data['note_id'], fn ($notes, int $id) => $notes->whereKeyNot($id))->exists();
            abort_if($edited, 409, 'You changed this task after saving it, so remove it in Tasks instead.');
            $this->block($user, $data);
            $task->delete();

            return;
        }

        TaskNote::query()->whereBelongsTo($user)->find($data['note_id'])?->delete();
        $this->block($user, $data);
        if ($task->status->value === $data['after'] && $data['before'] !== $data['after']) {
            $task->update(['status' => $data['before']]);
        }
    }

    private function block(User $user, array $data): void
    {
        TimeBlock::query()->whereBelongsTo($user)->find($data['block_id'] ?? null)?->delete();
    }

    private function journal(User $user, ChatItem $item): void
    {
        $entry = JournalEntry::query()->whereBelongsTo($user)->whereDate('date', $item->date)->first();
        if (! $entry) {
            return;
        }

        $at = mb_strrpos($entry->body, $item->data['text']);
        abort_if($at === false, 409, 'You changed this journal entry after saving it, so edit it in Journal instead.');

        $before = rtrim(mb_substr($entry->body, 0, $at));
        $after = ltrim(mb_substr($entry->body, $at + mb_strlen($item->data['text'])));
        $body = trim("{$before}\n\n{$after}");
        $body === '' ? $entry->delete() : $entry->update(['body' => $body]);
    }
}
