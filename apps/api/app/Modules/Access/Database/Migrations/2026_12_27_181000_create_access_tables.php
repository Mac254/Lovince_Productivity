<?php

use App\Modules\Access\Models\Role;
use App\Providers\PermissionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ADMINISTRATOR = [
        'access.view_users', 'access.create_users', 'access.update_users', 'access.suspend_users',
        'access.reset_passwords', 'access.assign_roles', 'access.view_activity',
    ];

    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->nullable()->unique();
            $table->string('name', 40)->unique();
            $table->string('description', 200)->nullable();
            $table->json('permissions');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable()->index();
        });

        Schema::create('access_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('actor', 255)->nullable();
            $table->string('subject', 255)->nullable();
            $table->string('action', 40);
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at')->index();
        });

        Schema::create('access_settings', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->string('value', 40);
        });

        $personal = array_values(array_filter(
            app(PermissionRegistry::class)->all(),
            fn (string $permission) => ! str_starts_with($permission, 'access.'),
        ));
        $roles = [
            [Role::SUPER_ADMIN, 'Super admin', 'Manages every account and role.', []],
            [Role::ADMINISTRATOR, 'Administrator', 'Helps manage accounts.', [...$personal, ...self::ADMINISTRATOR]],
            [Role::MEMBER, 'Member', 'Uses the whole app with their own data.', $personal],
        ];
        foreach ($roles as [$key, $name, $description, $permissions]) {
            DB::table('roles')->insert([
                'key' => $key,
                'name' => $name,
                'description' => $description,
                'permissions' => json_encode($permissions),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $ids = DB::table('roles')->pluck('id', 'key');
        DB::table('users')->update(['role_id' => $ids[Role::MEMBER]]);
        DB::table('users')->where('id', DB::table('users')->min('id'))->update(['role_id' => $ids[Role::SUPER_ADMIN]]);
    }

    public function down(): void
    {
        Schema::dropIfExists('access_settings');
        Schema::dropIfExists('access_events');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role_id']);
            $table->dropColumn('role_id');
        });
        Schema::dropIfExists('roles');
    }
};
