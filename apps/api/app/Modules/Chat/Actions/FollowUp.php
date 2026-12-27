<?php

namespace App\Modules\Chat\Actions;

use App\Modules\Chat\Models\ChatItem;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\Parser;
use App\Modules\Chat\Services\WorkAnswers;
use App\Modules\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FollowUp
{
    private const REMEMBERED_HOURS = 6;

    private const THAT = '(?:it|that|this|them|the last one)';

    private const PATTERNS = [
        'journal' => '(?:(?:yes|ok|okay|sure|no),? )?(?:please )?(?:add|put|save|write|keep) '.self::THAT.' (?:to|in|into) (?:my |the )?(?:journal|diary)|(?:to |in )?(?:my )?journal(?: please)?',
        'task' => '(?:(?:yes|ok|okay|sure|no),? )?(?:please )?(?:add|save|mark|make|keep|record) '.self::THAT.' (?:as )?(?:an? )?(?:done|finished|completed)?(?: ?task)?|i (?:finished|did) '.self::THAT,
        'undo' => '(?:no,? )?(?:please )?(?:undo|remove|delete|take back)(?: '.self::THAT.')?|(?:don\'?t|do not) (?:save|record|add) '.self::THAT,
        'life' => '(?:no,? )?(?:'.self::THAT.' (?:is not|isn\'?t|was not|wasn\'?t)|that\'?s not|it\'?s not|not) (?:an? )?(?:finished )?(?:task|work)',
        'no' => 'no|nope|nah|no thanks|no thank you|never ?mind|cancel|skip(?: it)?|leave it|hapana',
        'yes' => 'yes|yeah|yep|yup|yes please|sure|ok|okay|do it|go ahead|correct|right|ndio|save it',
    ];

    public function __construct(private readonly SaveItem $save, private readonly UndoItem $undo, private readonly Parser $parser) {}

    public function handle(User $user, ChatMessage $message): ?array
    {
        $said = trim(str_replace('’', "'", $message->body), " \t\n.!,");
        $items = $this->lastItems($user, $message);
        if ($items->isEmpty()) {
            return null;
        }

        foreach (self::PATTERNS as $intent => $pattern) {
            if (preg_match('/^(?:'.$pattern.')$/i', $said)) {
                return $this->guard(fn () => match ($intent) {
                    'journal' => $this->keep($user, $items, 'journal'),
                    'task' => $this->keep($user, $items, 'task'),
                    'undo' => $this->takeBack($user, $items, ChatItem::SAVED) ?? $this->takeBack($user, $items, ChatItem::DRAFT),
                    'life' => $this->notWork($user, $items),
                    'no' => $this->takeBack($user, $items, ChatItem::DRAFT),
                    'yes' => $this->agree($user, $items),
                });
            }
        }

        $minutes = $this->parser->duration($said);

        return $minutes ? $this->guard(fn () => $this->time($user, $items, $minutes)) : null;
    }

    private function lastItems(User $user, ChatMessage $message): Collection
    {
        $last = ChatItem::query()->whereBelongsTo($user)->where('chat_message_id', '<', $message->id)
            ->where('created_at', '>=', now()->subHours(self::REMEMBERED_HOURS))->max('chat_message_id');

        return $last ? ChatItem::query()->whereBelongsTo($user)->where('chat_message_id', $last)->lockForUpdate()->orderBy('id')->get() : collect();
    }

    private function guard(callable $work): ?array
    {
        try {
            return DB::transaction(fn () => $work());
        } catch (HttpException $refused) {
            return [$refused->getMessage(), collect()];
        }
    }

    private function keep(User $user, Collection $items, string $as): ?array
    {
        $kept = $items->filter(fn (ChatItem $item) => ($item->state !== ChatItem::UNDONE || isset($item->data['kept_as'])) && $item->kind !== $as && in_array($item->kind, ['moment', 'task', 'journal'], true));
        if ($kept->isEmpty()) {
            return $items->where('state', ChatItem::SAVED)->contains('kind', $as)
                ? [$as === 'journal' ? 'It’s already in your journal.' : 'It’s already in your tasks.', collect()]
                : null;
        }
        abort_unless($user->can($as === 'journal' ? 'journal.write' : 'tasks.create'), 403, 'Your account doesn’t have access to that.');

        foreach ($kept as $item) {
            if ($item->state === ChatItem::SAVED) {
                $this->undo->handle($user, $item);
            }
            $this->save->keep($user, $item, $as);
        }

        return [match (true) {
            $kept->contains('state', ChatItem::DRAFT) => 'That day’s journal entry is full, so I couldn’t add it.',
            $as === 'journal' => 'Okay, it’s in your journal now.',
            default => 'Okay, saved as done.',
        }, $kept];
    }

    private function takeBack(User $user, Collection $items, string $state): ?array
    {
        $taken = $items->where('state', $state);
        if ($taken->isEmpty()) {
            return null;
        }
        $taken->each(fn (ChatItem $item) => $this->undo->handle($user, $item));

        return [$state === ChatItem::SAVED ? 'Okay, I’ve taken that back.' : 'No problem, nothing was saved.', $taken];
    }

    private function notWork(User $user, Collection $items): ?array
    {
        $tasks = $items->where('kind', 'task')->where('state', ChatItem::SAVED);
        if ($tasks->isEmpty()) {
            return null;
        }
        foreach ($tasks as $item) {
            $this->undo->handle($user, $item);
            $item->update(['data' => [...$item->data, 'kept_as' => 'none']]);
        }

        return ['Understood, I’ve taken it back and I’ll remember that. Want it in your journal instead? Say “put it in my journal”.', $tasks];
    }

    private function agree(User $user, Collection $items): ?array
    {
        $drafts = $items->where('state', ChatItem::DRAFT);
        if ($drafts->isEmpty()) {
            return null;
        }
        if ($drafts->contains('kind', 'money')) {
            return ['Check the amount and account on the card, then press Save. I never record money without that.', collect()];
        }
        if ($drafts->count() > 1) {
            return ['Which one? Use the buttons on the cards above.', collect()];
        }

        $item = $drafts->first();
        if ($item->kind === 'moment') {
            return $this->keep($user, $drafts, $item->data['looks_like_work'] ? 'task' : 'journal');
        }
        if ($item->kind === 'moved') {
            abort_unless($user->can('tasks.update'), 403, 'Your account doesn’t have access to that.');
            $this->save->confirm($user, $item, null);

            return ["{$item->title}.", $drafts];
        }
        if (! in_array($item->data['question'] ?? null, ['save', 'again'], true)) {
            return ['Choose one on the card above and I’ll save it.', collect()];
        }
        abort_unless($user->can($item->kind === 'reading' ? 'books.create' : 'tasks.create'), 403, 'Your account doesn’t have access to that.');
        $this->save->confirm($user, $item, null);

        return ['Saved “'.Str::limit($item->title, 80).'”.', $drafts];
    }

    private function time(User $user, Collection $items, int $minutes): ?array
    {
        $tasks = $items->where('kind', 'task')->where('state', ChatItem::SAVED)->reject(fn (ChatItem $item) => $item->data['planned'] ?? false);
        if ($tasks->isEmpty()) {
            return null;
        }
        if ($tasks->count() > 1) {
            return ['Which task was that for? Tell me like “worked on the website for 2 hours”.', collect()];
        }
        abort_unless($user->can('tasks.log_work'), 403, 'Your account doesn’t have access to that.');
        $item = $tasks->first();
        $this->save->setTime($user, $item, $minutes);

        return ['Got it, '.WorkAnswers::length($minutes).' on “'.Str::limit($item->title, 80).'”.', $tasks];
    }
}
