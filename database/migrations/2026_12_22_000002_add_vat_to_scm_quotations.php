<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scm_quotations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('vat_basis_points')->nullable();
            $table->boolean('non_pkp')->nullable();
            $table->unsignedBigInteger('extra_tax_minor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('scm_quotations', function (Blueprint $table): void {
            $table->dropColumn(['vat_basis_points', 'non_pkp', 'extra_tax_minor']);
        });
    }
};
