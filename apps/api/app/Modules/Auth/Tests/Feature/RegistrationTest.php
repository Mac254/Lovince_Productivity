<?php

namespace App\Modules\Auth\Tests\Feature;

use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\Registration;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Referer', config('app.url'));
    }

    private function input(array $changes = []): array
    {
        return ['name' => 'Ann', 'email' => 'Ann@Example.com', 'password' => 'Correct-Horse-9', 'password_confirmation' => 'Correct-Horse-9', ...$changes];
    }

    public function test_a_new_account_waits_for_approval_by_default(): void
    {
        $this->getJson('/api/v1/auth/registration')->assertOk()->assertJsonPath('data.mode', 'approval');
        $this->postJson('/api/v1/auth/register', $this->input())->assertAccepted()->assertJsonPath('data.status', 'pending');
        $this->assertGuest('web');

        $login = ['email' => 'ann@example.com', 'password' => 'Correct-Horse-9'];
        $this->postJson('/api/v1/auth/login', $login)->assertUnprocessable()->assertJsonPath('errors.email.0', 'Your account is waiting for an administrator to approve it.');
        $this->postJson('/api/v1/auth/login', ['password' => 'Wrong-Password-9'] + $login)->assertJsonPath('errors.email.0', __('auth.failed'));

        $ann = User::query()->sole();
        $admin = User::factory()->create(['role_id' => Role::named(Role::ADMINISTRATOR)->id]);
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$ann->id}/status", ['status' => 'active'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', $login)->assertOk()->assertJsonPath('meta.access.role.key', 'member');
        $this->assertNotNull($ann->fresh()->last_login_at);
    }

    public function test_open_sign_ups_start_signed_in_as_a_member(): void
    {
        app(Registration::class)->change(Registration::OPEN);

        $response = $this->postJson('/api/v1/auth/register', $this->input(['role_id' => 1, 'status' => 'active', 'must_change_password' => false, 'id' => 500]))
            ->assertCreated()->assertJsonPath('data.email', 'ann@example.com')->assertJsonPath('meta.access.role.key', 'member');
        $this->assertSame([], preg_grep('/^access\./', $response->json('meta.access.permissions')));
        $this->assertAuthenticated('web');
        $this->assertNotSame(500, User::query()->sole()->id);
    }

    public function test_closed_sign_ups_create_nothing(): void
    {
        app(Registration::class)->change(Registration::CLOSED);

        $this->postJson('/api/v1/auth/register', $this->input())->assertForbidden();
        $this->assertSame(0, User::query()->count());
    }

    public function test_bad_details_are_refused(): void
    {
        User::factory()->create(['email' => 'ann@example.com']);

        foreach ([
            ['email', []],
            ['email', ['email' => 'nope']],
            ['name', ['name' => '  ']],
            ['password', ['email' => 'b@example.com', 'password' => 'short', 'password_confirmation' => 'short']],
            ['password', ['email' => 'b@example.com', 'password_confirmation' => 'Different-Horse-9']],
            ['email', ['email' => ['a']]],
        ] as [$field, $changes]) {
            $this->app['cache']->flush();
            $this->postJson('/api/v1/auth/register', $this->input($changes))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertSame(1, User::query()->count());
    }

    public function test_sign_ups_are_rate_limited(): void
    {
        foreach (range(1, 5) as $n) {
            $this->postJson('/api/v1/auth/register', $this->input(['email' => "a{$n}@example.com"]))->assertAccepted();
        }
        $this->postJson('/api/v1/auth/register', $this->input(['email' => 'a6@example.com']))->assertTooManyRequests();
    }
}
