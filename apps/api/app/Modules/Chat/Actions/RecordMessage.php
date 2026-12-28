<?php

namespace App\Modules\Chat\Actions;

use App\Modules\Chat\Models\ChatItem;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Reasoning\Reasoner;
use App\Modules\Chat\Services\Advisor;
use App\Modules\Chat\Services\MoneyAnswers;
use App\Modules\Chat\Services\Parser;
use App\Modules\Chat\Services\Voice;
use App\Modules\Chat\Services\Words;
use App\Modules\Chat\Services\WorkAnswers;
use App\Modules\Settings\Services\SettingsRegistry;
use App\Modules\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RecordMessage
{
    private const UNSAVED = [
        'missed' => 'No problem, I left this out',
        'question' => 'I can’t answer that one yet. Ask me what you did today, what’s left, or about your money',
        'unclear' => 'I didn’t catch what that was',
    ];

    private const CARRY = '/^(?=.*\b(?:yesterdays?|today|over|forward)\b)(?:(?:yes|ok|okay|sure|please|can you|could you) )*(?:move|carry|bring|shift|push|put|add|do) (?:(?:me|all|over|back) )*(?:them|those|everything|(?:my |the )?(?:unfinished |open |remaining )?(?:yesterdays?|tasks|work)\\b.*)(?: (?:all|over|forward|to|for|into|today|todays|list))*$/';

    private const NEEDS = [
        'money' => ['Money', ['accounting.create']],
        'journal' => ['Journal', ['journal.write']],
        'reading' => ['Books', ['books.create', 'tasks.create']],
        'plan' => ['Tasks', ['tasks.create']],
        'activity' => ['Tasks', ['tasks.create', 'tasks.update', 'tasks.log_work']],
    ];

    private const SWITCHES = ['money' => 'Money', 'journal' => 'Journal'];

    public function __construct(private readonly Parser $parser, private readonly SaveItem $save, private readonly SettingsRegistry $settings, private readonly Advisor $advisor, private readonly MoneyAnswers $answers, private readonly WorkAnswers $work, private readonly Voice $voice, private readonly FollowUp $followUp, private readonly Reasoner $reasoner) {}

    public function handle(User $user, string $body, string $key, Carbon $day): ChatMessage
    {
        try {
            return $this->find($user, $key) ?? DB::transaction(fn () => $this->record($user, $body, $key, $day));
        } catch (UniqueConstraintViolationException $error) {
            return $this->find($user, $key) ?? throw $error;
        }
    }

    private function find(User $user, string $key): ?ChatMessage
    {
        return ChatMessage::query()->whereBelongsTo($user)->where('client_key', $key)->first();
    }

    private function record(User $user, string $body, string $key, Carbon $day): ChatMessage
    {
        $message = new ChatMessage(['body' => $body, 'client_key' => $key, 'reply' => '']);
        $message->user()->associate($user)->save();

        $followed = $this->followUp->handle($user, $message);
        if ($followed) {
            $message->update(['reply' => Str::limit($followed[0], 990)]);

            return $message->setRelation('changed', $followed[1]);
        }

        $rules = $this->settings->resolve($user->settings)['chat'];
        $items = collect();
        $talk = [];
        $left = [];
        $whole = $this->whole($user, $message, $day, $rules['money']);
        if ($whole !== null) {
            $message->update(['reply' => Str::limit($whole, 990)]);

            return $message;
        }
        foreach ($this->entries($user, $body, $day, $rules['money']) as $entry) {
            $kind = $entry['kind'];
            $quoted = '“'.Str::limit($entry['title'], 80).'”';
            $answer = $kind === 'question' ? $this->answer($user, $entry['title'], $day, $rules['money']) ?? $this->reason($user, $entry['title'], $day, $rules) : null;
            if ($answer !== null) {
                $talk[] = $answer;
            } elseif ($kind === 'greeting') {
                $talk[] = $this->voice->smallTalk($user, $entry['title'], $day, $message->id);
            } elseif ($kind === 'doing') {
                $talk[] = $this->voice->doing($message->id, $entry['status'] ?? false);
            } elseif (isset(self::UNSAVED[$kind])) {
                $left[] = self::UNSAVED[$kind].": {$quoted}.";
            } elseif ($kind === 'moment' && ! $rules['journal'] && ! $this->save->routine($user, $entry, $entry['title'])) {
                $talk[] = $this->voice->moment($user, $entry['text'], $day, $message->id);
            } elseif (isset(self::SWITCHES[$kind]) && ! $rules[$kind]) {
                $left[] = self::SWITCHES[$kind]." is turned off in the Chat settings, so I left this out: {$quoted}.";
            } elseif (isset(self::NEEDS[$kind]) && ! $user->can(self::NEEDS[$kind][1])) {
                $left[] = 'Your account doesn’t have access to '.self::NEEDS[$kind][0].", so I left this out: {$quoted}.";
            } else {
                $item = $this->save->handle($user, $message, $entry);
                if ($kind === 'moment' && $item->kind !== 'task') {
                    $talk[] = $item->data['looks_like_work'] ?? false ? 'Is that something you finished?' : $this->voice->moment($user, $item->title, $day, $message->id);
                }
                $items->push($item);
            }
        }

        $message->update(['reply' => Str::limit($this->reply($user, $message, $items, $talk, $left), 990)]);

        return $message;
    }

    private function whole(User $user, ChatMessage $message, Carbon $day, bool $money): ?string
    {
        $said = Words::plain($message->body);
        if (preg_match(self::CARRY, $said)) {
            abort_unless($user->can('tasks.update'), 403, 'Your account doesn’t have access to Tasks.');
            $item = $this->save->carry($user, $message, $day);

            return match ($item?->state) {
                null => 'Nothing from yesterday is still open.',
                ChatItem::SAVED => $this->voice->saved($user, $item, false),
                default => 'Check this one before I save it.',
            };
        }

        return WorkAnswers::isRequest($message->body) ? $this->answer($user, $message->body, $day, $money) : null;
    }

    private function reason(User $user, string $question, Carbon $day, array $rules): ?string
    {
        return $rules['reasoning'] ? $this->reasoner->answer($user, $question, $day, $rules['money']) : null;
    }

    private function answer(User $user, string $question, Carbon $day, bool $money): ?string
    {
        return ($user->can('tasks.view') ? $this->work->answer($user, $question, $day, $money) : null)
            ?? ($money && $user->can('accounting.view') ? $this->answers->answer($user, $question, $day) : null);
    }

    private function entries(User $user, string $body, Carbon $day, bool $money): array
    {
        return collect($this->parser->parse($body, $day))->flatMap(function (array $entry) use ($user, $money) {
            $spending = $money ? $entry['spending'] ?? [] : [];

            return $spending && collect($spending)->every(fn (array $item) => $this->advisor->spends($user, $item['title'])) ? $spending : [$entry];
        })->all();
    }

    private function reply(User $user, ChatMessage $message, Collection $items, array $talk, array $left): string
    {
        $saved = $items->where('state', ChatItem::SAVED);
        $drafts = $items->where('state', ChatItem::DRAFT)->where('kind', '!=', 'moment')->count();

        $lines = array_filter([
            match ($saved->count()) {
                0 => null,
                1 => $this->voice->saved($user, $saved->first(), $items->count() === 1 && ! $this->justAsked($user, $message)),
                default => "Saved {$saved->count()} things.",
            },
            $drafts ? ($drafts === 1 ? 'Check this one before I save it.' : "Check these {$drafts} before I save them.") : null,
            ...$left,
        ]);
        $reply = implode("\n\n", array_filter([implode(' ', array_unique($talk)), implode(' ', $lines)]));

        return $reply !== '' ? $reply : 'Tell me about your day, or ask me what’s left.';
    }

    private function justAsked(User $user, ChatMessage $message): bool
    {
        $last = ChatMessage::query()->whereBelongsTo($user)->where('id', '<', $message->id)->latest('id')->value('reply');

        return str_contains((string) $last, Voice::HOW_LONG);
    }
}
