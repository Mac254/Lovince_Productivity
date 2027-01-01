<?php

namespace App\Modules\Access\Tests\Feature;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Support\Blocks;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use App\Shared\Database\OwnerScope;
use App\Shared\Support\Like;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

class ProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-horse-9';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Referer', config('app.url'));
    }

    private function fromAddress(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function signIn(User $user, string $ip): string
    {
        $response = $this->fromAddress($ip)
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();

        return $response->getCookie(config('session.cookie'))->getValue();
    }

    private function withSignIn(string $session): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withCookie(config('session.cookie'), $session);
    }

    private function events(string $action): int
    {
        return AccessEvent::query()->where('action', $action)->count();
    }

    public function test_one_address_trying_many_accounts_is_throttled(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        foreach (range(1, 20) as $attempt) {
            $this->travel(7)->seconds();
            $this->fromAddress('10.1.0.1')
                ->postJson('/api/v1/auth/login', ['email' => "guess{$attempt}@example.com", 'password' => 'wrong-guess'])
                ->assertUnprocessable();
        }

        $this->fromAddress('10.1.0.1')
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonValidationErrors('email');
        $this->assertGuest('web');
        $this->assertSame(1, $this->events('auth.locked_out'));

        $this->fromAddress('10.1.0.2')
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();
    }

    public function test_scripted_and_blank_clients_are_refused_on_sign_in_routes(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $login = ['email' => $user->email, 'password' => self::PASSWORD];

        $this->fromAddress('10.5.0.1')->withHeader('User-Agent', 'curl/8.5.0')->postJson('/api/v1/auth/login', $login)->assertForbidden();
        $this->fromAddress('10.5.0.1')->postJson('/api/v1/auth/login', $login)->assertForbidden();
        $this->fromAddress('10.5.0.2')->withHeader('User-Agent', 'python-requests/2.32')->postJson('/api/v1/auth/register', [])->assertForbidden();
        $this->fromAddress('10.5.0.3')->withServerVariables(['REMOTE_ADDR' => '10.5.0.3', 'HTTP_USER_AGENT' => ''])->withHeader('User-Agent', '')->getJson('/api/v1/auth/registration')->assertForbidden();
        $this->assertGuest('web');
        $this->assertSame(3, $this->events(Blocks::SCRIPTED_CLIENT));

        $this->fromAddress('10.5.0.4')
            ->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36')
            ->postJson('/api/v1/auth/login', $login)
            ->assertOk();
    }

    public function test_scripted_clients_pass_when_the_filter_is_off(): void
    {
        config(['protection.block_scripted_clients' => false]);
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->withHeader('User-Agent', 'curl/8.5.0')
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();
    }

    public function test_a_session_used_from_another_address_is_signed_out(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $session = $this->signIn($user, '10.2.0.1');

        $this->withSignIn($session)->fromAddress('10.2.0.1')->getJson('/api/v1/auth/me')->assertOk();

        $this->withSignIn($session)->fromAddress('203.0.113.9')->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertSame(1, $this->events(Blocks::IP_CHANGED));
        $event = AccessEvent::query()->where('action', Blocks::IP_CHANGED)->sole();
        $this->assertSame($user->id, $event->user_id);
        $this->assertSame(['from' => '10.2.0.1', 'to' => '203.0.113.9'], collect($event->details)->only(['from', 'to'])->all());

        $this->withSignIn($session)->fromAddress('10.2.0.1')->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_loopback_addresses_count_as_one(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $session = $this->signIn($user, '127.0.0.1');

        $this->withSignIn($session)->fromAddress('::1')->getJson('/api/v1/auth/me')->assertOk();
        $this->withSignIn($session)->fromAddress('127.0.0.1')->getJson('/api/v1/auth/me')->assertOk();
        $this->assertSame(0, $this->events(Blocks::IP_CHANGED));
    }

    public function test_binding_sessions_to_an_address_can_be_switched_off(): void
    {
        config(['protection.bind_session_to_ip' => false]);
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $session = $this->signIn($user, '10.3.0.1');

        $this->withSignIn($session)->fromAddress('10.3.0.2')->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_each_address_has_a_cap_across_the_whole_api(): void
    {
        config(['protection.limits.per_ip_per_minute' => 3]);

        foreach (range(1, 3) as $request) {
            $this->fromAddress('10.4.0.1')->getJson('/api/v1/auth/registration')->assertOk();
        }

        $this->fromAddress('10.4.0.1')->getJson('/api/v1/auth/registration')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Too many requests. Try again shortly.');
        $this->fromAddress('10.4.0.1')->getJson('/api/v1/auth/registration')->assertTooManyRequests();
        $this->assertSame(1, $this->events(Blocks::RATE_LIMITED));

        $this->fromAddress('10.4.0.2')->getJson('/api/v1/auth/registration')->assertOk();
    }

    public function test_writes_have_a_stricter_limit_than_reads(): void
    {
        config(['protection.limits.writes_per_minute' => 2]);
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/v1/task-types', ['name' => 'One', 'tone' => 'violet'])->assertCreated();
        $this->postJson('/api/v1/task-types', ['name' => 'Two', 'tone' => 'violet'])->assertCreated();
        $this->postJson('/api/v1/task-types', ['name' => 'Three', 'tone' => 'violet'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        $this->getJson('/api/v1/task-types')->assertOk();
        $this->assertSame($user->id, AccessEvent::query()->where('action', Blocks::RATE_LIMITED)->sole()->user_id);
    }

    public function test_normal_use_is_not_affected(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $session = $this->signIn($user, '127.0.0.1');

        foreach (range(1, 15) as $round) {
            $this->withSignIn($session)->getJson('/api/v1/auth/me')->assertOk();
            $this->withSignIn($session)->getJson('/api/v1/tasks')->assertOk();
        }
        foreach (range(1, 10) as $round) {
            $this->withSignIn($session)->postJson('/api/v1/tasks', ['title' => "Task {$round}"])->assertCreated();
        }

        $this->assertSame(0, AccessEvent::query()->whereIn('action', [Blocks::RATE_LIMITED, Blocks::IP_CHANGED, Blocks::SCRIPTED_CLIENT])->count());
    }

    public function test_injected_sql_in_search_and_sort_stays_plain_data(): void
    {
        $user = User::factory()->create();
        Task::factory()->for($user)->create(['title' => 'Mine']);
        Task::factory()->create(['title' => 'Someone else']);
        $this->actingAs($user);

        $this->getJson('/api/v1/tasks?search='.urlencode("' OR 1=1 --"))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/tasks?search='.urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/tasks?sort='.urlencode('title; DROP TABLE tasks'))->assertUnprocessable();
        $this->getJson('/api/v1/tasks?direction='.urlencode('asc, (select 1)'))->assertUnprocessable();
        $this->assertSame(2, DB::table('tasks')->count());

        $this->expectException(InvalidArgumentException::class);
        Like::any(DB::table('tasks'), ['title) or (1=1'], Like::pattern('x'));
    }

    public function test_rows_are_limited_to_the_signed_in_person_during_a_request(): void
    {
        $user = User::factory()->create();
        Task::factory()->for($user)->count(2)->create();
        $foreign = Task::factory()->create();
        Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/probe/tasks', fn () => ['count' => Task::query()->count()]);

        $this->actingAs($user)->getJson('/api/v1/probe/tasks')->assertOk()->assertJsonPath('count', 2);
        $this->actingAs($foreign->user)->getJson('/api/v1/probe/tasks')->assertOk()->assertJsonPath('count', 1);
        $this->assertSame(3, Task::query()->count());
    }

    public function test_a_request_cannot_write_rows_for_someone_else(): void
    {
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        $foreign = Task::factory()->for($stranger)->create();

        OwnerScope::actFor($user->id);
        try {
            $this->assertNull(Task::query()->find($foreign->id));
            $this->assertSame(0, Task::query()->whereKey($foreign->id)->update(['title' => 'Hijacked']));
            $this->assertSame(1, OwnerScope::bypass(fn () => Task::query()->whereKey($foreign->id)->count()));

            $this->expectException(AuthorizationException::class);
            Task::factory()->for($stranger)->create();
        } finally {
            OwnerScope::actFor(null);
        }
    }
}
