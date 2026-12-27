<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_events', function (Blueprint $table) {
            $table->string('actor_role', 40)->nullable();
            $table->string('device', 80)->nullable();
        });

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
    }

    public function down(): void
    {
        Schema::dropIfExists('access_usage');
        Schema::table('access_events', fn (Blueprint $table) => $table->dropColumn(['actor_role', 'device']));
    }
};
