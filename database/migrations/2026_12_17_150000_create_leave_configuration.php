<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->json('working_days')->default('[1,2,3,4,5]');
            $table->unsignedSmallInteger('minutes_per_workday')->default(480);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('unit', ['days', 'hours']);
            $table->enum('balance_mode', ['own', 'shared', 'unlimited']);
            $table->foreignId('balance_source_id')->nullable()->constrained('leave_types')->restrictOnDelete();
            $table->foreignId('approver_profile_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
            $table->index('balance_source_id');
        });

        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('amount_hundredths');
            $table->timestamps();
            $table->unique(['employee_profile_id', 'leave_type_id', 'year']);
        });

        Schema::create('opening_balance_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_balance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('previous_hundredths')->nullable();
            $table->unsignedInteger('amount_hundredths');
            $table->string('reason');
            $table->timestamp('created_at');
            $table->index(['leave_balance_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balance_changes');
        Schema::dropIfExists('leave_balances');
        Schema::dropIfExists('leave_types');
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['working_days', 'minutes_per_workday']);
        });
    }
};
