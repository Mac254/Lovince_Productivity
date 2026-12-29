<?php

namespace App\Modules\Chat\Reasoning;

use App\Modules\Users\Models\User;
use App\Shared\Support\CircuitBreaker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

final class Reasoner
{
    private const ROUNDS = 6;

    private const SYSTEM = <<<'TEXT'
        You answer questions inside LovinceTracker, a personal app where one person in Kenya records their work, tasks and money. Amounts are Kenya shillings (KES) unless an account says otherwise.

        Work out the answer step by step from the tools. Every number you state must come from a tool result or from arithmetic on those results; if the tools do not have what you need, say what is missing instead of guessing. Do not quote tax rates, M-Pesa charges, interest rates or other outside figures from memory.

        You may explain what the records show and do the arithmetic, such as what is left after known bills or how spending compares between months. Do not recommend investments, loans or other financial products, and do not present yourself as a licensed financial advisor.

        Reply in plain text, no markdown, in at most four short sentences. Give the answer first, then the one or two figures it rests on.
        TEXT;

    public function __construct(
        private readonly LanguageModel $model,
        private readonly Tools $tools,
        private readonly CircuitBreaker $breaker,
    ) {}

    public function ready(): bool
    {
        return $this->model->ready() && ! $this->breaker->open('claude');
    }

    public function answer(User $user, string $question, Carbon $today, bool $money): ?string
    {
        if (! $this->ready()) {
            return null;
        }

        $tools = $this->tools->for($user, $money);
        $system = self::SYSTEM."\n\nToday is {$today->format('l j F Y')} ({$today->toDateString()}).";
        $messages = [['role' => 'user', 'content' => $question]];

        try {
            for ($round = 0; $round < self::ROUNDS; $round++) {
                $turn = $this->model->reply($system, $messages, $tools);
                $this->breaker->success('claude');
                if (! $turn->wantsTools()) {
                    return $turn->text !== '' ? $turn->text : null;
                }
                $messages[] = ['role' => 'assistant', 'content' => $turn->content];
                $messages[] = ['role' => 'user', 'content' => array_map(fn (array $call) => $this->result($user, $call, $today), $turn->calls)];
            }
        } catch (Throwable $error) {
            $this->breaker->failure('claude', $error);
            Log::warning('Chat reasoning failed', ['error' => $error::class, 'message' => $error->getMessage()]);
        }

        return null;
    }

    private function result(User $user, array $call, Carbon $today): array
    {
        try {
            $content = json_encode($this->tools->run($user, $call['name'], $call['input'], $today), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $failed = false;
        } catch (InvalidArgumentException $error) {
            $content = $error->getMessage();
            $failed = true;
        }

        return ['type' => 'tool_result', 'toolUseID' => $call['id'], 'content' => $content, 'isError' => $failed];
    }
}
