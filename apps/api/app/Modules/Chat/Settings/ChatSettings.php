<?php

namespace App\Modules\Chat\Settings;

use App\Shared\Support\Settings\Setting;
use App\Shared\Support\Settings\SettingsModule;

class ChatSettings extends SettingsModule
{
    public function key(): string
    {
        return 'chat';
    }

    public function label(): string
    {
        return 'Chat';
    }

    public function description(): ?string
    {
        return 'Say what you did and it’s recorded. Everything is read on this computer, except questions sent to Claude when that is on.';
    }

    public function order(): int
    {
        return 26;
    }

    public function settings(): array
    {
        return [
            Setting::toggle('enabled', 'Use Chat', true, 'Turn the whole module on or off. Everything it already recorded stays.'),
            Setting::choice('saving', 'Saving', [
                'clear' => 'Save clear entries',
                'ask' => 'Always ask first',
            ], 'clear', 'Money, repeats and unclear matches are always checked with you first.'),
            Setting::toggle('match_tasks', 'Tick off open tasks', true, 'Finish the open task your message matches. When off, a new finished task is added instead.'),
            Setting::toggle('life_tasks', 'Everyday life as tasks', true, 'Waking up, meals, chores and outings you mention become finished tasks, placed on the Planner when you say the time. When off, they go to your journal.'),
            Setting::toggle('reading', 'Reading and podcasts', true, 'Log books and podcasts on your shelf. When off, they’re added as finished tasks.'),
            Setting::toggle('money', 'Money', true, 'Prepare transactions and debts you mention, and answer questions about your spending, budgets and balances.'),
            Setting::toggle('journal', 'Journal', true, 'Write to your journal, and draft an entry from what a day has recorded.'),
            Setting::toggle('tracked_time', 'Use my trained model', true, 'It recognises the project you mention and offers the time tracked on it that day.'),
            Setting::toggle('suggest_types', 'Suggest task types', true, 'Offer a type learned from your own tasks.'),
            Setting::toggle('reasoning', 'Answer harder questions with Claude', true, 'Questions the chat can’t answer itself are sent to Claude, with the figures it looks up from your records. Needs ANTHROPIC_API_KEY on the server.'),
        ];
    }
}
