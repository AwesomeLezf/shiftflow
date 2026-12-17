<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table): void {
            $table->boolean('show_name_in_team_calendar')->default(false);
        });

        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->foreignId('substitute_profile_id')->nullable()->constrained('employee_profiles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('substitute_profile_id');
        });

        Schema::table('leave_types', function (Blueprint $table): void {
            $table->dropColumn('show_name_in_team_calendar');
        });
    }
};
