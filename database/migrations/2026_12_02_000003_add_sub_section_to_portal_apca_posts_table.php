<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->string('sub_section', 80)->nullable()->index()->after('section');
        });
    }

    public function down(): void
    {
        Schema::table('portal_apca_posts', function (Blueprint $table): void {
            $table->dropColumn('sub_section');
        });
    }
};
