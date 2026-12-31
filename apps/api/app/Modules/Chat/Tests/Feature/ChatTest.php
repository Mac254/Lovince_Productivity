<?php

namespace App\Modules\Chat\Tests\Feature;

use App\Modules\Accounting\Models\Category;
use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Accounting\Models\Transaction;
use App\Modules\Books\Models\Book;
use App\Modules\Books\Models\BookReading;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\ProjectModel;
use App\Modules\Goals\Models\Goal;
use App\Modules\Journal\Models\JournalEntry;
use App\Modules\Planner\Models\TimeBlock;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskNote;
use App\Modules\Tasks\Models\TaskType;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['chat.project_model' => '/nowhere/model.json']);
        $this->travelTo('2026-12-27 15:00:00');
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function say(string $body, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/chat/messages', ['body' => $body, 'client_key' => (string) Str::uuid(), ...$extra]);
    }

    private function undo(int $item): TestResponse
    {
        return $this->postJson("/api/v1/chat/items/{$item}/undo");
    }

    private function book(string $title, string $kind = 'book'): Book
    {
        $book = new Book(['title' => $title, 'kind' => $kind]);
        $book->user()->associate($this->user)->save();

        return $book;
    }

    public function test_it_records_finished_work_with_its_time_and_undoes_it(): void
    {
        $item = $this->say('Yesterday I designed the Atlas poster for 2 hours')
            ->assertCreated()
            ->assertJsonPath('data.items.0.minutes', 120)
            ->json('data.items.0');

        $task = Task::query()->sole();
        $this->assertSame('Designed the Atlas poster', $task->title);
        $this->assertSame('completed', $task->status->value);
        $this->assertSame('2026-12-26', $task->completed_at->toDateString());
        $this->assertSame(120, TaskNote::query()->sole()->minutes);

        $this->undo($item['id'])->assertOk()->assertJsonPath('data.state', 'undone');
        $this->assertSame(0, Task::query()->count() + TaskNote::query()->count());
        $this->undo($item['id'])->assertOk();
    }

    public function test_it_completes_the_open_task_and_undo_reopens_it(): void
    {
        $task = Task::factory()->for($this->user)->create(['title' => 'Wash the dishes']);

        $item = $this->say('washed the dishes')->assertJsonPath('data.items.0.created', false)->json('data.items.0.id');
        $this->assertSame('completed', $task->refresh()->status->value);
        $this->assertSame(1, Task::query()->count());

        $this->undo($item)->assertOk();
        $this->assertSame('not_started', $task->refresh()->status->value);
        $this->assertNull($task->completed_at);
    }

    public function test_worked_on_logs_time_without_finishing_the_task(): void
    {
        $task = Task::factory()->for($this->user)->create(['title' => 'Acme payments page']);

        $this->say('worked on Acme payments page for 45 minutes')->assertJsonPath('data.items.0.ongoing', true);

        $this->assertSame('in_progress', $task->refresh()->status->value);
        $this->assertSame(45, $task->notes()->sole()->minutes);
    }

    public function test_it_only_ticks_the_habit_for_the_day_you_said(): void
    {
        $today = Task::factory()->for($this->user)->dueOn('2026-12-27')->create(['title' => 'Exercise', 'habit' => 'Exercise']);
        $yesterday = Task::factory()->for($this->user)->dueOn('2026-12-26')->create(['title' => 'Exercise', 'habit' => 'Exercise']);

        $this->say('exercised yesterday')->assertCreated();

        $this->assertSame('completed', $yesterday->refresh()->status->value);
        $this->assertSame('not_started', $today->refresh()->status->value);
    }

    public function test_it_asks_which_task_when_two_fit_equally(): void
    {
        $first = Task::factory()->for($this->user)->create(['title' => 'Harbor website header']);
        Task::factory()->for($this->user)->create(['title' => 'Harbor website footer']);

        $item = $this->say('finished the Harbor website')
            ->assertJsonPath('data.items.0.state', 'draft')
            ->assertJsonCount(2, 'data.items.0.choices')
            ->json('data.items.0.id');
        $this->assertSame(0, Task::query()->where('status', 'completed')->count());

        $other = Task::factory()->for($this->user)->create(['title' => 'Something else']);
        $this->postJson("/api/v1/chat/items/{$item}/confirm", ['task_id' => $other->id])->assertNotFound();
        $this->postJson("/api/v1/chat/items/{$item}/confirm", ['task_id' => $first->id])->assertOk()->assertJsonPath('data.state', 'saved');
        $this->assertSame('completed', $first->refresh()->status->value);
        $this->postJson("/api/v1/chat/items/{$item}/confirm")->assertConflict();
    }

    public function test_it_asks_before_recording_the_same_thing_twice(): void
    {
        $this->say('cooked lunch')->assertJsonPath('data.items.0.state', 'saved');
        $item = $this->say('cooked lunch')->assertJsonPath('data.items.0.question', 'again')->json('data.items.0.id');
        $this->assertSame(1, Task::query()->count());

        $this->postJson("/api/v1/chat/items/{$item}/confirm")->assertOk();
        $this->assertSame(2, Task::query()->count());
    }

    public function test_money_waits_for_confirmation_and_undo_voids_it(): void
    {
        $account = FinancialAccount::factory()->for($this->user)->create(['name' => 'Mobile', 'currency' => 'KES']);
        $food = Category::factory()->for($this->user)->create(['kind' => 'expense', 'name' => 'Food']);
        $input = ['type' => 'expense', 'account_id' => $account->id, 'category_id' => $food->id, 'amount' => '1250.50', 'description' => 'Lunch', 'date' => '2026-12-27'];
        $past = Transaction::query()->findOrFail($this->postJson('/api/v1/accounting/transactions', $input, ['Idempotency-Key' => 'earlier-lunch'])->json('data.id'));

        $item = $this->say('spent 1,250.50 on lunch')
            ->assertJsonPath('data.items.0.state', 'draft')
            ->assertJsonPath('data.items.0.amount', '1250.50')
            ->assertJsonPath('data.items.0.account_id', $account->id)
            ->assertJsonPath('data.items.0.category_id', $food->id)
            ->json('data.items.0.id');
        $this->assertSame(1, Transaction::query()->count());

        $save = fn (array $changes = []) => $this->postJson("/api/v1/chat/items/{$item}/transaction", [...$input, ...$changes], ['Idempotency-Key' => "chat-item-{$item}"]);
        $save(['amount' => '0'])->assertUnprocessable();
        $save()->assertOk()->assertJsonPath('data.state', 'saved');
        $save()->assertConflict();

        $saved = Transaction::query()->whereKeyNot($past->id)->sole();
        $this->assertSame(125050, $saved->amount);
        $unbalanced = DB::table('accounting_journal_lines')->groupBy('journal_entry_id')->havingRaw('SUM(debit) <> SUM(credit)')->pluck('journal_entry_id');
        $this->assertCount(0, $unbalanced);

        $this->undo($item)->assertOk();
        $this->assertSame('voided', $saved->refresh()->status->value);
        $this->assertSame('posted', $past->refresh()->status->value);
    }

    public function test_reading_goes_to_the_book_and_a_second_sitting_is_checked(): void
    {
        $book = $this->book('The Long Walk');

        $item = $this->say('read 2 chapters of The Long Walk for 40 minutes')
            ->assertJsonPath('data.items.0.kind', 'reading')->json('data.items.0.id');
        $reading = BookReading::query()->whereBelongsTo($book)->sole();
        $this->assertSame([2, 40], [$reading->chapters, $reading->minutes]);
        $this->assertSame(0, Task::query()->count());

        $this->say('read The Long Walk for 10 minutes')->assertJsonPath('data.items.0.question', 'again');
        $this->assertSame(1, BookReading::query()->count());

        $this->undo($item)->assertOk();
        $this->assertSame(0, BookReading::query()->count());
    }

    public function test_a_journal_note_is_added_below_and_undo_removes_only_it(): void
    {
        $this->user->journalEntries()->create(['date' => '2026-12-27', 'body' => 'Morning pages.']);

        $item = $this->say('journal: Grateful for home')->json('data.items.0.id');
        $this->assertSame("Morning pages.\n\nGrateful for home", JournalEntry::query()->sole()->body);

        $this->undo($item)->assertOk();
        $this->assertSame('Morning pages.', JournalEntry::query()->sole()->body);
    }

    public function test_it_drafts_a_past_days_journal_from_what_was_recorded(): void
    {
        $this->say('Yesterday I painted the fence');
        $tracked = new TrackedTime(['date' => '2026-12-26', 'kind' => 'project', 'name' => 'Acme site', 'seconds' => 6780]);
        $tracked->user()->associate($this->user)->save();

        $drafted = $this->say('write my journal for yesterday')->assertJsonPath('data.items.0.question', 'journal');
        $this->assertStringStartsWith('# Saturday, 26 December', $drafted->json('data.items.0.text'));
        $this->assertStringContainsString('- **Painted the fence', $drafted->json('data.items.0.text'));
        $this->assertStringContainsString('- **Time tracked:** Acme site (1h 53m).', $drafted->json('data.items.0.text'));
        $item = $drafted->json('data.items.0.id');
        $this->assertSame(0, JournalEntry::query()->count());

        $this->postJson("/api/v1/chat/items/{$item}/journal", ['body' => ' '])->assertUnprocessable();
        $this->postJson("/api/v1/chat/items/{$item}/journal", ['body' => 'Painted all day.'])->assertOk()->assertJsonPath('data.state', 'saved');
        $this->postJson("/api/v1/chat/items/{$item}/journal", ['body' => 'Again.'])->assertConflict();
        $entry = JournalEntry::query()->sole();
        $this->assertSame(['2026-12-26', 'Painted all day.'], [$entry->date->toDateString(), $entry->body]);

        $this->undo($item)->assertOk();
        $this->assertSame(0, JournalEntry::query()->count());
    }

    private function account(string $name, string $type, array $extra = []): FinancialAccount
    {
        return FinancialAccount::factory()->for($this->user)->create(['name' => $name, 'type' => $type, 'currency' => 'KES', ...$extra]);
    }

    private function record(array $input): void
    {
        $this->postJson('/api/v1/accounting/transactions', ['date' => '2026-12-20', 'description' => 'Entry', ...$input], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
    }

    public function test_several_amounts_and_bare_everyday_spending_become_drafts(): void
    {
        $this->account('Mobile', 'mobile_money');

        $this->say('bought airtime 50 and lunch 200')
            ->assertJsonPath('data.items.*.amount', ['50', '200'])
            ->assertJsonPath('data.items.*.state', ['draft', 'draft']);
        $this->say('lunch 250')->assertJsonPath('data.items.0.kind', 'money')->assertJsonPath('data.items.0.amount', '250');
        $this->say('Booked meeting room 250')->assertJsonPath('data.items.0.kind', 'task');
        $this->say('spent 13 on a charge for the KES 1000 sent to Sam')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.amount', null)
            ->assertJsonPath('data.items.0.amounts', ['13', '1000']);
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_debts_move_between_the_right_accounts(): void
    {
        $mobile = $this->account('Mobile', 'mobile_money');
        $owed = $this->account('Owed to Sam', 'credit');
        $lent = $this->account('Owed by Ann', 'other', ['archived_at' => now()]);
        $this->record(['type' => 'income', 'account_id' => $mobile->id, 'amount' => '5000']);

        foreach (['borrowed 300 from Sam' => [$owed->id, $mobile->id], 'paid Sam back 300' => [$mobile->id, $owed->id]] as $text => [$from, $to]) {
            $this->say($text)
                ->assertJsonPath('data.items.0.transaction_type', 'transfer')
                ->assertJsonPath('data.items.0.account_id', $from)
                ->assertJsonPath('data.items.0.to_account_id', $to)
                ->assertJsonPath('data.items.0.notice', null);
        }
        $this->assertStringContainsString($lent->name, $this->say('lent Ann 200')->assertJsonPath('data.items.0.to_account_id', null)->json('data.items.0.notice'));
        $this->assertStringContainsString('Owed by Joe', $this->say('lent Joe 200')->json('data.items.0.notice'));
    }

    public function test_it_answers_money_questions_from_the_users_own_ledger(): void
    {
        $mobile = $this->account('Mobile', 'mobile_money');
        $owed = $this->account('Owed to Sam', 'credit');
        $sacco = $this->account('Sacco', 'sacco');
        $food = Category::factory()->for($this->user)->create(['kind' => 'expense', 'name' => 'Food']);
        $this->record(['type' => 'income', 'account_id' => $mobile->id, 'amount' => '5000']);
        $this->record(['type' => 'expense', 'account_id' => $mobile->id, 'category_id' => $food->id, 'amount' => '1250.50', 'description' => 'Pilau']);
        $this->record(['type' => 'expense', 'account_id' => $mobile->id, 'category_id' => $food->id, 'amount' => '99', 'date' => '2026-11-20']);
        $this->record(['type' => 'transfer', 'account_id' => $owed->id, 'to_account_id' => $mobile->id, 'amount' => '400']);
        $this->record(['type' => 'income', 'account_id' => $sacco->id, 'amount' => '2000']);
        $this->postJson('/api/v1/accounting/budgets', ['category_id' => $food->id, 'amount' => '1000', 'currency' => 'KES'])->assertCreated();

        $stranger = User::factory()->create();
        $theirs = FinancialAccount::factory()->for($stranger)->create(['name' => 'Secret', 'currency' => 'KES']);
        $this->actingAs($stranger);
        $this->record(['type' => 'expense', 'account_id' => $theirs->id, 'amount' => '7777', 'description' => 'Pilau']);
        $this->actingAs($this->user);

        foreach ([
            'how much did I spend on food this month?' => 'You spent KES 1,250.50 on Food this month.',
            'how much did I spend on food in November?' => 'You spent KES 99 on Food in November 2026.',
            'how much did I spend on pilau?' => 'You spent KES 1,250.50 this month across 1 entry that mentions “pilau”.',
            'am I over budget on food?' => 'Food: KES 1,250.50 of KES 1,000, KES 250.50 over',
            'how much do I have?' => 'Mobile: KES 4,050.50',
            'what do I owe Sam?' => 'Owed to Sam: you owe KES 400',
            'how much in total' => 'Total: KES 6,050.50',
            'what is my net worth?' => 'Total: KES 6,050.50',
            'how much did I spend in total this month?' => 'You spent KES 1,250.50 this month.',
            'how much did I earn this month?' => 'You received KES 7,000 this month.',
            'how much did I spend three weeks ago?' => 'can’t answer that one',
            'what is the weather?' => 'can’t answer that one',
        ] as $question => $expected) {
            $reply = $this->say($question)->assertJsonCount(0, 'data.items')->json('data.reply');
            $this->assertStringContainsString($expected, $reply, $question);
            $this->assertStringNotContainsString('Secret', $reply);
        }

        $this->set(['money' => false]);
        $this->assertStringNotContainsString('KES', $this->say('how much do I have?')->json('data.reply'));
    }

    private function set(array $settings): void
    {
        $this->patchJson('/api/v1/settings', ['chat' => $settings])->assertOk();
        $this->user->refresh();
    }

    public function test_always_ask_first_saves_nothing_until_confirmed(): void
    {
        $this->set(['saving' => 'ask']);
        $task = Task::factory()->for($this->user)->create(['title' => 'Wash the dishes']);
        $this->book('Atomic Habits');

        $items = $this->say('Washed the dishes, cooked supper and read Atomic Habits for 20 minutes. Feeling rested')
            ->assertJsonPath('data.items.*.state', ['draft', 'draft', 'draft', 'draft'])
            ->assertJsonPath('data.items.*.question', ['which', 'save', 'save', 'journal'])
            ->json('data.items.*.id');
        $this->assertSame(0, Task::query()->where('status', 'completed')->count() + BookReading::query()->count() + JournalEntry::query()->count());

        $this->postJson("/api/v1/chat/items/{$items[0]}/confirm", ['task_id' => $task->id])->assertOk();
        $this->postJson("/api/v1/chat/items/{$items[1]}/confirm")->assertOk();
        $this->postJson("/api/v1/chat/items/{$items[2]}/confirm")->assertOk();
        $this->postJson("/api/v1/chat/items/{$items[3]}/journal", ['body' => 'Feeling rested'])->assertOk();
        $this->assertSame(2, Task::query()->where('status', 'completed')->count());
        $this->assertSame([20, 'Feeling rested'], [BookReading::query()->sole()->minutes, JournalEntry::query()->sole()->body]);
    }

    public function test_each_part_can_be_turned_off(): void
    {
        $this->set(['money' => false, 'journal' => false, 'reading' => false, 'match_tasks' => false, 'suggest_types' => false]);
        $open = Task::factory()->for($this->user)->create(['title' => 'Wash the dishes', 'task_type_id' => TaskType::factory()->for($this->user)->create()->id]);
        $this->book('Atomic Habits');

        $reply = $this->say('spent 200 on lunch. Feeling rested')->assertJsonCount(0, 'data.items')->json('data.reply');
        $this->assertStringContainsString('Money is turned off', $reply);
        $this->assertStringContainsString('Journal is turned off', $reply);

        $this->say('read Atomic Habits')->assertJsonPath('data.items.0.kind', 'task');
        $this->say('washed the dishes')->assertJsonPath('data.items.0.created', true)->assertJsonPath('data.items.0.suggested_type', null);
        $this->assertSame('not_started', $open->refresh()->status->value);
        $this->assertSame(0, BookReading::query()->count() + JournalEntry::query()->count());
    }

    public function test_things_not_done_are_left_out_and_plans_become_open_tasks(): void
    {
        $reply = $this->say("I didn't exercise. I need to buy sheets tomorrow.")
            ->assertCreated()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.planned', true)->json('data.reply');

        $this->assertStringContainsString('left this out', $reply);
        $this->assertStringContainsString('for tomorrow', $reply);
        $task = Task::query()->sole();
        $this->assertSame(['Buy sheets', 'not_started', '2026-12-28', null], [$task->title, $task->status->value, $task->due_date->toDateString(), $task->completed_at]);
        $this->say('undo')->assertJsonPath('data.changed.0.state', 'undone');
        $this->assertSame(0, Task::query()->count());
    }

    public function test_routines_become_tasks_and_events_go_to_the_journal(): void
    {
        $this->say('i have woken up')->assertJsonPath('data.items.0.kind', 'task')->assertJsonPath('data.items.0.state', 'saved');
        $this->say('and electricity got lost')->assertJsonPath('data.items.0.kind', 'journal');
        foreach (['hello', 'thanks', "i'm working on the Atlas site", 'good night'] as $talk) {
            $this->assertNotSame('', $this->say($talk)->assertJsonCount(0, 'data.items')->json('data.reply'));
        }
        $this->say('the neighbours are noisy')->assertJsonPath('data.items.0.kind', 'moment')->assertJsonPath('data.items.0.state', 'draft');

        $task = Task::query()->sole();
        $this->assertSame(['Woken up', 'completed'], [$task->title, $task->status->value]);
        $this->assertSame('Electricity got lost.', JournalEntry::query()->sole()->body);

        $this->set(['life_tasks' => false]);
        $this->say('watched a movie')->assertJsonPath('data.items.0.kind', 'journal');
        $this->assertSame(1, Task::query()->count());
    }

    public function test_a_run_on_message_with_typos_is_split_and_timed(): void
    {
        $this->say('i got up at 6:45 sswept the yard cleaned myu room and now i am at my desk')
            ->assertCreated()
            ->assertJsonPath('data.items.*.kind', ['task', 'task', 'task'])
            ->assertJsonPath('data.items.*.title', ['Got up at 6:45', 'Swept the yard', 'Cleaned my room'])
            ->assertJsonPath('data.reply', fn (string $reply) => ! str_contains($reply, 'Go for it') && ! str_contains($reply, 'Good luck'));
        foreach (["i'm at my desk", "i'm back on my laptop"] as $status) {
            $this->assertMatchesRegularExpression('/^(?:Noted|Okay)\./', $this->say($status)->assertJsonCount(0, 'data.items')->json('data.reply'));
        }

        $block = TimeBlock::query()->sole();
        $this->assertSame(['Got up at 6:45', '2026-12-27', 405, 15], [$block->task->title, $block->date->toDateString(), $block->start_minute, $block->minutes]);
        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_a_stated_time_goes_on_the_planner_unless_the_slot_is_taken(): void
    {
        $taken = new TimeBlock(['title' => 'Standup', 'date' => '2026-12-27', 'start_minute' => 600, 'minutes' => 60]);
        $taken->user()->associate($this->user)->save();

        $item = $this->say('designed the Atlas poster from 2pm to 3:30pm')->json('data.items.0');
        $block = TimeBlock::query()->whereNotNull('task_id')->sole();
        $this->assertSame(['Designed the Atlas poster', 840, 90], [$block->task->title, $block->start_minute, $block->minutes]);

        $this->say('met the client at 10:30')->assertJsonPath('data.items.0.state', 'saved');
        $this->assertSame(2, Task::query()->count());
        $this->assertSame(2, TimeBlock::query()->count());

        $this->undo($item['id'])->assertOk();
        $this->assertSame(['Standup'], TimeBlock::query()->pluck('title')->all());
    }

    public function test_a_moment_is_kept_only_the_way_you_choose(): void
    {
        $item = $this->say('the neighbours are noisy')->json('data.items.0.id');
        $this->postJson("/api/v1/chat/items/{$item}/keep", ['as' => 'money'])->assertUnprocessable();
        $this->postJson("/api/v1/chat/items/{$item}/keep", ['as' => 'journal'])->assertOk()->assertJsonPath('data.kind', 'journal')->assertJsonPath('data.state', 'saved');
        $this->postJson("/api/v1/chat/items/{$item}/keep", ['as' => 'task'])->assertConflict();
        $this->assertSame('The neighbours are noisy.', JournalEntry::query()->sole()->body);

        $this->say('my friend came to visit');
        $this->say('no')->assertJsonPath('data.changed.0.state', 'undone');
        $this->assertSame('The neighbours are noisy.', JournalEntry::query()->sole()->body);
    }

    public function test_it_follows_up_on_what_was_just_said(): void
    {
        $this->assertStringContainsString('How long', $this->say('fixed the sink')->json('data.reply'));
        $this->say('it took 1h 30m')->assertJsonPath('data.changed.0.minutes', 90);
        $this->assertSame(90, TaskNote::query()->sole()->minutes);

        $this->say("that's not a task")->assertJsonPath('data.changed.0.state', 'undone');
        $this->assertSame(0, Task::query()->count() + TaskNote::query()->count());
        $this->say('put it in my journal')->assertJsonPath('data.changed.0.kind', 'journal');
        $this->assertSame('Fixed the sink.', JournalEntry::query()->sole()->body);

        $this->say('spent 200 on lunch');
        $this->assertStringContainsString('never record money', $this->say('yes')->json('data.reply'));
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_it_forgets_after_a_while_and_never_follows_up_on_someone_elses_items(): void
    {
        $this->say('fixed the sink');
        $this->actingAs(User::factory()->create());
        $this->say('undo')->assertJsonPath('data.changed', []);
        $this->assertSame(1, Task::query()->count());

        $this->actingAs($this->user);
        $this->travel(7)->hours();
        $this->say('undo')->assertJsonPath('data.changed', []);
        $this->assertSame(1, Task::query()->count());
    }

    public function test_it_brings_yesterdays_open_tasks_to_today_and_back(): void
    {
        $open = Task::factory()->for($this->user)->dueOn('2026-12-26')->create(['title' => 'Send the invoice']);
        $older = Task::factory()->for($this->user)->dueOn('2026-12-20')->create(['title' => 'Older']);
        $habit = Task::factory()->for($this->user)->dueOn('2026-12-26')->create(['title' => 'Exercise', 'habit' => 'Exercise']);
        $theirs = Task::factory()->dueOn('2026-12-26')->create();

        $this->assertStringContainsString('Send the invoice', $this->say("yesterday's tasks")->json('data.reply'));
        $this->say('move them to today')->assertJsonPath('data.items.0.kind', 'moved');
        $days = fn () => array_map(fn (Task $task) => $task->fresh()->due_date->toDateString(), [$open, $older, $habit, $theirs]);
        $this->assertSame(['2026-12-27', '2026-12-20', '2026-12-26', '2026-12-26'], $days());

        $this->say('undo');
        $this->assertSame(['2026-12-26', '2026-12-20', '2026-12-26', '2026-12-26'], $days());
    }

    public function test_it_reports_on_a_period_with_the_users_own_figures(): void
    {
        $this->say('Yesterday I painted the fence for 2 hours');
        $this->say('Repaired the Atlas gate for 45 minutes');
        Task::factory()->create(['title' => 'Secret', 'status' => 'completed', 'completed_at' => now()]);

        $week = $this->say('how was my week?')->assertJsonCount(0, 'data.items')->json('data.reply');
        $this->assertStringContainsString('This week you finished 2 things', $week);
        $this->assertStringContainsString('2h 45m', $week);
        $this->assertStringContainsString('1 thing', $this->say('what did I do yesterday?')->json('data.reply'));
        $this->assertStringContainsString('45m on atlas', $this->say('how long did I spend on Atlas this week?')->json('data.reply'));
        $this->assertStringContainsString('saved in Reports', $this->say('make my report for yesterday')->json('data.reply'));
        $this->assertDatabaseHas('daily_reports', ['user_id' => $this->user->id]);
        $this->assertStringNotContainsString('Secret', $week);
    }

    public function test_it_learns_from_your_work_and_your_corrections(): void
    {
        foreach (['Atlas: fix the menu', 'Atlas: header redesign', 'Atlas: ship the forms', 'Atlas quotation page'] as $title) {
            Task::factory()->for($this->user)->create(['title' => $title, 'status' => 'completed', 'completed_at' => now()]);
        }

        $this->say('atlas forms redesign')->assertJsonPath('data.items.0.likely_work', true)->assertJsonPath('data.items.0.state', 'draft');
        $this->say('put it in my journal');
        $this->say('atlas forms redesign')->assertJsonPath('data.items.0.likely_work', false);
        $this->say('the neighbours are noisy')->assertJsonPath('data.items.0.likely_work', false);
    }

    public function test_undo_keeps_a_task_you_edited_since(): void
    {
        $item = $this->say('cleaned the house')->json('data.items.0.id');
        $this->travel(1)->minutes();
        Task::query()->sole()->update(['title' => 'Cleaned the whole house']);

        $this->undo($item)->assertConflict();
        $this->assertSame(1, Task::query()->count());
    }

    public function test_a_message_sent_twice_is_saved_once_on_the_day_it_was_said(): void
    {
        $extra = ['client_key' => 'offline-message-1', 'said_on' => '2026-12-25'];

        $first = $this->say('ironed clothes', $extra)->json('data.id');
        $this->say('ironed clothes', $extra)->assertCreated()->assertJsonPath('data.id', $first);

        $this->assertSame(1, ChatMessage::query()->count());
        $this->assertSame('2026-12-25', Task::query()->sole()->completed_at->toDateString());
        $this->say('ironed clothes', ['said_on' => '2026-12-28'])->assertUnprocessable();
    }

    public function test_it_suggests_a_task_type_learned_from_your_own_tasks(): void
    {
        $chores = TaskType::factory()->for($this->user)->create(['name' => 'Chores']);
        $work = TaskType::factory()->for($this->user)->create(['name' => 'Work']);
        foreach (['Wash clothes', 'Wash dishes', 'Clean kitchen', 'Clean the house'] as $title) {
            Task::factory()->for($this->user)->completed()->create(['title' => $title, 'task_type_id' => $chores->id]);
        }
        foreach (['Orbit website', 'Orbit poster', 'Atlas report'] as $title) {
            Task::factory()->for($this->user)->completed()->create(['title' => $title, 'task_type_id' => $work->id]);
        }

        $item = $this->say('washed the car')->assertJsonPath('data.items.0.suggested_type.name', 'Chores')->json('data.items.0.id');
        $task = Task::query()->where('title', 'Washed the car')->sole();
        $this->assertNull($task->task_type_id);

        $this->travel(1)->minutes();
        $this->postJson("/api/v1/chat/items/{$item}/type")->assertOk()->assertJsonPath('data.suggested_type', null);
        $this->assertSame($chores->id, $task->refresh()->task_type_id);
        $this->postJson("/api/v1/chat/items/{$item}/type")->assertConflict();
        $this->undo($item)->assertOk();
        $this->assertModelMissing($task);

        $this->say('met a friend')->assertJsonPath('data.items.0.suggested_type', null);
    }

    public function test_a_task_type_is_suggested_from_the_goal_it_belongs_to(): void
    {
        $work = TaskType::factory()->for($this->user)->create(['name' => 'Work']);
        $this->goalWith(['Kickoff call', 'Pricing sheet', 'Contract draft', 'Sitemap', 'Wireframes'], [$work, $work, $work, $work, $work]);

        $this->say('built the nimbus gallery')->assertJsonPath('data.items.0.suggested_type.name', 'Work');
    }

    public function test_a_goal_with_mixed_types_suggests_nothing(): void
    {
        $work = TaskType::factory()->for($this->user)->create(['name' => 'Work']);
        $dev = TaskType::factory()->for($this->user)->create(['name' => 'Dev']);
        $this->goalWith(['Kickoff call', 'Pricing sheet', 'Contract draft', 'Sitemap', 'Wireframes'], [$work, $work, $work, $dev, $dev]);

        $this->say('built the nimbus gallery')->assertJsonPath('data.items.0.suggested_type', null);
    }

    private function goalWith(array $typed, array $types): void
    {
        $goal = Goal::factory()->for($this->user)->create(['title' => 'Nimbus client']);
        foreach ($typed as $index => $title) {
            Task::factory()->for($this->user)->for($goal)->completed()->create(['title' => $title, 'task_type_id' => $types[$index]->id]);
        }
        foreach (['Nimbus homepage', 'Nimbus footer', 'Nimbus menu'] as $title) {
            Task::factory()->for($this->user)->for($goal)->completed()->create(['title' => $title, 'task_type_id' => null]);
        }
    }

    public function test_tasks_without_a_type_do_not_silence_the_suggestion(): void
    {
        $work = TaskType::factory()->for($this->user)->create(['name' => 'Work']);
        $chores = TaskType::factory()->for($this->user)->create(['name' => 'Chores']);
        Task::factory()->for($this->user)->completed()->create(['title' => 'Orbit website', 'task_type_id' => $work->id]);
        Task::factory()->for($this->user)->completed()->create(['title' => 'Orbit app', 'task_type_id' => $work->id]);
        Task::factory()->for($this->user)->completed()->create(['title' => 'Clean kitchen', 'task_type_id' => $chores->id]);
        foreach (['Orbit poster', 'Orbit banner', 'Orbit logo', 'Orbit flyer'] as $title) {
            Task::factory()->for($this->user)->completed()->create(['title' => $title, 'task_type_id' => null]);
        }

        $this->say('designed the orbit brochure')->assertJsonPath('data.items.0.suggested_type.name', 'Work');
    }

    public function test_it_offers_tracked_time_for_the_project_the_trained_model_recognises(): void
    {
        $model = tempnam(sys_get_temp_dir(), 'model');
        file_put_contents($model, json_encode(['temperature' => 1, 'word_counts' => [
            'acme-web' => ['acme' => 30, 'web' => 5], 'PosterMaker' => ['poster' => 20, 'maps' => 10],
        ]]));
        config(['chat.project_model' => $model]);
        $tracked = new TrackedTime(['date' => '2026-12-27', 'kind' => 'project', 'name' => 'acme-web', 'seconds' => 5700]);
        $tracked->user()->associate($this->user)->save();

        $this->say('built the Acme payments for 20 minutes')->assertJsonPath('data.items.0.suggested_time', null);
        $this->say('made a poster')->assertJsonPath('data.items.0.suggested_time', null);
        $this->assertSame('PosterMaker', app(ProjectModel::class)->project('worked on postermaker', 0.99));
        $this->assertSame('PosterMaker', app(ProjectModel::class)->project('worked on Poster maker', 0.99));
        $this->say('built the Acme login yesterday')->assertJsonPath('data.items.0.suggested_time', null);
        $first = $this->say('built the Acme dashboard')
            ->assertJsonPath('data.items.0.suggested_time', ['project' => 'acme-web', 'minutes' => 95])->json('data.items.0.id');
        $this->set(['tracked_time' => false]);
        $this->say('tested the Acme footer')->assertJsonPath('data.items.0.suggested_time', null);
        $this->set(['tracked_time' => true]);
        $second = $this->say('fixed the Acme header')->json('data.items.0.id');
        $this->assertSame(1, TaskNote::query()->count());

        $this->postJson("/api/v1/chat/items/{$first}/time")->assertOk()->assertJsonPath('data.minutes', 95);
        $this->assertSame(95, TaskNote::query()->latest('id')->first()->minutes);
        $this->postJson("/api/v1/chat/items/{$first}/time")->assertConflict();
        $this->postJson("/api/v1/chat/items/{$second}/time")->assertConflict();

        $this->undo($first)->assertOk();
        $this->assertSame(1, TaskNote::query()->count());
        $this->postJson("/api/v1/chat/items/{$second}/time")->assertOk();
        unlink($model);
    }

    public function test_messages_and_items_belong_to_their_owner(): void
    {
        $item = $this->say('cooked supper')->json('data.items.0.id');

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/chat/messages')->assertOk()->assertJsonCount(0, 'data');
        $this->undo($item)->assertNotFound();
        $this->postJson("/api/v1/chat/items/{$item}/confirm")->assertNotFound();
        $this->assertSame(1, Task::query()->count());
    }

    public function test_signing_in_is_required(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/chat/messages')->assertUnauthorized();
    }
}
