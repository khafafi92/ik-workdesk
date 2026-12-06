<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistant_usage_archive', function (Blueprint $table): void {
            $table->unsignedBigInteger('message_id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32);
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['provider', 'created_at']);
        });

        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->string('response_mode', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->dropColumn('response_mode');
        });

        Schema::dropIfExists('ai_assistant_usage_archive');
    }
};
