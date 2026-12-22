<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holiday_calendars', function (Blueprint $table): void {
            $table->unsignedSmallInteger('polish_holidays_stored_through')->nullable();
        });

        // Keep dates (including omissions) from calendars imported under the old system.
        DB::table('holiday_calendars')->where('polish_holidays_imported', true)
            ->update(['polish_holidays_stored_through' => 2035]);
    }

    public function down(): void
    {
        Schema::table('holiday_calendars', function (Blueprint $table): void {
            $table->dropColumn('polish_holidays_stored_through');
        });
    }
};
