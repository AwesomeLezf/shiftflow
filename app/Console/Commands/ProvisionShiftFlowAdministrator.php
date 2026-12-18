<?php

namespace App\Console\Commands;

use App\Enums\EmployeeRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProvisionShiftFlowAdministrator extends Command
{
    protected $signature = 'shiftflow:provision-admin {organization} {email} {--name=Administrator} {--timezone=UTC}';

    protected $description = 'Create an organization and send its first administrator a password setup link';

    public function handle(): int
    {
        $organization = trim((string) $this->argument('organization'));
        $email = Str::lower(trim((string) $this->argument('email')));
        $validator = Validator::make([
            'organization' => $organization,
            'slug' => Str::slug($organization),
            'email' => $email,
            'name' => $this->option('name'),
            'timezone' => $this->option('timezone'),
        ], [
            'organization' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:organizations'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'timezone'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();
        DB::transaction(function () use ($data): void {
            $org = Organization::query()->create([
                'name' => $data['organization'], 'slug' => $data['slug'], 'timezone' => $data['timezone'],
            ]);
            $user = User::query()->create([
                'name' => $data['name'], 'email' => $data['email'], 'password' => Str::random(48),
            ]);
            $user->employeeProfile()->create([
                'organization_id' => $org->id, 'role' => EmployeeRole::Administrator,
            ]);
        });

        if (Password::sendResetLink(['email' => $email]) !== Password::RESET_LINK_SENT) {
            $this->error('The administrator account exists. Request a new setup link from the sign-in page.');

            return self::FAILURE;
        }

        $this->info('Organization created and administrator password setup link sent.');

        return self::SUCCESS;
    }
}
