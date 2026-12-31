<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_events', function (Blueprint $table) {
            $table->string('tally', 200)->nullable()->unique();
            $table->unsignedInteger('views')->nullable();
            $table->unsignedInteger('changes')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        if (! Schema::hasTable('access_usage')) {
            return;
        }

        DB::table('access_usage')
            ->join('users', 'users.id', '=', 'access_usage.user_id')
            ->leftJoin('roles', 'roles.id', '=', 'users.role_id')
            ->orderBy('access_usage.id')
            ->select('access_usage.*', 'users.email', 'roles.name as role')
            ->chunk(500, function ($rows) {
                DB::table('access_events')->insert($rows->map(fn ($row) => [
                    'actor_id' => $row->user_id,
                    'actor' => $row->email,
                    'actor_role' => $row->role,
                    'user_id' => $row->user_id,
                    'subject' => $row->area,
                    'action' => 'usage',
                    'ip' => $row->ip,
                    'device' => $row->device,
                    'views' => $row->views,
                    'changes' => $row->changes,
                    'tally' => implode('|', [$row->user_id, substr((string) $row->date, 0, 10), $row->area, $row->ip, $row->device]),
                    'created_at' => substr((string) $row->date, 0, 10).' 00:00:00',
                    'updated_at' => $row->last_used_at,
                ])->all());
            });

        Schema::drop('access_usage');
    }

    public function down(): void
    {
        Schema::create('access_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->string('area', 40);
            $table->string('ip', 45);
            $table->string('device', 80);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('changes')->default(0);
            $table->dateTime('last_used_at')->index();
            $table->unique(['user_id', 'date', 'area', 'ip', 'device']);
        });
        DB::table('access_events')->where('action', 'usage')->delete();
        Schema::table('access_events', function (Blueprint $table) {
            $table->dropUnique(['tally']);
            $table->dropColumn(['tally', 'views', 'changes', 'updated_at']);
        });
    }
};
