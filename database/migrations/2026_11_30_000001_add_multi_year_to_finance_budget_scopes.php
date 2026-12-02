<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_budget_scopes', function (Blueprint $table): void {
            $table->boolean('is_multi_year')->default(false)->after('scope_key');
            $table->unsignedSmallInteger('end_year')->nullable()->after('is_multi_year');
        });
    }

    public function down(): void
    {
        Schema::table('finance_budget_scopes', function (Blueprint $table): void {
            $table->dropColumn(['is_multi_year', 'end_year']);
        });
    }
};
