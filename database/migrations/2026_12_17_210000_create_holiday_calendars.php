<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holiday_calendars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('holiday_calendar_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name');
            $table->string('source');
            $table->timestamps();
            $table->unique(['holiday_calendar_id', 'date']);
        });

        foreach (['locations', 'employee_profiles'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('holiday_calendar_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['locations', 'employee_profiles'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('holiday_calendar_id');
            });
        }

        Schema::dropIfExists('holidays');
        Schema::dropIfExists('holiday_calendars');
    }
};
