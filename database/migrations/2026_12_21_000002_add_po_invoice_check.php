<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_po_payments', fn (Blueprint $table) => $table->json('invoice_check')->nullable());
    }

    public function down(): void
    {
        if (DB::table('finance_po_payments')->whereNotNull('invoice_check')->exists()) {
            throw new RuntimeException('Hasil pencocokan invoice sudah digunakan. Pembatalan migrasi dihentikan.');
        }
        Schema::table('finance_po_payments', fn (Blueprint $table) => $table->dropColumn('invoice_check'));
    }
};
