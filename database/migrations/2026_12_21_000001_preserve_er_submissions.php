<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_request_files', function (Blueprint $table): void {
            $table->timestamp('detached_at')->nullable();
        });
        Schema::create('finance_er_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('finance_request_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('round');
            $table->timestamp('submitted_at');
            $table->json('snapshot');
            $table->unique(['finance_request_id', 'round']);
        });
        Schema::create('finance_er_submission_files', function (Blueprint $table): void {
            $table->foreignId('submission_id')->constrained('finance_er_submissions')->restrictOnDelete();
            $table->foreignId('file_id')->constrained('finance_request_files')->restrictOnDelete();
            $table->primary(['submission_id', 'file_id']);
            $table->index('file_id');
        });
    }

    public function down(): void
    {
        if (DB::table('finance_er_submissions')->exists() || DB::table('finance_request_files')->whereNotNull('detached_at')->exists()) {
            throw new RuntimeException('Riwayat pengajuan ER sudah digunakan. Pembatalan migrasi dihentikan.');
        }
        Schema::drop('finance_er_submission_files');
        Schema::drop('finance_er_submissions');
        Schema::table('finance_request_files', fn (Blueprint $table) => $table->dropColumn('detached_at'));
    }
};
