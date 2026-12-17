<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_approval_steps', function (Blueprint $table) {
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->timestamp('decided_at')->nullable();
        });

        Schema::create('leave_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_reservation_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount_hundredths');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_usages');
        Schema::table('leave_approval_steps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by_user_id');
            $table->dropColumn(['comment', 'decided_at']);
        });
    }
};
