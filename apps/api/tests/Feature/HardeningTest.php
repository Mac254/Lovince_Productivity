<?php

namespace Tests\Feature;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_carry_the_hardening_headers_and_hide_the_php_version(): void
    {
        $response = $this->getJson('/api/v1/auth/registration');

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_cors_answers_only_the_apps_own_origin(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:8765']]);
        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/v1/auth/me', server: [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $this->assertNotSame('https://evil.example', $preflight('https://evil.example')->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $preflight('https://evil.example')->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame('http://localhost:8765', $preflight('http://localhost:8765')->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_the_socket_server_accepts_only_local_origins_by_default(): void
    {
        $this->assertSame(['localhost', '127.0.0.1'], config('reverb.apps.apps.0.allowed_origins'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Referer', config('app.url'));
    }

    public function test_an_account_locks_after_many_failures_from_different_addresses(): void
    {
        $user = User::factory()->create(['password' => 'Correct-horse-9']);

        foreach (range(1, 20) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$attempt}"])
                ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-guess'])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Correct-horse-9'])
            ->assertTooManyRequests();
        $this->assertGuest('web');
    }

    public function test_a_successful_sign_in_clears_the_account_count(): void
    {
        $user = User::factory()->create(['password' => 'Correct-horse-9']);

        foreach (range(1, 19) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$attempt}"])
                ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-guess']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.1'])
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Correct-horse-9'])
            ->assertOk();
        $this->postJson('/api/v1/auth/logout');

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.3.1'])
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-guess'])
            ->assertUnprocessable();
    }
}
