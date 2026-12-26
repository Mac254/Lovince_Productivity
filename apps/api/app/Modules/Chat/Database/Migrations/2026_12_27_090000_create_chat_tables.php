<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_key', 64);
            $table->text('body');
            $table->string('reply', 1000);
            $table->timestamps();

            $table->unique(['user_id', 'client_key']);
        });

        Schema::create('chat_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('chat_message_id')->index()->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('state', 20);
            $table->string('title', 200);
            $table->date('date');
            $table->json('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_items');
        Schema::dropIfExists('chat_messages');
    }
};
