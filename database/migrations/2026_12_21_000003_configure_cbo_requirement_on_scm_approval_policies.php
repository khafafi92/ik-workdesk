<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scm_approval_policies', function (Blueprint $table): void {
            $table->boolean('require_ho_cbo')->default(true);
        });
    }

    public function down(): void
    {
        if (DB::table('scm_approval_policies')->where('need_type', 'HO')->where('require_ho_cbo', false)->exists()) {
            throw new RuntimeException('Periksa aturan HO tanpa kewajiban CBO sebelum menghapus pengaturan ini.');
        }

        Schema::table('scm_approval_policies', fn (Blueprint $table) => $table->dropColumn('require_ho_cbo'));
    }
};
