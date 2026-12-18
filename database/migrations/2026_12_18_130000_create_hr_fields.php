<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_field_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });
        Schema::create('hr_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hr_field_category_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('kind');
            $table->json('options')->nullable();
            $table->json('permissions');
            $table->timestamps();
            $table->unique(['hr_field_category_id', 'name']);
        });
        Schema::create('hr_field_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hr_field_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_profile_id')->constrained()->cascadeOnDelete();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['hr_field_id', 'employee_profile_id']);
        });
        Schema::create('hr_field_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hr_field_value_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('previous')->nullable();
            $table->json('current')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['hr_field_changes', 'hr_field_values', 'hr_fields', 'hr_field_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
