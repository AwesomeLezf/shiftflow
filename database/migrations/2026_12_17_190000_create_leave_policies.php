<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('work_percentage')->default(100);
        });

        Schema::create('leave_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['organization_id', 'leave_type_id', 'name']);
        });

        Schema::create('leave_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_policy_id')->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->unsignedSmallInteger('priority')->default(0);
            $table->foreignId('contract_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('work_percentage')->nullable();
            $table->unsignedSmallInteger('minimum_tenure_months')->default(0);
            $table->unsignedInteger('annual_hundredths');
            $table->enum('frequency', ['annual', 'monthly']);
            $table->boolean('prorate_first_year')->default(false);
            $table->boolean('prorate_work_percentage')->default(false);
            $table->unsignedInteger('carryover_limit_hundredths')->default(0);
            $table->timestamps();
            $table->unique(['leave_policy_id', 'effective_from']);
        });

        Schema::create('leave_policy_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_policy_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('as_of');
            $table->char('fingerprint', 64)->unique();
            $table->json('inputs');
            $table->json('result');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_policy_calculations');
        Schema::dropIfExists('leave_policy_versions');
        Schema::dropIfExists('leave_policies');
        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropColumn('work_percentage');
        });
    }
};
