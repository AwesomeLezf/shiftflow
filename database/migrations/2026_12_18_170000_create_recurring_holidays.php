<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('holiday_calendar_id')->constrained()->cascadeOnDelete();
            $table->string('month_day', 5);
            $table->string('name');
            $table->timestamps();
            $table->unique(['holiday_calendar_id', 'month_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_holidays');
    }
};
