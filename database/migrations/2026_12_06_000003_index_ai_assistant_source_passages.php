<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistant_source_chunks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('ai_assistant_sources')->cascadeOnDelete();
            $table->unsignedInteger('page')->nullable();
            $table->text('content');
            $table->index(['source_id', 'id']);
        });
        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->longText('source_quotes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_messages', function (Blueprint $table): void {
            $table->dropColumn('source_quotes');
        });
        Schema::dropIfExists('ai_assistant_source_chunks');
    }
};
