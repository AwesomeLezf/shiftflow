<?php

namespace Tests\Feature;

use App\Enums\EmployeeRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProvisionAdministratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_provisioning_creates_one_organization_and_sends_a_password_setup_link(): void
    {
        Notification::fake();
        $arguments = ['organization' => 'Test Studio', 'email' => 'admin@example.test', '--timezone' => 'Europe/Warsaw'];
        $this->artisan('shiftflow:provision-admin', $arguments)->assertSuccessful();
        $admin = User::query()->sole();
        $organization = Organization::query()->sole();
        $this->assertSame('test-studio', $organization->slug);
        $this->assertSame('Europe/Warsaw', $organization->timezone);
        $this->assertSame(EmployeeRole::Administrator, $admin->employeeProfile->role);
        $this->assertFalse($admin->hasVerifiedEmail());
        Notification::assertSentTo($admin, ResetPassword::class);

        $this->artisan('shiftflow:provision-admin', $arguments)->assertFailed();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('organizations', 1);
    }
}
