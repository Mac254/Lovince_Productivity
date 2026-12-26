<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracked_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_reading_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('kind', 20);
            $table->string('name', 200);
            $table->string('detail', 200)->nullable();
            $table->unsignedInteger('seconds');
            $table->unsignedSmallInteger('logged_minutes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'date', 'kind', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracked_times');
    }
};
