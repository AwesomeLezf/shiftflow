<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_balance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_balance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_balance_id')->nullable()->constrained('leave_balances')->nullOnDelete();
            $table->foreignId('leave_policy_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind');
            $table->string('event_key', 80);
            $table->integer('amount_hundredths');
            $table->date('effective_on');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->unique(['leave_balance_id', 'event_key']);
            $table->index(['leave_balance_id', 'kind', 'effective_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_balance_entries');
    }
};
