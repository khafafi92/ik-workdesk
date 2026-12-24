<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SCOPES = [
        'scm_approval_policies' => ['scm_policy_scope_unique', ['company', 'department_id', 'need_type', 'request_kind']],
        'travel_approval_policies' => ['travel_approval_scope_type_unique', ['company', 'department_id', 'document_kind', 'travel_type']],
        'finance_request_policies' => ['finance_request_policies_scope_unique', ['company', 'kind', 'approval_department_id']],
    ];

    public function up(): void
    {
        foreach (self::SCOPES as $name => [$index, $columns]) {
            Schema::table($name, function (Blueprint $table) use ($index, $columns) {
                $table->unsignedBigInteger('requester_id')->default(0);
                $table->unique([...$columns, 'requester_id'], $index.'_requester');
                $table->dropUnique($index);
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::SCOPES) as $name) {
            if (DB::table($name)->where('requester_id', '<>', 0)->exists()) {
                throw new RuntimeException("Remove requester-specific policies from {$name} before rolling back.");
            }
        }
        foreach (self::SCOPES as $name => [$index, $columns]) {
            Schema::table($name, function (Blueprint $table) use ($index, $columns) {
                $table->unique($columns, $index);
                $table->dropUnique($index.'_requester');
                $table->dropColumn('requester_id');
            });
        }
    }
};
