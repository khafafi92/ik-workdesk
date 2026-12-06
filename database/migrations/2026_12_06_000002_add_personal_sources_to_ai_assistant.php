<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistant_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->longText('content');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });

        Schema::table('ai_assistant_settings', function (Blueprint $table): void {
            $table->boolean('allows_personal_sources')->default(true);
        });

        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->boolean('uses_personal_sources')->default(false);
            $table->json('source_references')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->dropColumn(['uses_personal_sources', 'source_references']);
        });

        Schema::table('ai_assistant_settings', function (Blueprint $table): void {
            $table->dropColumn('allows_personal_sources');
        });

        Schema::dropIfExists('ai_assistant_sources');
    }
};
