<?php

namespace App\Modules\Access\Tests\Feature;

use App\Modules\Access\Models\AccessEvent;
use App\Modules\Access\Models\Role;
use App\Modules\Accounting\Models\FinancialAccount;
use App\Modules\Tasks\Models\Task;
use App\Modules\Users\Models\User;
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
        $this->getJson('/api/v1/admin/users?search=ANN')->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'ann@example.com');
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
        $this->assertSame(['user.suspended', 'user.restored'], AccessEvent::query()->pluck('action')->all());
    }

    public function test_nobody_manages_themselves_or_removes_the_last_super_admin(): void
    {
        $me = $this->super;
        $this->patchJson("/api/v1/admin/users/{$me->id}", ['role_id' => Role::named(Role::MEMBER)->id])->assertForbidden();
        $this->putJson("/api/v1/admin/users/{$me->id}/status", ['status' => 'suspended'])->assertForbidden();
        $this->postJson("/api/v1/admin/users/{$me->id}/password")->assertForbidden();
        $this->deleteJson("/api/v1/admin/users/{$me->id}", ['email' => $me->email])->assertForbidden();

        $second = $this->person(Role::SUPER_ADMIN);
        $me->forceFill(['status' => 'suspended'])->saveQuietly();
        $this->actingAs($me->fresh()->forceFill(['status' => 'active']));
        $this->putJson("/api/v1/admin/users/{$second->id}/status", ['status' => 'suspended'])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/users/{$second->id}", ['role_id' => Role::named(Role::MEMBER)->id])->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/users/{$second->id}", ['email' => $second->email])->assertUnprocessable();
        $this->assertSame(['active', Role::SUPER_ADMIN], [$second->fresh()->status->value, $second->fresh()->role->key]);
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

    public function test_the_command_recovers_super_admin_access(): void
    {
        $ann = $this->person(Role::MEMBER, ['email' => 'ann@example.com', 'status' => 'suspended']);

        $this->artisan('focus:super-admin', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('focus:super-admin', ['email' => 'Ann@example.com'])->assertSuccessful();
        $this->assertSame([Role::SUPER_ADMIN, 'active'], [$ann->fresh()->role->key, $ann->fresh()->status->value]);
    }
}
