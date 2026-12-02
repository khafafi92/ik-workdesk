<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scm_purchase_orders', function (Blueprint $table): void {
            $table->string('signed_path')->nullable()->after('snapshot');
            $table->string('signed_name')->nullable()->after('signed_path');
            $table->string('signed_mime', 100)->nullable()->after('signed_name');
            $table->unsignedBigInteger('signed_size')->nullable()->after('signed_mime');
            $table->timestamp('signed_at')->nullable()->after('signed_size');
            $table->foreignId('signed_by')->nullable()->after('signed_at')->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('scm_purchase_orders') && DB::table('scm_purchase_orders')->whereNotNull('signed_path')->exists()) {
            throw new RuntimeException('Pertahankan riwayat scan PO bertanda tangan yang sudah tersimpan.');
        }

        Schema::table('scm_purchase_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('signed_by');
            $table->dropColumn(['signed_path', 'signed_name', 'signed_mime', 'signed_size', 'signed_at']);
        });
    }
};
