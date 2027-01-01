<?php

namespace App\Modules\Access\Tests\Feature;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Support\Blocks;
use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrossSiteTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-horse-9';

    private const PAYLOAD = '<script>alert("x")</script> & \'quoted\'';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Referer', config('app.url'));
    }

    public function test_state_changing_requests_need_the_csrf_token(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $login = ['email' => $user->email, 'password' => self::PASSWORD];
        $this->app['env'] = 'local';

        $cookie = $this->getJson('/sanctum/csrf-cookie')->assertSuccessful();
        $session = $cookie->getCookie(config('session.cookie'))->getValue();
        $token = $cookie->getCookie('XSRF-TOKEN')->getValue();

        $this->withCookie(config('session.cookie'), $session)->postJson('/api/v1/auth/login', $login)->assertStatus(419);
        $this->withCookie(config('session.cookie'), $session)
            ->withHeader('X-XSRF-TOKEN', 'forged-token')
            ->postJson('/api/v1/auth/login', $login)
            ->assertStatus(419);
        $this->assertGuest('web');

        $this->withCookie(config('session.cookie'), $session)
            ->withHeader('X-CSRF-TOKEN', $token)
            ->postJson('/api/v1/auth/login', $login)
            ->assertOk();
    }

    public function test_writes_from_another_site_are_refused(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $login = ['email' => $user->email, 'password' => self::PASSWORD];

        $this->withHeaders(['Origin' => 'https://evil.example'])->postJson('/api/v1/auth/login', $login)->assertForbidden();
        $this->withHeaders(['Origin' => config('app.url'), 'Sec-Fetch-Site' => 'cross-site'])->postJson('/api/v1/auth/login', $login)->assertForbidden();
        $this->assertGuest('web');
        $this->assertSame(1, AccessEvent::query()->where('action', Blocks::CROSS_SITE)->count());

        $this->actingAs($user)
            ->withHeaders(['Origin' => 'https://evil.example', 'Sec-Fetch-Site' => 'same-origin'])
            ->postJson('/api/v1/task-types', ['name' => 'Planted', 'tone' => 'violet'])
            ->assertForbidden();
        $this->assertDatabaseMissing('task_types', ['name' => 'Planted']);
    }

    public function test_the_apps_own_pages_may_write(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->withHeaders(['Origin' => 'http://localhost:8765', 'Referer' => 'http://localhost:8765/login', 'Sec-Fetch-Site' => 'same-origin'])
            ->postJson('http://localhost:8765/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();

        $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/v1/auth/registration')->assertOk();
    }

    public function test_markup_is_stored_as_text_and_sent_html_safe(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->postJson('/api/v1/tasks', ['title' => self::PAYLOAD])->assertCreated();

        $this->assertSame(self::PAYLOAD, $response->json('data.title'));
        $this->assertSame(self::PAYLOAD, DB::table('tasks')->value('title'));
        $this->assertStringStartsWith('application/json', $response->headers->get('Content-Type'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        foreach (['<', '>', '&', "'", '\\"'] as $raw) {
            $this->assertStringNotContainsString($raw, (string) $response->getContent());
        }
    }

    public function test_links_must_be_web_addresses(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)'] as $link) {
            $this->postJson('/api/v1/books', ['title' => 'Book', 'link' => $link])->assertJsonValidationErrors('link');
        }
        $this->postJson('/api/v1/books', ['title' => 'Book', 'link' => 'https://example.com/book'])->assertCreated();
    }

    public function test_production_pages_forbid_inline_and_foreign_scripts(): void
    {
        $this->app['env'] = 'production';

        $policy = (string) $this->getJson('/api/v1/auth/registration')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-(inline|eval)'/", $policy);
    }
}
