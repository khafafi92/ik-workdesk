<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->json('photos')->nullable();
            $table->string('qms_group', 24)->nullable();
            $table->date('event_start_date')->nullable();
            $table->date('event_end_date')->nullable();
            $table->time('event_start_time')->nullable();
            $table->time('event_end_time')->nullable();
            $table->string('event_location')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->dropColumn([
                'photos', 'qms_group', 'event_start_date', 'event_end_date',
                'event_start_time', 'event_end_time', 'event_location',
            ]);
        });
    }
};
