<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_shifts', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->time('clock_in_time')->default('08:00:00');
            $table->time('clock_out_time')->default('17:00:00');
            $table->unsignedInteger('work_duration_minutes')->default(540);
            $table->unsignedInteger('late_tolerance_minutes')->default(60);
            $table->unsignedInteger('overtime_leave_threshold_minutes')->default(300);
            $table->boolean('is_flexible_shift')->default(true);
            $table->json('work_days')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('attendance_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('radius_meters')->default(100);
            $table->boolean('is_flexible')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->foreignId('work_shift_id')
                ->nullable()
                ->after('supervisor_employee_id')
                ->constrained('work_shifts')
                ->nullOnDelete();
        });

        Schema::create('employee_attendance_location', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('attendance_location_id')->constrained('attendance_locations')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'attendance_location_id'], 'emp_att_loc_unique');
        });

        Schema::create('attendance_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('work_shift_id')->nullable()->constrained('work_shifts')->nullOnDelete();
            $table->date('attendance_date');
            $table->timestamp('clock_in_at')->nullable();
            $table->decimal('clock_in_latitude', 10, 7)->nullable();
            $table->decimal('clock_in_longitude', 10, 7)->nullable();
            $table->foreignId('clock_in_location_id')->nullable()->constrained('attendance_locations')->nullOnDelete();
            $table->unsignedInteger('clock_in_distance_meters')->nullable();
            $table->boolean('clock_in_within_radius')->default(true);
            $table->string('clock_in_photo_path')->nullable();
            $table->text('clock_in_note')->nullable();
            $table->timestamp('clock_out_at')->nullable();
            $table->decimal('clock_out_latitude', 10, 7)->nullable();
            $table->decimal('clock_out_longitude', 10, 7)->nullable();
            $table->foreignId('clock_out_location_id')->nullable()->constrained('attendance_locations')->nullOnDelete();
            $table->unsignedInteger('clock_out_distance_meters')->nullable();
            $table->boolean('clock_out_within_radius')->default(true);
            $table->string('clock_out_photo_path')->nullable();
            $table->text('clock_out_note')->nullable();
            $table->timestamp('expected_clock_out_at')->nullable();
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->unsignedTinyInteger('overtime_leave_earned')->default(0);
            $table->string('status')->default('on_time');
            $table->timestamps();

            $table->unique(['employee_id', 'attendance_date']);
            $table->index(['attendance_date', 'status']);
        });

        Schema::create('leave_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->boolean('deducts_balance')->default(true);
            $table->decimal('default_annual_quota', 6, 1)->default(0);
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_leave_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('quota', 6, 1)->default(0);
            $table->decimal('used', 6, 1)->default(0);
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'year'], 'emp_leave_balance_unique');
        });

        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->foreignId('supervisor_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('total_days', 5, 1);
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status')->default('pending_supervisor');
            $table->foreignId('supervisor_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('supervisor_decided_at')->nullable();
            $table->text('supervisor_note')->nullable();
            $table->foreignId('hr_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hr_decided_at')->nullable();
            $table->text('hr_note')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('employee_leave_balances');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('employee_attendance_location');

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('work_shift_id');
        });

        Schema::dropIfExists('attendance_locations');
        Schema::dropIfExists('work_shifts');
    }
};
