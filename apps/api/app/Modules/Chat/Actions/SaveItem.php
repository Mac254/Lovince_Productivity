<?php

namespace App\Modules\Chat\Actions;

use App\Modules\Books\Models\Book;
use App\Modules\Books\Models\BookReading;
use App\Modules\Chat\Models\ChatItem;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\Advisor;
use App\Modules\Chat\Services\JournalDraft;
use App\Modules\Chat\Services\Matcher;
use App\Modules\Chat\Services\TrackedMinutes;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Settings\Services\SettingsRegistry;
use App\Modules\Tasks\Enums\TaskStatus;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Users\Models\User;
use App\Support\Contract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class SaveItem
{
    public function __construct(private readonly Matcher $matcher, private readonly Advisor $advisor, private readonly TrackedMinutes $tracked, private readonly JournalDraft $draft, private readonly SettingsRegistry $settings) {}

    public function handle(User $user, ChatMessage $message, array $entry): ChatItem
    {
        $item = new ChatItem([
            'kind' => $entry['kind'] === 'activity' ? 'task' : $entry['kind'],
            'state' => ChatItem::DRAFT,
            'title' => Str::limit($entry['title'], 190),
            'date' => $entry['date'],
            'data' => collect($entry)->except(['kind', 'title', 'date'])->all(),
        ]);
        $item->user()->associate($user);
        $item->message()->associate($message);

        match ($entry['kind']) {
            'money' => $this->merge($item, $this->advisor->money($user, $entry['type'], $entry['title'], $entry['text'])),
            'journal' => $this->journalEntry($user, $item, $entry),
            'reading' => $this->reading($user, $item),
            default => $this->activity($user, $item),
        };
        $item->save();

        return $item;
    }

    public function confirm(User $user, ChatItem $item, ?Task $task): void
    {
        if ($item->kind === 'reading') {
            $this->log($user, $item, Book::query()->whereBelongsTo($user)->findOrFail($item->data['book_id']));
        } else {
            $task ? $this->update($user, $item, $task) : $this->create($user, $item);
        }
        $item->save();
    }

    public function confirmJournal(User $user, ChatItem $item, string $text): void
    {
        $this->journal($user, $item, $text);
        $item->save();
    }

    public function setType(User $user, ChatItem $item): void
    {
        $task = Task::query()->whereBelongsTo($user)->findOrFail($item->data['task_id']);
        $edited = $task->updated_at->gt(Carbon::parse($item->data['saved_at']));
        $task->update(['task_type_id' => $item->data['suggested_type']['id']]);

        $this->merge($item, ['suggested_type' => null, ...($edited ? [] : ['saved_at' => $task->updated_at->toJSON()])]);
        $item->save();
    }

    public function addTrackedTime(User $user, ChatItem $item): void
    {
        $time = $item->data['suggested_time'];
        abort_if($this->tracked->used($user, $time['project'], $item->date), 409, 'This tracked time is already on another entry.');

        $task = Task::query()->whereBelongsTo($user)->findOrFail($item->data['task_id']);
        $note = TaskNote::query()->whereBelongsTo($user)->find($item->data['note_id']);
        $note?->update(['minutes' => $time['minutes']]);

        $this->merge($item, ['minutes' => $time['minutes'], 'suggested_time' => null, 'tracked_project' => $time['project']]);
        $this->merge($item, ['note_id' => $note->id ?? $this->note($user, $item, $task, true)]);
        $item->save();
    }

    private function trackedTime(User $user, ChatItem $item): ?array
    {
        $offered = $this->rules($user)['tracked_time'] && ! ($item->data['minutes'] ?? null);

        return ! $offered ? null : $this->tracked->suggest($user, $item->data['text'], $item->date);
    }

    private function rules(User $user): array
    {
        return $this->settings->resolve($user->settings)['chat'];
    }

    private function asks(User $user): bool
    {
        return $this->rules($user)['saving'] === 'ask';
    }

    private function journalEntry(User $user, ChatItem $item, array $entry): void
    {
        $drafted = $entry['draft'] ?? false;
        if ($drafted || $this->asks($user)) {
            $this->merge($item, ['question' => 'journal', 'text' => $drafted ? $this->draft->for($user, $item->date) : $entry['title']]);
        } else {
            $this->journal($user, $item, $entry['title']);
        }
    }

    private function activity(User $user, ChatItem $item): void
    {
        $matches = $this->rules($user)['match_tasks'] ? $this->matcher->open($user, $item->title, $item->date) : collect();
        if ($matches->count() > 1 || ($matches->isNotEmpty() && $this->asks($user))) {
            $this->merge($item, ['question' => 'which', 'choices' => $matches->take(5)->map->only(['id', 'title'])->all()]);
        } elseif ($matches->isNotEmpty()) {
            $this->update($user, $item, $matches->first());
        } elseif ($this->matcher->alreadyDone($user, $item->title, $item->date)) {
            $this->merge($item, ['question' => 'again']);
        } elseif ($this->asks($user)) {
            $this->merge($item, ['question' => 'save']);
        } else {
            $this->create($user, $item);
        }
    }

    private function reading(User $user, ChatItem $item): void
    {
        $book = $this->rules($user)['reading'] ? $this->advisor->book($user, $item->data['text']) : null;
        if (! $book) {
            $item->kind = 'task';
            $this->activity($user, $item);

            return;
        }

        $item->title = Str::limit($book->title, 190);
        $logged = BookReading::query()->whereBelongsTo($user)->whereBelongsTo($book)->whereDate('read_on', $item->date)->exists();
        $logged || $this->asks($user)
            ? $this->merge($item, ['question' => $logged ? 'again' : 'save', 'book_id' => $book->id])
            : $this->log($user, $item, $book);
    }

    private function log(User $user, ChatItem $item, Book $book): void
    {
        $reading = new BookReading([
            'read_on' => $item->date,
            'chapters' => min($item->data['chapters'] ?? 0, Contract::BOOK_READING_CHAPTERS_MAX),
            'minutes' => $item->data['minutes'] ?? null,
            'note' => Str::limit($item->data['text'], Contract::BOOK_READING_NOTE_MAX, ''),
        ]);
        $reading->user()->associate($user);
        $reading->book()->associate($book);
        $reading->save();

        $this->saved($item, ['book_id' => $book->id, 'reading_id' => $reading->id]);
    }

    private function create(User $user, ChatItem $item): void
    {
        $suggestion = $this->rules($user)['suggest_types'] ? $this->advisor->taskType($user, $item->title) : null;
        $task = $user->tasks()->make([
            'title' => $item->title,
            'status' => TaskStatus::Completed,
            'due_date' => $item->date,
        ]);
        $task->completed_at = $this->doneAt($item->date);
        $task->save();

        $this->saved($item, [
            'task_id' => $task->id,
            'created' => true,
            'suggested_type' => $suggestion,
            'suggested_time' => $this->trackedTime($user, $item),
            'note_id' => $this->note($user, $item, $task, false),
            'saved_at' => $task->updated_at->toJSON(),
        ]);
    }

    private function update(User $user, ChatItem $item, Task $task): void
    {
        $before = $task->status;
        $ongoing = $item->data['ongoing'] ?? false;
        $task->status = $ongoing ? TaskStatus::InProgress : TaskStatus::Completed;
        if (! $ongoing) {
            $task->completed_at = $this->doneAt($item->date);
        }
        $task->save();
        $item->title = Str::limit($task->title, 190);

        $this->saved($item, [
            'task_id' => $task->id,
            'created' => false,
            'before' => $before->value,
            'after' => $task->status->value,
            'suggested_time' => $this->trackedTime($user, $item),
            'note_id' => $this->note($user, $item, $task, $ongoing),
        ]);
    }

    private function note(User $user, ChatItem $item, Task $task, bool $always): ?int
    {
        $minutes = $item->data['minutes'] ?? null;
        $long = mb_strlen($item->data['text']) > 190;
        if (! $minutes && ! $always && ! $long) {
            return null;
        }

        $note = new TaskNote(['logged_on' => $item->date, 'body' => $item->data['text'], 'minutes' => $minutes]);
        $note->user()->associate($user);
        $note->task()->associate($task);
        $note->save();

        return $note->id;
    }

    private function journal(User $user, ChatItem $item, string $text): void
    {
        $entry = JournalEntry::query()->whereBelongsTo($user)->whereDate('date', $item->date)->first()
            ?? $user->journalEntries()->make(['date' => $item->date, 'body' => '']);
        $body = trim("{$entry->body}\n\n{$text}");
        if (mb_strlen($body) > Contract::JOURNAL_MAX) {
            $this->merge($item, ['question' => 'full']);

            return;
        }
        $entry->body = $body;
        $entry->save();

        $this->saved($item, ['text' => $text]);
    }

    private function doneAt(Carbon $date): Carbon
    {
        return $date->isToday() ? now() : $date->copy()->endOfDay()->startOfSecond();
    }

    private function saved(ChatItem $item, array $data): void
    {
        $this->merge($item, $data);
        $item->state = ChatItem::SAVED;
    }

    private function merge(ChatItem $item, array $data): void
    {
        $item->data = [...$item->data, ...$data];
    }
}
