<?php

namespace App\Modules\Chat\Reasoning;

use Anthropic\Client;
use Anthropic\Messages\ToolUseBlock;

final class Claude implements LanguageModel
{
    private const MAX_TOKENS = 4000;

    private ?Client $client = null;

    public function __construct(
        #[\SensitiveParameter] private readonly ?string $key,
        private readonly string $model,
        private readonly float $timeout,
    ) {}

    public function ready(): bool
    {
        return (string) $this->key !== '';
    }

    public function reply(string $system, array $messages, array $tools): Turn
    {
        $this->client ??= new Client(apiKey: $this->key, requestOptions: ['timeout' => $this->timeout, 'maxRetries' => 1]);
        $response = $this->client->messages->create(
            model: $this->model,
            maxTokens: self::MAX_TOKENS,
            system: $system,
            tools: $tools,
            messages: $messages,
        );

        $text = '';
        $calls = [];
        foreach ($response->content as $block) {
            if ($block instanceof ToolUseBlock) {
                $calls[] = ['id' => $block->id, 'name' => $block->name, 'input' => (array) $block->input];
            } elseif ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return new Turn(trim($text), $response->stopReason === 'tool_use' ? $calls : [], $response->content);
    }
}
