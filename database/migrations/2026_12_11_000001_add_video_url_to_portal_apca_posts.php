<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('portal_apca_posts', 'video_url')) {
            return;
        }

        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->text('video_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->dropColumn('video_url');
        });
    }
};
