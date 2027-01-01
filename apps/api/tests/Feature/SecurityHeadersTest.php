<?php

namespace Tests\Feature;

use App\Modules\Users\Models\User;
use App\Shared\Support\SecurityHeaderPolicy;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'production';
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->withHeader('Referer', config('app.url'));
    }

    private function failures(TestResponse $response, bool $api): array
    {
        $headers = collect($response->headers->allPreserveCaseWithoutCookies())
            ->put('Set-Cookie', array_map(fn ($cookie) => (string) $cookie, $response->headers->getCookies()))
            ->all();

        return collect(SecurityHeaderPolicy::audit($headers, $api, false))->reject(fn (array $finding) => $finding['ok'])->values()->all();
    }

    public function test_every_kind_of_response_passes_the_audit(): void
    {
        $user = User::factory()->create(['password' => 'Correct-horse-9']);

        $responses = [
            'guest json' => [$this->getJson('/api/v1/auth/registration')->assertOk(), true],
            'unauthorised' => [$this->getJson('/api/v1/auth/me')->assertUnauthorized(), true],
            'not found' => [$this->getJson('/api/v1/nothing-here')->assertNotFound(), true],
            'validation error' => [$this->postJson('/api/v1/auth/login', [])->assertUnprocessable(), true],
            'signed in' => [$this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Correct-horse-9'])->assertOk(), true],
            'health check' => [$this->get('/up')->assertOk(), false],
        ];

        foreach ($responses as $name => [$response, $api]) {
            $this->assertSame([], $this->failures($response, $api), "The {$name} response fails the audit.");
        }
    }

    public function test_the_policy_keeps_needed_features_and_blocks_the_rest(): void
    {
        $policy = $this->getJson('/api/v1/auth/registration')->headers->get('Permissions-Policy');

        $this->assertStringContainsString('fullscreen=(self)', $policy);
        $this->assertStringContainsString('clipboard-write=(self)', $policy);
        foreach (['camera=()', 'microphone=()', 'geolocation=()', 'usb=()', 'payment=()', 'browsing-topics=()'] as $blocked) {
            $this->assertStringContainsString($blocked, $policy);
        }
    }

    public function test_api_responses_are_never_stored_by_the_browser(): void
    {
        $this->actingAs(User::factory()->create());

        $cache = (string) $this->getJson('/api/v1/tasks')->assertOk()->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringContainsString('private', $cache);
    }

    public function test_the_audit_flags_weak_headers(): void
    {
        $weak = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "default-src *; script-src 'self' 'unsafe-inline'",
            'X-Powered-By' => 'PHP/8.6.1',
            'Server' => 'nginx/1.27.0',
            'Cache-Control' => 'public, max-age=600',
            'Set-Cookie' => ['lovincetracker-session=abc; path=/'],
        ];

        $failed = collect(SecurityHeaderPolicy::audit($weak, true, true))->reject(fn (array $finding) => $finding['ok'])->pluck('header');

        foreach (['X-Frame-Options', 'X-Content-Type-Options', 'Permissions-Policy', 'CSP object-src', 'CSP script-src is strict', 'X-Powered-By', 'Server', 'Strict-Transport-Security', 'Cache-Control', 'Cookie lovincetracker-session SameSite', 'Cookie lovincetracker-session HttpOnly', 'Cookie lovincetracker-session Secure'] as $header) {
            $this->assertContains($header, $failed);
        }
    }

    public function test_the_command_audits_a_running_app(): void
    {
        $good = SecurityHeaderPolicy::fixed() + [
            'Content-Security-Policy' => SecurityHeaderPolicy::contentSecurityPolicy(),
            'Cache-Control' => 'no-store, private',
        ];
        Http::fake(['localhost:8765/*' => Http::response('{}', 200, $good)]);

        $this->artisan('focus:security-headers', ['url' => 'http://localhost:8765'])
            ->expectsOutputToContain('Every security header is in place.')
            ->assertSuccessful();
        Http::assertSent(fn (ClientRequest $request) => ! str_contains(strtolower($request->header('User-Agent')[0] ?? ''), 'guzzle'));

        Http::fake(['localhost:8766/*' => Http::response('{}', 200, ['X-Powered-By' => 'PHP/8.6.1'])]);
        $this->artisan('focus:security-headers', ['url' => 'http://localhost:8766'])
            ->expectsOutputToContain('header checks failed')
            ->assertFailed();
    }
}
