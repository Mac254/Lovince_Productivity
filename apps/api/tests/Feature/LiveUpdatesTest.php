<?php

namespace Tests\Feature;

use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use App\Shared\Events\RecordsChanged;
use App\Shared\Support\CircuitBreaker;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class LiveUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_change_signals_only_the_owner_and_the_area(): void
    {
        config(['broadcasting.default' => 'log']);
        Event::fake([RecordsChanged::class]);
        $user = User::factory()->create();

        Task::factory()->for($user)->create();

        Event::assertDispatched(RecordsChanged::class, fn (RecordsChanged $event) => $event->userId === $user->id
            && $event->areas === ['tasks']
            && $event->broadcastOn()->name === "private-users.{$user->id}"
            && array_keys($event->broadcastWith()) === ['areas']);
    }

    public function test_nothing_is_signalled_when_broadcasting_is_off(): void
    {
        config(['broadcasting.default' => null]);
        Event::fake([RecordsChanged::class]);

        Task::factory()->for(User::factory())->create();

        Event::assertNotDispatched(RecordsChanged::class);
    }

    public function test_a_down_socket_server_never_breaks_a_save_and_trips_the_breaker(): void
    {
        config(['broadcasting.default' => 'log']);
        $this->mock(BroadcastManager::class)->shouldReceive('queue')->andThrow(new RuntimeException('refused'));
        $user = User::factory()->create();

        Task::factory()->for($user)->count(3)->create();

        $this->assertSame(3, $user->tasks()->count());
        $this->assertTrue(app(CircuitBreaker::class)->open('broadcast'));
    }

    public function test_a_user_may_listen_only_on_their_own_channel(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        app(BroadcastManager::class)->purge();
        require base_path('routes/channels.php');
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-users.{$user->id}"])->assertOk();
        $this->actingAs($user)->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-users.{$other->id}"])->assertForbidden();
    }

    public function test_guests_cannot_authorise_a_channel(): void
    {
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-users.1'])->assertUnauthorized();
    }

    public function test_live_config_is_off_without_reverb_and_gives_only_the_users_channel_with_it(): void
    {
        $user = User::factory()->create();
        config(['broadcasting.default' => null]);
        $this->actingAs($user)->getJson('/api/v2/live')->assertExactJson(['data' => ['enabled' => false]]);

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'public-key',
            'broadcasting.connections.reverb.secret' => 'never-shared',
        ]);
        $response = $this->actingAs($user)->getJson('/api/v2/live')->assertOk();

        $response->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.key', 'public-key')
            ->assertJsonPath('data.channel', "users.{$user->id}");
        $this->assertStringNotContainsString('never-shared', $response->getContent());

        $breaker = app(CircuitBreaker::class);
        foreach (range(1, 3) as $attempt) {
            $breaker->failure('broadcast');
        }
        $this->actingAs($user)->getJson('/api/v2/live')->assertJsonPath('data.enabled', false);
    }

    public function test_guests_cannot_read_the_live_config(): void
    {
        $this->getJson('/api/v2/live')->assertUnauthorized();
    }

    public function test_the_production_csp_allows_only_the_configured_socket(): void
    {
        $this->app['env'] = 'production';
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 8766, 'scheme' => 'http']]);
        $csp = $this->getJson('/api/v1/auth/registration')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'self' ws://127.0.0.1:8766;", $csp);

        config(['broadcasting.default' => null]);
        $csp = $this->getJson('/api/v1/auth/registration')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'self';", $csp);
    }
}
