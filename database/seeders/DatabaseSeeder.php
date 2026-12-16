<?php

namespace Database\Seeders;

use App\Enums\EmployeeRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        DB::transaction(function (): void {
            $organization = Organization::query()->firstOrCreate(
                ['slug' => 'shiftflow-demo'],
                ['name' => 'ShiftFlow Demo', 'timezone' => 'Europe/Warsaw'],
            );

            $accounts = [
                ['test@example.com', 'ShiftFlow Demo', EmployeeRole::Employee],
                ['manager@example.com', 'Alex Jensen', EmployeeRole::TeamManager],
                ['admin@example.com', 'Priya Shah', EmployeeRole::Administrator],
            ];

            foreach ($accounts as [$email, $name, $role]) {
                $user = User::query()->where('email', $email)->first()
                    ?? User::factory()->create(['email' => $email, 'name' => $name]);

                $user->employeeProfile()->firstOrCreate([], [
                    'organization_id' => $organization->id,
                    'role' => $role,
                ]);
            }
        });
    }
}
