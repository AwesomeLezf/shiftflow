<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table): void {
            $table->string('availability')->default('everyone');
        });

        Schema::create('contract_type_leave_type', function (Blueprint $table): void {
            $table->foreignId('contract_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['leave_type_id', 'contract_type_id']);
            $table->index('contract_type_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_type_leave_type');

        Schema::table('leave_types', function (Blueprint $table): void {
            $table->dropColumn('availability');
        });
    }
};
