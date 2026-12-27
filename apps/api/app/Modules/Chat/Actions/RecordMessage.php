<?php

namespace App\Modules\Chat\Actions;

use App\Modules\Chat\Models\ChatItem;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\Advisor;
use App\Modules\Chat\Services\MoneyAnswers;
use App\Modules\Chat\Services\Parser;
use App\Modules\Settings\Services\SettingsRegistry;
use App\Modules\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RecordMessage
{
    private const UNSAVED = [
        'missed' => 'You said this didn’t happen, so I left it out',
        'plan' => 'This sounds like a plan, not something done, so add it in Tasks',
        'question' => 'I can answer questions about your spending, income, budgets, balances and debts, but not this one',
        'unclear' => 'I couldn’t tell what you did here',
    ];

    private const NEEDS = [
        'money' => ['Money', ['accounting.create']],
        'journal' => ['Journal', ['journal.write']],
        'reading' => ['Books', ['books.create', 'tasks.create']],
        'activity' => ['Tasks', ['tasks.create', 'tasks.update', 'tasks.log_work']],
    ];

    private const SWITCHES = ['money' => 'Money', 'journal' => 'Journal'];

    public function __construct(private readonly Parser $parser, private readonly SaveItem $save, private readonly SettingsRegistry $settings, private readonly Advisor $advisor, private readonly MoneyAnswers $answers) {}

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

        $rules = $this->settings->resolve($user->settings)['chat'];
        $left = [];
        $states = [];
        $answers = [];
        foreach ($this->entries($user, $body, $day, $rules['money']) as $entry) {
            $answer = $entry['kind'] === 'question' && $rules['money'] && $user->can('accounting.view') ? $this->answers->answer($user, $entry['title'], $day) : null;
            if ($answer !== null) {
                $answers[] = $answer;
            } elseif (isset(self::UNSAVED[$entry['kind']])) {
                $left[] = self::UNSAVED[$entry['kind']].': “'.Str::limit($entry['title'], 80).'”.';
            } elseif (isset(self::SWITCHES[$entry['kind']]) && ! $rules[$entry['kind']]) {
                $left[] = self::SWITCHES[$entry['kind']].' is turned off in the Chat settings, so I left this out: “'.Str::limit($entry['title'], 80).'”.';
            } elseif (isset(self::NEEDS[$entry['kind']]) && ! $user->can(self::NEEDS[$entry['kind']][1])) {
                $left[] = 'Your account doesn’t have access to '.self::NEEDS[$entry['kind']][0].', so I left this out: “'.Str::limit($entry['title'], 80).'”.';
            } elseif ($entry['kind'] !== 'greeting') {
                $states[] = $this->save->handle($user, $message, $entry)->state;
            }
        }

        $message->update(['reply' => Str::limit($this->reply($states, $left, $answers), 990)]);

        return $message;
    }

    private function entries(User $user, string $body, Carbon $day, bool $money): array
    {
        return collect($this->parser->parse($body, $day))->flatMap(function (array $entry) use ($user, $money) {
            $spending = $money ? $entry['spending'] ?? [] : [];

            return $spending && collect($spending)->every(fn (array $item) => $this->advisor->spends($user, $item['title'])) ? $spending : [$entry];
        })->all();
    }

    private function reply(array $states, array $left, array $answers): string
    {
        $counts = array_count_values($states);
        $saved = $counts[ChatItem::SAVED] ?? 0;
        $drafts = $counts[ChatItem::DRAFT] ?? 0;

        $lines = array_filter([
            $saved ? ($saved === 1 ? 'Saved.' : "Saved {$saved} things.") : null,
            $drafts ? ($drafts === 1 ? 'Check this one before I save it.' : "Check these {$drafts} before I save them.") : null,
            ...$left,
        ]);

        $reply = implode("\n\n", array_filter([...$answers, implode(' ', $lines)]));

        return $reply !== '' ? $reply : 'Tell me what you did, like “worked on Acme for 2 hours” or “spent 200 on lunch”.';
    }
}
