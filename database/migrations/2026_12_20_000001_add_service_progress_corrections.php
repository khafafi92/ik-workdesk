<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scm_service_receipts', function (Blueprint $table): void {
            $table->foreignId('corrects_id')->nullable()->unique()->constrained('scm_service_receipts')->restrictOnDelete();
            $table->text('correction_reason')->nullable();
            $table->string('evidence_sha256', 64)->nullable();
            $table->foreignId('reused_evidence_id')->nullable()->constrained('scm_service_receipts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('scm_service_receipts')->whereNotNull('corrects_id')->orWhereNotNull('reused_evidence_id')->exists()) {
            throw new RuntimeException('Riwayat koreksi atau penggunaan ulang bukti sudah tersimpan. Pembatalan migrasi dihentikan.');
        }
        Schema::table('scm_service_receipts', function (Blueprint $table): void {
            $table->dropUnique(['corrects_id']);
            $table->dropConstrainedForeignId('corrects_id');
            $table->dropConstrainedForeignId('reused_evidence_id');
            $table->dropColumn(['correction_reason', 'evidence_sha256']);
        });
    }
};
