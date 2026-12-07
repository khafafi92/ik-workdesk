<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistant_sources', function (Blueprint $table): void {
            $table->string('ocr_status', 12)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_sources', function (Blueprint $table): void {
            $table->dropColumn('ocr_status');
        });
    }
};
