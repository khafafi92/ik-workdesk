<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scm_cbe_approval_policies', function (Blueprint $table): void {
            $table->string('need_type', 10)->default('PROJECT');
            $table->dropUnique(['company']);
            $table->unique(['company', 'need_type']);
        });
    }

    public function down(): void
    {
        if (DB::table('scm_cbe_approval_policies')->where('need_type', 'HO')->exists()) {
            throw new RuntimeException('Masih ada aturan CBE HO. Simpan pengaturan tersebut sebelum mengembalikan skema lama.');
        }
        Schema::table('scm_cbe_approval_policies', function (Blueprint $table): void {
            $table->dropUnique(['company', 'need_type']);
            $table->dropColumn('need_type');
            $table->unique(['company']);
        });
    }
};
