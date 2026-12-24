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
            $table->json('decision_modes')->nullable();
        });
        Schema::table('scm_request_approvals', function (Blueprint $table): void {
            $table->string('decision_mode', 12)->default('return');
        });
        Schema::table('scm_requests', function (Blueprint $table): void {
            $table->string('approval_outcome', 20)->nullable();
        });
        DB::table('scm_requests')->where('status', 'draft')->whereExists(fn ($query) => $query
            ->selectRaw('1')->from('scm_request_approvals')
            ->whereColumn('request_id', 'scm_requests.id')
            ->whereColumn('round', 'scm_requests.approval_round')
            ->where('status', 'returned'))->update(['approval_outcome' => 'returned']);
    }

    public function down(): void
    {
        if (DB::table('scm_request_approvals')->where('status', 'rejected')->orWhere('decision_mode', '!=', 'return')->exists()
            || DB::table('scm_approval_policies')->whereNotNull('decision_modes')->exists()) {
            throw new RuntimeException('Periksa pengaturan dan riwayat keputusan PR/SR sebelum menghapusnya.');
        }
        Schema::table('scm_requests', fn (Blueprint $table) => $table->dropColumn('approval_outcome'));
        Schema::table('scm_request_approvals', fn (Blueprint $table) => $table->dropColumn('decision_mode'));
        Schema::table('scm_approval_policies', fn (Blueprint $table) => $table->dropColumn('decision_modes'));
    }
};
