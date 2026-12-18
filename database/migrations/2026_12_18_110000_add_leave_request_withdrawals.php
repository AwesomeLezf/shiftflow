<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('leave_approval_steps', function (Blueprint $table): void {
            $table->timestamp('reminded_at')->nullable();
            $table->index(['is_current', 'status', 'reminded_at'], 'leave_steps_reminder_index');
        });
        Schema::create('leave_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_usage_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_refunds');
        Schema::table('leave_approval_steps', function (Blueprint $table): void {
            $table->dropIndex('leave_steps_reminder_index');
            $table->dropColumn('reminded_at');
        });
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('withdrawn_by_user_id');
            $table->dropColumn('withdrawn_at');
        });
    }
};
