<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_approval_workflows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('scope_key');
            $table->timestamps();
            $table->unique(['leave_type_id', 'scope_key']);
        });

        Schema::create('leave_approval_workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_approval_workflow_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->boolean('automatic');
            $table->boolean('enabled')->default(true);
            $table->json('steps');
            $table->timestamps();
            $table->unique(['leave_approval_workflow_id', 'number'], 'leave_approval_workflow_version_number_unique');
        });

        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->foreignId('leave_approval_workflow_version_id')->nullable()
                ->constrained()->restrictOnDelete();
        });

        Schema::table('leave_approval_steps', function (Blueprint $table): void {
            $table->dropUnique(['leave_request_id']);
            $table->unsignedInteger('position')->default(1);
            $table->boolean('is_current')->default(true);
            $table->timestamp('activated_at')->nullable();
            $table->json('routing')->nullable();
            $table->unique(['leave_request_id', 'position']);
        });

        Schema::create('leave_approval_step_assignees', function (Blueprint $table): void {
            $table->foreignId('leave_approval_step_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_profile_id')->constrained()->cascadeOnDelete();
            $table->primary(['leave_approval_step_id', 'employee_profile_id'], 'leave_approval_step_assignees_primary');
            $table->index('employee_profile_id');
        });
    }

    public function down(): void
    {
        if (DB::table('leave_requests')->whereNotNull('leave_approval_workflow_version_id')->exists()) {
            throw new RuntimeException('Export or migrate requests with versioned workflows before rolling back.');
        }

        Schema::dropIfExists('leave_approval_step_assignees');
        Schema::table('leave_approval_steps', function (Blueprint $table): void {
            $table->dropUnique(['leave_request_id', 'position']);
            $table->dropColumn(['position', 'is_current', 'activated_at', 'routing']);
            $table->unique('leave_request_id');
        });
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('leave_approval_workflow_version_id'));
        Schema::dropIfExists('leave_approval_workflow_versions');
        Schema::dropIfExists('leave_approval_workflows');
    }
};
