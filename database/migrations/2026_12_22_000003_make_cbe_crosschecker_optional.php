<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scm_cbe_approval_policies', function (Blueprint $table): void {
            $table->foreignId('crosschecker_id')->nullable()->change();
        });
        Schema::table('scm_cbe_approvals', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('scm_cbe_approvals', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable(false)->change();
        });
        Schema::table('scm_cbe_approval_policies', function (Blueprint $table): void {
            $table->foreignId('crosschecker_id')->nullable(false)->change();
        });
    }
};
