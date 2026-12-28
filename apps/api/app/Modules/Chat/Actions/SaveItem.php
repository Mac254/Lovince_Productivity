<?php

namespace App\Modules\Chat\Actions;

use App\Modules\Books\Models\Book;
use App\Modules\Books\Models\BookReading;
use App\Modules\Chat\Models\ChatItem;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\Advisor;
use App\Modules\Chat\Services\Instinct;
use App\Modules\Chat\Services\JournalDraft;
use App\Modules\Chat\Services\Matcher;
use App\Modules\Chat\Services\Meaning;
use App\Modules\Chat\Services\TrackedMinutes;
use App\Modules\Chat\Services\WorkAnswers;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Planner\Models\TimeBlock;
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
    private const BLOCK_MINUTES = 15;

    private const DAY_MINUTES = 1440;

    public function __construct(private readonly Matcher $matcher, private readonly Advisor $advisor, private readonly TrackedMinutes $tracked, private readonly JournalDraft $draft, private readonly SettingsRegistry $settings, private readonly Instinct $instinct, private readonly WorkAnswers $work) {}

    public function handle(User $user, ChatMessage $message, array $entry): ChatItem
    {
        $item = new ChatItem([
            'kind' => in_array($entry['kind'], ['activity', 'plan'], true) ? 'task' : $entry['kind'],
            'state' => ChatItem::DRAFT,
            'title' => Str::limit($entry['title'], 190),
            'date' => $entry['date'],
            'data' => collect($entry)->except(['kind', 'title', 'date', 'spending'])->all(),
        ]);
        $item->user()->associate($user);
        $item->message()->associate($message);

        match ($entry['kind']) {
            'money' => $this->merge($item, $this->advisor->money($user, $entry)),
            'journal' => $this->journalEntry($user, $item, $entry),
            'reading' => $this->reading($user, $item),
            'moment' => $this->moment($user, $item),
            'plan' => $this->plan($user, $item),
            default => $this->activity($user, $item),
        };
        $item->save();

        return $item;
    }

    public function carry(User $user, ChatMessage $message, Carbon $today): ?ChatItem
    {
        $tasks = $this->work->carried($user, $today)->get();
        if ($tasks->isEmpty()) {
            return null;
        }
        $item = new ChatItem([
            'kind' => 'moved',
            'state' => ChatItem::DRAFT,
            'title' => 'Moved '.$tasks->count().Str::plural(' task', $tasks->count()).' to today',
            'date' => $today,
            'data' => ['question' => 'save', 'tasks' => $tasks->map(fn (Task $task) => [
                'id' => $task->id, 'title' => $task->title, 'from' => $task->due_date->toDateString(),
            ])->all()],
        ]);
        $item->user()->associate($user);
        $item->message()->associate($message);
        if (! $this->asks($user)) {
            $this->move($user, $item);
        }
        $item->save();

        return $item;
    }

    private function move(User $user, ChatItem $item): void
    {
        Task::query()->whereBelongsTo($user)->open()->findMany(array_column($item->data['tasks'], 'id'))
            ->each(fn (Task $task) => $task->update(['due_date' => $item->date]));
        $this->saved($item, []);
    }

    public function confirm(User $user, ChatItem $item, ?Task $task): void
    {
        if ($item->kind === 'moved') {
            $this->move($user, $item);
            $item->save();

            return;
        }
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

    public function keep(User $user, ChatItem $item, string $as): void
    {
        $item->kind = $as;
        $item->state = ChatItem::DRAFT;
        $this->merge($item, ['question' => null, 'kept_as' => $as]);
        $as === 'journal' ? $this->journal($user, $item, Str::finish($item->data['text'], '.')) : $this->create($user, $item);
        $item->save();
    }

    public function setTime(User $user, ChatItem $item, int $minutes): void
    {
        $task = Task::query()->whereBelongsTo($user)->findOrFail($item->data['task_id']);
        $note = TaskNote::query()->whereBelongsTo($user)->find($item->data['note_id']);
        $note?->update(['minutes' => $minutes]);
        $block = TimeBlock::query()->whereBelongsTo($user)->find($item->data['block_id'] ?? null);
        $block?->update(['minutes' => min(max($minutes, Contract::TIME_BLOCK_MINUTES_MIN), Contract::TIME_BLOCK_MINUTES_MAX, self::DAY_MINUTES - $block->start_minute)]);

        $this->merge($item, ['minutes' => $minutes, 'suggested_time' => null]);
        $this->merge($item, ['note_id' => $note->id ?? $this->note($user, $item, $task, true)]);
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

        $this->merge($item, ['tracked_project' => $time['project']]);
        $this->setTime($user, $item, $time['minutes']);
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

    private function plan(User $user, ChatItem $item): void
    {
        $this->merge($item, ['planned' => true]);
        $this->asks($user) ? $this->merge($item, ['question' => 'save']) : $this->create($user, $item);
    }

    private function moment(User $user, ChatItem $item): void
    {
        $matches = $item->data['own'] && $this->rules($user)['match_tasks'] && $user->can('tasks.update')
            ? $this->matcher->open($user, $item->title, $item->date)
            : collect();
        if ($matches->isNotEmpty()) {
            $item->kind = 'task';
            $this->activity($user, $item);

            return;
        }
        if ($this->routine($user, $item->data, $item->title)) {
            $item->kind = 'task';
            $this->activity($user, $item);

            return;
        }
        $text = Str::finish($item->data['text'], '.');
        $item->title = Str::limit($item->data['text'], 190);
        if ($item->data['sure'] && ! $this->asks($user) && $user->can('journal.write')) {
            $item->kind = 'journal';
            $this->journal($user, $item, $text);
        } else {
            $work = ! $item->data['sure'] && ! Meaning::isSpoken($item->data['text']) && $this->instinct->looksLikeWork($user, $item->data['text']);
            $this->merge($item, ['question' => 'keep', 'looks_like_work' => $work]);
        }
    }

    public function routine(User $user, array $entry, string $title): bool
    {
        return ($entry['own'] ?? false) && $this->rules($user)['life_tasks'] && Meaning::isRoutine($title) && $user->can('tasks.create');
    }

    private function block(User $user, ChatItem $item, Task $task): ?int
    {
        $start = $item->data['start'] ?? null;
        if ($start === null || ! $user->can('planner.manage_time_blocks')) {
            return null;
        }
        $minutes = min(max($item->data['minutes'] ?? self::BLOCK_MINUTES, Contract::TIME_BLOCK_MINUTES_MIN), Contract::TIME_BLOCK_MINUTES_MAX, self::DAY_MINUTES - $start);
        $taken = TimeBlock::query()->whereBelongsTo($user)->whereDate('date', $item->date)
            ->where('start_minute', '<', $start + $minutes)
            ->whereRaw('start_minute + minutes > ?', [$start])
            ->exists();
        if ($taken || $minutes < Contract::TIME_BLOCK_MINUTES_MIN) {
            return null;
        }

        $block = new TimeBlock([
            'task_id' => $task->id,
            'title' => Str::limit($task->title, Contract::TIME_BLOCK_TITLE_MAX),
            'date' => $item->date,
            'start_minute' => $start,
            'minutes' => $minutes,
        ]);
        $block->user()->associate($user);
        $block->save();

        return $block->id;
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
        $planned = $item->data['planned'] ?? false;
        $suggestion = $this->rules($user)['suggest_types'] ? $this->advisor->taskType($user, $item->title) : null;
        $task = $user->tasks()->make([
            'title' => $item->title,
            'status' => $planned ? TaskStatus::NotStarted : TaskStatus::Completed,
            'due_date' => $planned ? $item->data['due'] : $item->date,
        ]);
        $task->completed_at = $planned ? null : $this->doneAt($item->date);
        $task->save();

        $this->saved($item, [
            'task_id' => $task->id,
            'created' => true,
            'suggested_type' => $suggestion,
            'suggested_time' => $planned ? null : $this->trackedTime($user, $item),
            'note_id' => $planned ? null : $this->note($user, $item, $task, false),
            'block_id' => $planned ? null : $this->block($user, $item, $task),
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
            'block_id' => $this->block($user, $item, $task),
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
