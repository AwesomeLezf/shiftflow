<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment('local') || User::query()->where('email', 'test@example.com')->exists()) {
            return;
        }

        User::factory()->create([
            'name' => 'ShiftFlow Demo',
            'email' => 'test@example.com',
        ]);
    }
}
