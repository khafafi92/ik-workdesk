<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->unsignedInteger('views_count')->default(0)->after('is_pinned');
        });
    }

    public function down(): void
    {
        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->dropColumn('views_count');
        });
    }
};
