<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table): void {
            $table->json('request_rules')->nullable();
            $table->string('request_reason_mode')->default('hidden');
            $table->boolean('share_request_reason')->default(false);
            $table->boolean('allow_request_attachments')->default(false);
        });

        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->text('reason')->nullable();
            $table->boolean('share_reason')->default(false);
            $table->index(['substitute_profile_id', 'status', 'starts_on'], 'leave_requests_substitute_status_start_index');
        });

        Schema::create('leave_request_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('path')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_request_attachments');
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->dropIndex('leave_requests_substitute_status_start_index');
            $table->dropColumn(['reason', 'share_reason']);
        });
        Schema::table('leave_types', fn (Blueprint $table) => $table->dropColumn([
            'request_rules', 'request_reason_mode', 'share_request_reason', 'allow_request_attachments',
        ]));
    }
};
