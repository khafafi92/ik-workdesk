<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistant_threads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32)->default('openai');
            $table->string('title', 160);
            $table->timestamps();
            $table->index(['user_id', 'provider', 'updated_at']);
        });

        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->foreignId('thread_id')
                ->nullable()
                ->after('user_id')
                ->constrained('ai_assistant_threads')
                ->cascadeOnDelete();
            $table->index(['user_id', 'thread_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('thread_id');
        });

        Schema::dropIfExists('ai_assistant_threads');
    }
};
