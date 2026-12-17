<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('timezone');
            $table->enum('unit', ['days', 'hours']);
            $table->unsignedInteger('working_days');
            $table->unsignedSmallInteger('minutes_per_day')->nullable();
            $table->unsignedBigInteger('amount_hundredths');
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->index(['employee_profile_id', 'status', 'starts_on', 'ends_on'], 'leave_requests_employee_status_dates_index');
        });

        Schema::create('leave_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_balance_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount_hundredths');
            $table->timestamps();
            $table->unique(['leave_request_id', 'leave_balance_id']);
            $table->index('leave_balance_id');
        });

        Schema::create('leave_approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('approver_profile_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->index(['approver_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_approval_steps');
        Schema::dropIfExists('leave_reservations');
        Schema::dropIfExists('leave_requests');
    }
};
