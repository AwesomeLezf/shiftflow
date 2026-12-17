<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['positions', 'contract_types', 'locations', 'teams'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->string('name');

                if ($name === 'locations') {
                    $table->string('timezone');
                }

                $table->timestamps();
                $table->unique(['organization_id', 'name']);
            });
        }

        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->foreignId('position_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('contract_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('hired_on')->nullable();
        });

        Schema::create('employee_profile_team', function (Blueprint $table) {
            $table->foreignId('employee_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_manager')->default(false);
            $table->primary(['employee_profile_id', 'team_id']);
            $table->index(['team_id', 'is_manager']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_profile_team');

        Schema::table('employee_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('position_id');
            $table->dropConstrainedForeignId('contract_type_id');
            $table->dropConstrainedForeignId('location_id');
            $table->dropColumn('hired_on');
        });

        foreach (['teams', 'locations', 'contract_types', 'positions'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
