<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_profiles', fn (Blueprint $table) => $table->string('birthday_month_day', 5)->nullable());
        Schema::create('employee_saved_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('filters');
            $table->json('columns');
            $table->timestamps();
            $table->unique(['organization_id', 'user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_saved_views');
        Schema::table('employee_profiles', fn (Blueprint $table) => $table->dropColumn('birthday_month_day'));
    }
};
