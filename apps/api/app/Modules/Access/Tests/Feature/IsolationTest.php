<?php

namespace App\Modules\Access\Tests\Feature;

use App\Modules\Access\Models\Role;
use App\Modules\Tracker\Models\TrackedTime;
use App\Modules\Users\Models\User;
use App\Providers\PermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class IsolationTest extends TestCase
{
    use RefreshDatabase;

    private const MARK = 'zqPrivateMark';

    private const CHILDREN = [
        'accounting_goal_contributions' => ['goal_id', 'accounting_goals'],
        'accounting_journal_lines' => ['journal_entry_id', 'accounting_journal_entries'],
        'schedule_items' => ['schedule_id', 'schedules'],
    ];

    private User $owner;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->travelTo('2026-12-27 12:00:00');
        $this->owner = User::factory()->create(['name' => self::MARK, 'email' => 'owner@example.com']);
        $this->fillAccount();
    }

    public static function strangers(): array
    {
        return ['another member' => [Role::MEMBER], 'an administrator' => [Role::ADMINISTRATOR], 'the super admin' => [Role::SUPER_ADMIN]];
    }

    private function create(string $uri, array $input): int
    {
        return $this->postJson("/api/v1/{$uri}", $input, ['Idempotency-Key' => (string) Str::uuid()])->assertSuccessful()->json('data.id');
    }

    private function fillAccount(): void
    {
        $mark = self::MARK;
        $day = '2026-12-27';
        $this->actingAs($this->owner);

        $this->ids['goals/{goal}'] = $goal = $this->create('goals', ['title' => $mark, 'status' => 'active', 'timeframe' => 'weekly', 'start_date' => $day]);
        $this->ids['task-types/{task_type}'] = $type = $this->create('task-types', ['name' => $mark, 'tone' => 'violet']);
        $this->ids['tasks/{task}'] = $task = $this->create('tasks', ['title' => $mark, 'goal_id' => $goal, 'task_type_id' => $type, 'due_date' => $day]);
        $this->ids['task-notes/{note}'] = $this->create("tasks/{$task}/notes", ['body' => $mark, 'minutes' => 30]);
        $this->ids['checklist-items/{item}'] = $this->create("tasks/{$task}/checklist", ['title' => $mark]);
        $this->ids['blockers/{blocker}'] = $this->create('blockers', ['description' => $mark, 'task_id' => $task]);
        $this->ids['achievements/{achievement}'] = $this->create('achievements', ['title' => $mark, 'achieved_on' => $day]);
        $this->ids['books/{book}'] = $book = $this->create('books', ['title' => $mark]);
        $this->ids['book-readings/{reading}'] = $this->create("books/{$book}/readings", ['read_on' => $day, 'chapters' => 1, 'minutes' => 10]);
        $this->ids['roadmap-items/{item}'] = $this->create('roadmap-items', ['title' => $mark]);
        $this->ids['suggestions/{suggestion}'] = $this->create('suggestions', ['title' => $mark, 'category' => 'fun']);
        $this->ids['time-blocks/{block}'] = $this->create('time-blocks', ['task_id' => $task, 'date' => $day, 'start_minute' => 540, 'minutes' => 30]);
        $this->ids['schedules/{schedule}'] = $this->create('schedules', ['name' => $mark, 'items' => [['title' => $mark, 'start_minute' => 600, 'minutes' => 30]]]);
        $this->ids['focus-sessions/{session}'] = $this->create('focus-sessions', ['started_on' => $day, 'started_at' => '2026-12-27T09:00:00Z', 'ended_at' => '2026-12-27T09:25:00Z', 'planned_minutes' => 25, 'focused_seconds' => 1500, 'completed' => true, 'task_id' => $task]);
        $this->ids['wallpapers/{wallpaper}'] = $this->post('/api/v1/wallpapers', ['image' => UploadedFile::fake()->image('a.jpg', 800, 600)], ['Accept' => 'application/json'])->assertSuccessful()->json('data.id');
        $this->putJson("/api/v1/journal/{$day}", ['body' => $mark])->assertSuccessful();
        $this->putJson("/api/v1/reviews/week/{$day}", ['wins' => $mark])->assertOk();
        $this->postJson('/api/v1/reports')->assertSuccessful();
        $this->putJson('/api/v1/profile/notes', ['notes' => $mark])->assertOk();
        TrackedTime::query()->forceCreate(['user_id' => $this->owner->id, 'date' => $day, 'kind' => 'project', 'name' => $mark, 'seconds' => 600]);

        $this->ids['accounting/accounts/{account}'] = $account = $this->create('accounting/accounts', ['name' => $mark, 'type' => 'cash', 'currency' => 'KES', 'opening_balance' => '500']);
        $this->ids['accounting/categories/{category}'] = $category = $this->create('accounting/categories', ['kind' => 'expense', 'name' => $mark]);
        $entry = ['type' => 'expense', 'account_id' => $account, 'category_id' => $category, 'amount' => '77', 'description' => $mark];
        $this->ids['accounting/transactions/{transaction}'] = $this->create('accounting/transactions', $entry + ['date' => $day]);
        $this->ids['accounting/recurring/{recurring}'] = $this->create('accounting/recurring', $entry + ['frequency' => 'monthly', 'start_date' => '2027-01-01']);
        $this->ids['accounting/budgets/{budget}'] = $this->create('accounting/budgets', ['category_id' => $category, 'currency' => 'KES', 'amount' => '100']);
        $this->ids['accounting/rules/{rule}'] = $this->create('accounting/rules', ['title' => $mark]);
        $this->ids['accounting/goals/{goal}'] = $money = $this->create('accounting/goals', ['name' => $mark, 'kind' => 'savings', 'currency' => 'KES', 'target_amount' => '900']);
        $this->postJson("/api/v1/accounting/goals/{$money}/contributions", ['amount' => '10', 'date' => $day])->assertSuccessful();
        $this->ids['contributions/{contribution}'] = DB::table('accounting_goal_contributions')->value('id');
        $this->ids['chat/items/{item}'] = $this->postJson('/api/v1/chat/messages', ['body' => 'spent 40 on '.$mark, 'client_key' => (string) Str::uuid()])->json('data.items.0.id');
        $this->putJson('/api/v1/focus-timer', ['revision' => 0, 'state' => [
            'preset_id' => 'focus', 'kind' => 'focus', 'status' => 'paused', 'duration_ms' => 1_500_000, 'ends_at' => null,
            'paused_remaining_ms' => 600_000, 'task' => ['id' => $task, 'title' => $mark], 'started_at' => now()->getTimestampMs(),
        ]])->assertSuccessful();
        $this->putJson('/api/v2/dashboard/layout', ['widgets' => [['id' => 'quote', 'hidden' => true, 'size' => 'half']]])->assertSuccessful();
    }

    private function become(string $role): User
    {
        $user = User::factory()->create(['role_id' => Role::named($role)->id]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);

        return $user;
    }

    private function ownedTables(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $table) => Schema::hasColumn($table, 'user_id'))
            ->reject(fn (string $table) => in_array($table, ['sessions', 'access_events', 'access_usage'], true))->values()->all();
    }

    private function snapshot(): array
    {
        $rows = fn ($query) => $query->orderBy('id')->get()->toJson();
        $records = collect($this->ownedTables())->mapWithKeys(fn (string $table) => [$table => $rows(DB::table($table)->where('user_id', $this->owner->id))]);
        foreach (self::CHILDREN as $table => [$key, $parent]) {
            $records[$table] = $rows(DB::table($table)->whereIn($key, DB::table($parent)->where('user_id', $this->owner->id)->select('id')));
        }

        return [...$records->all(), 'users' => $rows(DB::table('users')->where('id', $this->owner->id)), 'files' => Storage::disk('local')->files('wallpapers')];
    }

    private function queryFor(string $uri): string
    {
        return match ($uri) {
            'api/v1/search' => '?q='.self::MARK,
            'api/v1/tracked-time' => '?from=2026-12-27&to=2026-12-27',
            default => '',
        };
    }

    private function body($response): string
    {
        $base = $response instanceof TestResponse ? $response->baseResponse : $response;
        if (! $base instanceof StreamedResponse) {
            return (string) $base->getContent();
        }
        ob_start();
        $base->sendContent();

        return (string) ob_get_clean();
    }

    private function api(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && ! str_starts_with($route->uri(), 'api/v1/admin') && ! str_starts_with($route->uri(), 'api/v1/auth'))
            ->flatMap(fn ($route) => array_map(fn (string $method) => [$method, $route->uri(), $route->parameterNames()], array_diff($route->methods(), ['HEAD'])))
            ->values()->all();
    }

    private function urlTo(string $uri, ?int $other = null): string
    {
        foreach ($this->ids as $pattern => $id) {
            $uri = str_replace($pattern, preg_replace('/\{\w+\}/', (string) ($other ?? $id), $pattern), $uri);
        }

        return '/'.preg_replace(['/\{date\}/', '/\{period\}/', '/\{widget\}/'], ['2026-12-27', 'week', 'summary'], $uri);
    }

    public function test_the_sweep_covers_every_table_that_belongs_to_a_user(): void
    {
        foreach ($this->ownedTables() as $table) {
            $this->assertTrue(DB::table($table)->where('user_id', $this->owner->id)->exists(), "{$table} has no record to protect.");
        }
        foreach ($this->api() as [, $uri]) {
            $this->assertStringNotContainsString('{', $this->urlTo($uri), $uri);
        }
    }

    public function test_the_owner_reads_their_own_records(): void
    {
        $seen = 0;
        foreach ($this->api() as [$method, $uri]) {
            if ($method === 'GET' && ! str_contains($uri, 'cover') && ! str_contains($uri, 'books/{book}/image') && ! str_contains($uri, 'avatar')) {
                $response = $this->json('GET', $this->urlTo($uri).$this->queryFor($uri));
                $this->assertSame(200, $response->getStatusCode(), $uri);
                $body = $this->body($response);
                $seen += (int) str_contains($body, self::MARK);
            }
        }
        $this->assertGreaterThan(30, $seen);
    }

    #[DataProvider('strangers')]
    public function test_nobody_else_reaches_a_record_by_its_id(string $role): void
    {
        $before = $this->snapshot();
        $this->become($role);
        $reached = [];

        foreach ($this->api() as [$method, $uri, $parameters]) {
            if (array_diff($parameters, ['date', 'period'])) {
                $response = $this->json($method, $this->urlTo($uri), []);
                $missing = $this->json($method, $this->urlTo($uri, 999_999), []);
                if ($response->getStatusCode() < 400 || $response->getContent() !== $missing->getContent()) {
                    $reached["{$method} {$uri}"] = [$response->getContent(), $missing->getContent()];
                }
                $this->assertStringNotContainsString(self::MARK, $this->body($response));
            }
        }
        $this->assertSame([], $reached);
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('strangers')]
    public function test_nothing_a_stranger_reads_mentions_the_owner(string $role): void
    {
        $this->become($role);

        foreach ($this->api() as [$method, $uri, $parameters]) {
            if ($method === 'GET' && ! array_diff($parameters, ['date', 'period'])) {
                $response = $this->json('GET', $this->urlTo($uri).$this->queryFor($uri));
                $this->assertContains($response->getStatusCode(), [200, 404], $uri);
                $body = $this->body($response);
                $this->assertStringNotContainsString(self::MARK, $body, $uri);
            }
        }
        foreach (['what do I owe?', 'how much do I have?', 'how much did I spend this month?', 'budgets', 'write my journal for today'] as $question) {
            $reply = $this->postJson('/api/v1/chat/messages', ['body' => $question, 'client_key' => (string) Str::uuid()])->assertSuccessful()->getContent();
            $this->assertStringNotContainsString(self::MARK, $reply);
        }
    }

    #[DataProvider('strangers')]
    public function test_a_stranger_cannot_attach_their_records_to_the_owners(string $role): void
    {
        $before = $this->snapshot();
        $me = $this->become($role);
        $mine = $this->create('accounting/accounts', ['name' => 'Mine', 'type' => 'cash', 'currency' => 'KES']);
        $id = fn (string $key) => $this->ids[$key];
        $day = '2026-12-27';
        $money = ['type' => 'expense', 'amount' => '5', 'date' => $day, 'description' => 'x'];

        foreach ([
            ['tasks', ['title' => 'x', 'goal_id' => $id('goals/{goal}')]],
            ['tasks', ['title' => 'x', 'task_type_id' => $id('task-types/{task_type}')]],
            ['blockers', ['description' => 'x', 'task_id' => $id('tasks/{task}')]],
            ['achievements', ['title' => 'x', 'achieved_on' => $day, 'task_id' => $id('tasks/{task}')]],
            ['achievements', ['title' => 'x', 'achieved_on' => $day, 'goal_id' => $id('goals/{goal}')]],
            ['books', ['title' => 'x', 'goal_id' => $id('goals/{goal}')]],
            ['roadmap-items', ['title' => 'x', 'goal_id' => $id('goals/{goal}')]],
            ['roadmap-items', ['title' => 'x', 'money_goal_id' => $id('accounting/goals/{goal}')]],
            ['time-blocks', ['task_id' => $id('tasks/{task}'), 'date' => $day, 'start_minute' => 60, 'minutes' => 30]],
            ['schedules', ['name' => 'x', 'items' => [['title' => 'x', 'start_minute' => 60, 'minutes' => 30, 'goal_id' => $id('goals/{goal}')]]]],
            ['schedules', ['name' => 'x', 'items' => [['title' => 'x', 'start_minute' => 60, 'minutes' => 30, 'task_type_id' => $id('task-types/{task_type}')]]]],
            ['accounting/transactions', $money + ['account_id' => $id('accounting/accounts/{account}')]],
            ['accounting/transactions', $money + ['account_id' => $mine, 'category_id' => $id('accounting/categories/{category}')]],
            ['accounting/transactions', ['type' => 'transfer', 'to_account_id' => $id('accounting/accounts/{account}'), 'account_id' => $mine] + $money],
            ['accounting/recurring', $money + ['account_id' => $id('accounting/accounts/{account}'), 'frequency' => 'monthly', 'start_date' => '2027-01-01']],
            ['accounting/budgets', ['category_id' => $id('accounting/categories/{category}'), 'currency' => 'KES', 'amount' => '5']],
            ['accounting/goals', ['name' => 'x', 'kind' => 'savings', 'currency' => 'KES', 'target_amount' => '5', 'account_id' => $id('accounting/accounts/{account}')]],
        ] as [$uri, $input]) {
            $response = $this->postJson("/api/v1/{$uri}", $input, ['Idempotency-Key' => (string) Str::uuid()]);
            $this->assertSame(422, $response->getStatusCode(), $uri.' '.json_encode($input));
        }

        $this->postJson('/api/v1/roadmap-items/reorder', ['stage' => 'next', 'ids' => [$id('roadmap-items/{item}')]]);
        $this->putJson('/api/v1/accounting/rules/order', ['ids' => [$id('accounting/rules/{rule}')]]);
        $this->postJson('/api/v1/focus-sessions', ['started_on' => $day, 'started_at' => '2026-12-27T07:00:00Z', 'ended_at' => '2026-12-27T07:25:00Z', 'planned_minutes' => 25, 'focused_seconds' => 1500, 'completed' => true, 'task_id' => $id('tasks/{task}')]);
        $this->assertDatabaseMissing('focus_sessions', ['user_id' => $me->id, 'task_id' => $id('tasks/{task}')]);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_every_route_is_blocked_without_each_permission_it_asks_for(): void
    {
        $role = Role::query()->create(['name' => 'Narrow', 'permissions' => []]);
        $this->owner->forceFill(['role_id' => $role->id])->save();
        $this->owner->unsetRelation('role');
        $all = app(PermissionRegistry::class)->all();
        $before = $this->snapshot();
        $checked = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $needed = $this->permissionsOf($route);
            if (! $needed) {
                continue;
            }
            $method = collect($route->methods())->reject('HEAD')->first();
            foreach ($needed as $permission) {
                $this->assertContains($permission, $all);
                $role->update(['permissions' => array_values(array_diff($all, [$permission]))]);
                $this->owner->setRelation('role', $role->refresh());
                $uri = str_replace(['{user}', '{role}', '{event}'], [(string) $this->owner->id, (string) $role->id, '1'], $this->urlTo($route->uri()));
                $this->assertSame(403, $this->json($method, $uri)->getStatusCode(), "{$method} {$uri} without {$permission}");
                $checked++;
            }
        }
        $this->assertGreaterThan(140, $checked);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_every_signed_in_route_asks_for_a_permission_or_is_listed_here(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/') && ! $this->permissionsOf($route))
            ->map(fn ($route) => collect($route->methods())->reject('HEAD')->first().' '.Str::after($route->uri(), 'api/v1/'))
            ->sort()->values()->all();

        $this->assertSame([
            'GET api/broadcasting/auth', 'GET api/v2/live', 'GET auth/me', 'GET auth/registration', 'GET profile/avatar', 'GET profile/notes',
            'POST auth/login', 'POST auth/logout', 'POST auth/register', 'PUT profile/notes', 'PUT profile/password',
        ], $open);
    }

    private function permissionsOf($route): array
    {
        $method = collect($route->methods())->reject('HEAD')->first();
        $verbs = ['GET' => 'view', 'POST' => 'create', 'PUT' => 'update', 'PATCH' => 'update', 'DELETE' => 'delete'];

        return collect($route->gatherMiddleware())->diff($route->excludedMiddleware())
            ->map(fn (string $name) => match (true) {
                str_starts_with($name, 'can:') => Str::after($name, 'can:'),
                str_starts_with($name, 'module:') => Str::after($name, 'module:').'.'.$verbs[$method],
                default => null,
            })->filter()->values()->all();
    }

    public function test_an_exported_backup_restored_by_someone_else_becomes_theirs_only(): void
    {
        $file = $this->body($this->get('/api/v1/backup'));
        $before = $this->snapshot();
        $this->become(Role::MEMBER);

        $this->postJson('/api/v1/backup', ['file' => UploadedFile::fake()->createWithContent('backup.json', $file)])->assertOk();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_the_admin_screens_show_accounts_but_never_their_data(): void
    {
        $this->become(Role::SUPER_ADMIN);
        $row = collect($this->getJson('/api/v1/admin/users')->assertOk()->json('data'))->firstWhere('email', 'owner@example.com');

        $this->assertSame(
            ['id', 'name', 'email', 'status', 'role', 'must_change_password', 'created_at', 'last_login_at', 'is_you', 'manageable'],
            array_keys($row),
        );
    }
}
