<?php

namespace App\Modules\Access\Tests\Feature;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\Role;
use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
use App\Providers\PermissionRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->super = $this->person(Role::SUPER_ADMIN);
        $this->actingAs($this->super);
    }

    private function person(string|Role $role, array $extra = []): User
    {
        return User::factory()->create(['role_id' => ($role instanceof Role ? $role : Role::named($role))->id, ...$extra]);
    }

    private function as(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user->fresh(), 'web');
    }

    public function test_the_list_can_be_searched_and_filtered(): void
    {
        $this->person(Role::MEMBER, ['name' => 'Ann Lee', 'email' => 'ann@example.com']);
        $this->person(Role::MEMBER, ['name' => 'Waiting', 'status' => 'pending']);

        $this->getJson('/api/v1/admin/users')->assertOk()
            ->assertJsonPath('meta.counts', ['active' => 2, 'pending' => 1, 'suspended' => 0])
            ->assertJsonPath('data.0.name', 'Waiting')->assertJsonMissingPath('data.0.password')->assertJsonMissingPath('data.0.settings');
        $this->getJson('/api/v1/admin/users?search=ANN%20LEE')->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'ann@example.com');
        $this->getJson('/api/v1/admin/users?search=%25')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/users?status=pending')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/users?status=nope')->assertUnprocessable();
        $this->getJson('/api/v1/admin/users?role='.$this->super->role_id)->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_you', true);
    }

    public function test_a_created_account_must_choose_its_own_password_first(): void
    {
        $response = $this->postJson('/api/v1/admin/users', ['name' => 'Ann', 'email' => ' Ann@Example.com '])
            ->assertCreated()->assertJsonPath('data.email', 'ann@example.com')->assertJsonPath('data.role.key', 'member');
        $password = $response->json('meta.temporary_password');
        $ann = User::query()->where('email', 'ann@example.com')->sole();
        $this->assertTrue(Hash::check($password, $ann->password));
        $this->assertStringNotContainsString($password, AccessEvent::query()->get()->toJson());

        $this->as($ann)->withHeader('Referer', config('app.url'));
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('meta.access.must_change_password', true);
        $this->getJson('/api/v1/tasks')->assertForbidden();
        $this->postJson('/api/v1/tasks', ['title' => 'x'])->assertForbidden();
        $this->putJson('/api/v1/profile/password', ['current_password' => $password, 'password' => 'My-Own-Pass-2026', 'password_confirmation' => 'My-Own-Pass-2026'])->assertNoContent();
        $this->as($ann)->getJson('/api/v1/tasks')->assertOk();

        $this->as($this->super)->postJson('/api/v1/admin/users', ['name' => 'Again', 'email' => 'ANN@example.com'])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_suspending_ends_access_and_restoring_returns_it(): void
    {
        config(['session.driver' => 'database']);
        $ann = $this->person(Role::MEMBER);
        $token = $ann->remember_token;
        foreach ([$ann->id, $this->super->id] as $id) {
            DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $id, 'payload' => '', 'last_activity' => time()]);
        }

        $this->putJson("/api/v1/admin/users/{$ann->id}/status", ['status' => 'suspended'])->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame([$this->super->id], DB::table('sessions')->pluck('user_id')->map(intval(...))->all());
        $this->assertNotSame($token, $ann->fresh()->remember_token);

        config(['session.driver' => 'array']);
        $this->as($ann)->getJson('/api/v1/tasks')->assertUnauthorized();
        $this->as($this->super)->putJson("/api/v1/admin/users/{$ann->id}/status", ['status' => 'active'])->assertOk();
        $this->as($ann)->getJson('/api/v1/tasks')->assertOk();
        $this->assertSame(['user.suspended', 'user.restored'], AccessEvent::query()->whereLike('action', 'user.%')->pluck('action')->all());
    }

    public function test_nobody_can_change_or_delete_the_super_admin(): void
    {
        $everything = Role::query()->create(['name' => 'Everything', 'permissions' => app(PermissionRegistry::class)->all()]);
        $before = $this->super->fresh()->getAttributes();
        $url = "/api/v1/admin/users/{$this->super->id}";

        foreach ([$this->super, $this->person($everything)] as $actor) {
            $this->as($actor);
            $this->patchJson($url, ['email' => 'mine@example.com'])->assertForbidden();
            $this->patchJson($url, ['role_id' => Role::named(Role::MEMBER)->id])->assertForbidden();
            $this->putJson("{$url}/status", ['status' => 'suspended'])->assertForbidden();
            $this->postJson("{$url}/password")->assertForbidden();
            $this->postJson("{$url}/sign-out")->assertForbidden();
            $this->deleteJson($url, ['email' => $this->super->email])->assertForbidden();
        }
        $this->assertSame($before, $this->super->fresh()->getAttributes());
    }

    public function test_the_super_admin_role_cannot_be_given_to_anyone(): void
    {
        $ann = $this->person(Role::MEMBER);
        $role = $this->super->role_id;

        $this->patchJson("/api/v1/admin/users/{$ann->id}", ['role_id' => $role])->assertForbidden();
        $this->postJson('/api/v1/admin/users', ['name' => 'x', 'email' => 'x@example.com', 'role_id' => $role])->assertForbidden();
        $this->artisan('focus:super-admin', ['email' => $ann->email])->assertFailed();
        $offered = collect($this->getJson('/api/v1/admin/roles')->json('data'))->where('grantable', true)->pluck('key');

        $this->assertNotContains(Role::SUPER_ADMIN, $offered);
        $this->assertSame([$this->super->id], User::query()->where('role_id', $role)->pluck('id')->all());
    }

    public function test_the_database_itself_protects_the_super_admin(): void
    {
        $ann = $this->person(Role::MEMBER);
        $users = fn (int $id) => DB::table('users')->where('id', $id);
        $member = $ann->role_id;
        $super = $this->super->role_id;

        foreach ([
            fn () => $users($this->super->id)->delete(),
            fn () => $users($this->super->id)->update(['role_id' => $member]),
            fn () => $users($this->super->id)->update(['role_id' => null]),
            fn () => $users($this->super->id)->update(['status' => 'suspended']),
            fn () => $users($ann->id)->update(['role_id' => $super]),
            fn () => $this->person(Role::SUPER_ADMIN),
        ] as $i => $attempt) {
            $refused = false;
            try {
                $attempt();
            } catch (QueryException) {
                $refused = true;
            }
            $this->assertTrue($refused, "attempt {$i}");
        }

        $this->assertSame([$super, 'active'], [$this->super->fresh()->role_id, $this->super->fresh()->status->value]);
        $this->super->update(['name' => 'New name']);
        $this->assertSame('New name', $this->super->fresh()->name);
    }

    public function test_an_administrator_cannot_climb_above_their_own_access(): void
    {
        $admin = $this->person(Role::ADMINISTRATOR);
        $member = $this->person(Role::MEMBER);
        $wide = Role::query()->create(['name' => 'Wide', 'permissions' => ['access.view_users', 'access.manage_roles']]);
        $strong = $this->person($wide);
        $this->as($admin);

        foreach ([$this->super, $strong] as $target) {
            $this->patchJson("/api/v1/admin/users/{$target->id}", ['name' => 'x', 'email' => 'taken@example.com'])->assertForbidden();
            $this->postJson("/api/v1/admin/users/{$target->id}/password")->assertForbidden();
            $this->putJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended'])->assertForbidden();
            $this->postJson("/api/v1/admin/users/{$target->id}/sign-out")->assertForbidden();
        }
        foreach ([Role::named(Role::SUPER_ADMIN), $wide] as $role) {
            $this->patchJson("/api/v1/admin/users/{$member->id}", ['role_id' => $role->id])->assertForbidden();
            $this->postJson('/api/v1/admin/users', ['name' => 'x', 'email' => 'x@example.com', 'role_id' => $role->id])->assertForbidden();
        }
        $this->postJson('/api/v1/admin/roles', ['name' => 'Mine', 'permissions' => ['access.manage_roles']])->assertForbidden();
        $this->deleteJson("/api/v1/admin/users/{$member->id}", ['email' => $member->email])->assertForbidden();
        $this->putJson('/api/v1/admin/registration', ['mode' => 'open'])->assertForbidden();
        $this->patchJson("/api/v1/admin/users/{$member->id}", ['name' => 'Renamed'])->assertOk();
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_a_role_manager_only_gives_what_they_have(): void
    {
        $manager = Role::query()->create(['name' => 'Role manager', 'permissions' => ['access.view_users', 'access.manage_roles', 'tasks.view']]);
        $member = Role::named(Role::MEMBER);
        $this->as($this->person($manager));

        $this->postJson('/api/v1/admin/roles', ['name' => 'Reader', 'permissions' => ['tasks.view']])->assertCreated();
        $this->postJson('/api/v1/admin/roles', ['name' => 'Money', 'permissions' => ['accounting.create']])->assertForbidden();
        $this->putJson("/api/v1/admin/roles/{$manager->id}", ['name' => 'Role manager', 'permissions' => ['access.view_users', 'access.manage_roles', 'access.delete_users']])->assertForbidden();
        $this->putJson("/api/v1/admin/roles/{$member->id}", ['name' => 'Member', 'permissions' => []])->assertForbidden();
        $this->assertSame(['access.view_users', 'access.manage_roles', 'tasks.view'], $manager->fresh()->permissions);
    }

    public function test_roles_are_created_changed_and_protected(): void
    {
        $role = $this->postJson('/api/v1/admin/roles', ['name' => 'Writer', 'permissions' => ['tasks.create']])
            ->assertCreated()->assertJsonPath('data.permissions', ['tasks.view', 'tasks.create'])->json('data.id');
        $ann = $this->person(Role::query()->findOrFail($role));
        $this->as($ann)->getJson('/api/v1/goals')->assertForbidden();
        $this->as($ann)->postJson('/api/v1/tasks', ['title' => 'x'])->assertCreated();

        $this->as($this->super)->putJson("/api/v1/admin/roles/{$role}", ['name' => 'Writer', 'permissions' => ['goals.view']])->assertOk();
        $this->as($ann)->getJson('/api/v1/tasks')->assertForbidden();
        $this->as($ann)->getJson('/api/v1/goals')->assertOk();

        $this->as($this->super);
        $this->postJson('/api/v1/admin/roles', ['name' => 'Writer', 'permissions' => []])->assertUnprocessable();
        $this->postJson('/api/v1/admin/roles', ['name' => 'Bad', 'permissions' => ['tasks.everything']])->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/roles/{$role}")->assertConflict();
        $this->patchJson("/api/v1/admin/users/{$ann->id}", ['role_id' => Role::named(Role::MEMBER)->id])->assertOk();
        $this->deleteJson("/api/v1/admin/roles/{$role}")->assertNoContent();
        $this->deleteJson('/api/v1/admin/roles/'.Role::named(Role::MEMBER)->id)->assertForbidden();
        $this->putJson('/api/v1/admin/roles/'.Role::named(Role::SUPER_ADMIN)->id, ['name' => 'x', 'permissions' => []])->assertForbidden();
    }

    public function test_deleting_an_account_removes_everything_it_owned_and_nothing_else(): void
    {
        Storage::fake('local');
        $ann = $this->person(Role::MEMBER);
        foreach ([$ann, $this->super] as $user) {
            Task::factory()->for($user)->create();
            FinancialAccount::factory()->for($user)->create();
            Storage::disk('local')->put("avatars/{$user->id}-".str_repeat('a', 32).'.webp', 'x');
        }
        Storage::disk('local')->put("avatars/{$ann->id}1-".str_repeat('a', 32).'.webp', 'x');

        Storage::disk('local')->put("avatars/{$ann->id}-".str_repeat('b', 32).'.jpg', 'x');

        $this->deleteJson("/api/v1/admin/users/{$ann->id}", ['email' => 'wrong@example.com'])->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/users/{$ann->id}", ['email' => strtoupper($ann->email)])->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $ann->id]);
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (Schema::hasColumn($table, 'user_id') && $table !== 'access_events') {
                $this->assertSame(0, DB::table($table)->where('user_id', $ann->id)->count(), $table);
            }
        }
        $this->assertSame([1, 1, 2], [Task::query()->count(), FinancialAccount::query()->count(), count(Storage::disk('local')->files('avatars'))]);
        $this->assertSame($ann->email, AccessEvent::query()->where('action', 'user.deleted')->sole()->subject);
    }

    public function test_the_command_names_a_super_admin_only_when_there_is_none(): void
    {
        DB::unprepared('DROP TRIGGER super_admin_not_demoted');
        $ann = $this->person(Role::MEMBER, ['email' => 'ann@example.com', 'status' => 'suspended']);
        $this->super->forceFill(['role_id' => $ann->role_id])->save();

        $this->artisan('focus:super-admin', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('focus:super-admin', ['email' => 'Ann@example.com'])->assertSuccessful();
        $this->assertSame([Role::SUPER_ADMIN, 'active'], [$ann->fresh()->role->key, $ann->fresh()->status->value]);
    }

    public function test_sign_ins_are_logged_with_the_address_and_device(): void
    {
        $ann = $this->person(Role::MEMBER, ['email' => 'ann@example.com', 'password' => 'Own-Password-2026']);
        $this->app['auth']->forgetGuards();
        $from = ['Origin' => config('app.url'), 'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Chrome/140.0 Safari/537.36'];
        $try = fn (string $email, string $password) => $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])
            ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password], $from);

        $try('ann@example.com', 'wrong')->assertUnprocessable();
        $try('typed-a-secret-here@example.com', 'wrong')->assertUnprocessable();
        $try('ann@example.com', 'Own-Password-2026')->assertOk();

        $events = AccessEvent::query()->orderBy('id')->get();
        $this->assertSame(['auth.failed', 'auth.failed', 'auth.signed_in'], $events->pluck('action')->all());
        $this->assertSame(['ann@example.com', 'An email with no account', 'ann@example.com'], $events->pluck('subject')->all());
        $this->assertSame(['192.168.1.20', 'Chrome on Linux', 'Member', $ann->id], [$events[2]->ip, $events[2]->device, $events[2]->actor_role, $events[2]->actor_id]);
    }

    public function test_resource_use_counts_areas_and_addresses_but_never_content(): void
    {
        $ann = $this->person(Role::MEMBER, ['name' => 'Ann Lee', 'email' => 'ann@example.com']);
        $this->as($ann);
        $this->postJson('/api/v1/tasks', ['title' => 'Private plan'])->assertCreated();
        $this->getJson('/api/v1/tasks')->assertOk();
        $this->getJson('/api/v1/tasks')->assertOk();
        $this->getJson('/api/v1/accounting/accounts')->assertOk();
        $this->getJson('/api/v1/admin/usage')->assertForbidden();

        $this->as($this->super);
        $response = $this->getJson('/api/v1/admin/usage?user='.$ann->id)->assertOk()->assertJsonCount(2, 'data');
        $rows = collect($response->json('data'))->keyBy('area');
        $this->assertSame([2, 1, '127.0.0.1', 'ann@example.com'], [$rows['Tasks']['views'], $rows['Tasks']['changes'], $rows['Tasks']['ip'], $rows['Tasks']['user']['email']]);
        $this->assertSame(['id', 'ip', 'device', 'views', 'changes', 'area', 'user', 'last_used_at'], array_keys($rows['Tasks']));
        $this->assertStringNotContainsString('Private plan', $response->getContent());
        $this->getJson('/api/v1/admin/usage?search=ann%20lee')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/usage?search=money')->assertJsonCount(1, 'data');

        $logged = $this->getJson('/api/v1/admin/activity?type=usage&user='.$ann->id)->assertOk()->assertJsonCount(2, 'data');
        $tasks = collect($logged->json('data'))->firstWhere('subject', 'Tasks');
        $this->assertSame(['usage', 2, 1, 'ann@example.com'], [$tasks['action'], $tasks['views'], $tasks['changes'], $tasks['actor']]);
        $this->assertSame(0, DB::getSchemaBuilder()->hasTable('access_usage') ? 1 : 0);
    }

    public function test_one_activity_entry_can_be_viewed_in_full(): void
    {
        $ann = $this->person(Role::MEMBER, ['name' => 'Ann Lee', 'email' => 'ann@example.com']);
        $this->putJson("/api/v1/admin/users/{$ann->id}/status", ['status' => 'suspended'])->assertOk();
        $id = AccessEvent::query()->where('action', 'like', 'user.%')->latest('id')->value('id');

        $this->getJson("/api/v1/admin/activity/{$id}")->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.user.email', 'ann@example.com')
            ->assertJsonPath('data.actor_user.id', $this->super->id)
            ->assertJsonPath('data.actor_role', 'Super admin')
            ->assertJsonPath('data.views', null);
        $this->getJson('/api/v1/admin/activity/99999')->assertNotFound();

        $this->as($this->person(Role::MEMBER));
        $this->getJson("/api/v1/admin/activity/{$id}")->assertForbidden();
    }

    public function test_an_account_can_be_viewed_with_its_access_and_filtered_activity(): void
    {
        $ann = $this->person(Role::MEMBER, ['email' => 'ann@example.com']);
        $this->putJson("/api/v1/admin/users/{$ann->id}/status", ['status' => 'suspended'])->assertOk();
        $this->postJson('/api/v1/admin/roles', ['name' => 'Reader', 'permissions' => ['tasks.view']])->assertCreated();

        $this->getJson("/api/v1/admin/users/{$ann->id}")->assertOk()
            ->assertJsonPath('data.email', 'ann@example.com')->assertJsonPath('meta.sessions', [])
            ->assertJsonMissingPath('data.settings')->assertJsonMissingPath('data.notes');
        $this->getJson('/api/v1/admin/users/99999')->assertNotFound();
        $this->getJson("/api/v1/admin/activity?user={$ann->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.actor_role', 'Super admin');
        $this->getJson('/api/v1/admin/activity?type=roles')->assertJsonCount(1, 'data')->assertJsonPath('data.0.subject', 'Reader');
        $this->getJson('/api/v1/admin/activity?search=127.0.0.1')->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/admin/activity?type=usage')->assertJsonCount(1, 'data')->assertJsonPath('data.0.subject', 'Users and access');
        $this->getJson('/api/v1/admin/activity?type=nope')->assertUnprocessable();

        $viewer = $this->person(Role::query()->create(['name' => 'Viewer', 'permissions' => ['access.view_users']]));
        $this->as($viewer)->getJson("/api/v1/admin/users/{$ann->id}")->assertOk()->assertJsonPath('meta.sessions', null);
    }
}
