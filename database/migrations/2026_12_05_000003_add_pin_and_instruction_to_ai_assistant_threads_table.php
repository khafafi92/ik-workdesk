<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistant_threads', function (Blueprint $table): void {
            $table->boolean('is_pinned')->default(false)->after('title');
            $table->text('system_instruction')->nullable()->after('is_pinned');
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_threads', function (Blueprint $table): void {
            $table->dropColumn(['is_pinned', 'system_instruction']);
        });
    }
};
