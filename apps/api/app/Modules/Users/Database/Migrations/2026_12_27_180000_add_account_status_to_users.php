<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->index();
            $table->boolean('must_change_password')->default(false);
            $table->dateTime('last_login_at')->nullable();
        });

        DB::table('users')->update(['email' => DB::raw('LOWER(TRIM(email))')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'must_change_password', 'last_login_at']);
        });
    }
};
