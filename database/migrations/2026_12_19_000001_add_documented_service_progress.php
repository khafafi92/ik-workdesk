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
            $table->unsignedSmallInteger('progress_bps')->nullable();
        });
        Schema::table('finance_po_payments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('required_progress_bps')->nullable();
            $table->foreignId('service_receipt_id')->nullable()->constrained('scm_service_receipts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('scm_service_receipts')->whereNotNull('progress_bps')->exists()
            || DB::table('finance_po_payments')->whereNotNull('required_progress_bps')->exists()) {
            throw new RuntimeException('Data progres jasa sudah digunakan. Pembatalan migrasi dihentikan.');
        }
        Schema::table('finance_po_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_receipt_id');
            $table->dropColumn('required_progress_bps');
        });
        Schema::table('scm_service_receipts', function (Blueprint $table): void {
            $table->dropColumn('progress_bps');
        });
    }
};
