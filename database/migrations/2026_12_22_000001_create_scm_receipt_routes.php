<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scm_receipt_routes', function (Blueprint $table) {
            $table->id();
            $table->string('company', 16);
            $table->string('need_type', 16);
            $table->foreignId('receiver_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['company', 'need_type']);
        });
        Schema::table('scm_requests', function (Blueprint $table) {
            $table->foreignId('receipt_supervisor_id')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('scm_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_supervisor_id');
        });
        Schema::dropIfExists('scm_receipt_routes');
    }
};
