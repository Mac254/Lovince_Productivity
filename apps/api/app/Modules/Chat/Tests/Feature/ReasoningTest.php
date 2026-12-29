<?php

namespace App\Modules\Chat\Tests\Feature;

use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Chat\Reasoning\LanguageModel;
use App\Modules\Chat\Reasoning\Turn;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class ReasoningTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private FakeModel $model;

    protected function setUp(): void
    {
        parent::setUp();

        config(['chat.project_model' => '/nowhere/model.json']);
        $this->travelTo('2026-12-27 15:00:00');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->model = new FakeModel;
        $this->app->instance(LanguageModel::class, $this->model);
    }

    private function say(string $body): TestResponse
    {
        return $this->postJson('/api/v1/chat/messages', ['body' => $body, 'client_key' => (string) Str::uuid()]);
    }

    public function test_a_question_the_rules_cannot_answer_is_reasoned_from_the_records(): void
    {
        FinancialAccount::factory()->for($this->user)->create(['name' => 'M-Pesa', 'type' => 'mobile_money', 'currency' => 'KES']);
        $this->model->turns = [
            new Turn('', [['id' => 'call_1', 'name' => 'account_balances', 'input' => []]], [['type' => 'tool_use', 'id' => 'call_1', 'name' => 'account_balances', 'input' => []]]),
            new Turn('Not yet: you have KES 0.00 on M-Pesa.', [], []),
        ];

        $this->say('can I afford a 20000 phone this month?')
            ->assertCreated()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.reply', 'Not yet: you have KES 0.00 on M-Pesa.');

        $this->assertStringContainsString('Sunday 27 December 2026', $this->model->systems[0]);
        $this->assertContains('account_balances', array_column($this->model->tools[0], 'name'));
        $result = $this->model->messages[1][2]['content'][0];
        $this->assertSame('call_1', $result['toolUseID']);
        $this->assertFalse($result['isError']);
        $this->assertStringContainsString('"account":"M-Pesa"', $result['content']);
        $this->assertStringContainsString('"balance":"KES 0.00"', $result['content']);
    }

    public function test_a_bad_tool_call_is_reported_back_to_the_model(): void
    {
        $this->model->turns = [
            new Turn('', [['id' => 'call_1', 'name' => 'income_and_spending', 'input' => ['from' => 'last week', 'to' => '2026-12-27']]], []),
            new Turn('I could not read that range.', [], []),
        ];

        $this->say('should I cut back on food spending?')->assertJsonPath('data.reply', 'I could not read that range.');

        $result = $this->model->messages[1][2]['content'][0];
        $this->assertTrue($result['isError']);
        $this->assertSame('Dates must be YYYY-MM-DD.', $result['content']);
    }

    public function test_money_tools_are_left_out_when_money_is_turned_off(): void
    {
        $this->patchJson('/api/v1/settings', ['chat' => ['money' => false]])->assertOk();
        $this->model->turns = [new Turn('You finished nothing yet today.', [], [])];

        $this->say('should I cut back on work?')->assertJsonPath('data.reply', 'You finished nothing yet today.');

        $this->assertSame(['tasks'], array_column($this->model->tools[0], 'name'));
    }

    public function test_it_falls_back_when_claude_is_off_unset_or_failing(): void
    {
        $this->model->failing = true;
        $this->assertStringContainsString('can’t answer that one', $this->say('should I buy a phone?')->json('data.reply'));

        $this->model->failing = false;
        $this->model->ready = false;
        $this->assertStringContainsString('can’t answer that one', $this->say('should I buy a phone?')->json('data.reply'));

        $this->model->ready = true;
        $this->model->systems = [];
        $this->patchJson('/api/v1/settings', ['chat' => ['reasoning' => false]])->assertOk();
        $this->assertStringContainsString('can’t answer that one', $this->say('should I buy a phone?')->json('data.reply'));
        $this->assertSame([], $this->model->systems);
    }

    public function test_repeated_claude_failures_stop_calling_it_for_a_minute(): void
    {
        $this->model->failing = true;
        foreach (range(1, 3) as $attempt) {
            $this->say('should I buy a phone?')->assertCreated();
        }
        $this->assertCount(3, $this->model->systems);

        $reply = $this->say('should I buy a phone?')->json('data.reply');
        $this->assertStringContainsString('can’t answer that one', $reply);
        $this->assertCount(3, $this->model->systems);

        $this->model->failing = false;
        $this->travel(61)->seconds();
        $this->say('should I buy a phone?')->assertCreated();
        $this->assertCount(4, $this->model->systems);
    }

    public function test_questions_the_rules_answer_never_reach_claude(): void
    {
        $this->say('what did I do today?')->assertCreated();

        $this->assertSame([], $this->model->systems);
    }
}

final class FakeModel implements LanguageModel
{
    public array $turns = [];

    public array $systems = [];

    public array $messages = [];

    public array $tools = [];

    public bool $ready = true;

    public bool $failing = false;

    public function ready(): bool
    {
        return $this->ready;
    }

    public function reply(string $system, array $messages, array $tools): Turn
    {
        $this->systems[] = $system;
        $this->messages[] = $messages;
        $this->tools[] = $tools;
        if ($this->failing) {
            throw new RuntimeException('Network down');
        }

        return array_shift($this->turns) ?? new Turn('', [], []);
    }
}
