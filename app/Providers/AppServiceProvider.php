<?php

namespace App\Providers;

use App\Enums\EmployeeRole;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));

        Gate::define('view-team-workspace', fn (User $user): bool => $user->employeeProfile?->is_active === true
            && $user->employeeProfile->role === EmployeeRole::TeamManager);

        Gate::define('view-administration', fn (User $user): bool => $user->employeeProfile?->is_active === true
            && $user->employeeProfile->role === EmployeeRole::Administrator);

        Gate::define('view-approvals', function (User $user): bool {
            $profile = $user->employeeProfile;

            return $profile?->is_active === true
                && ($profile->organization->leaveTypes()->where('approver_profile_id', $profile->id)->exists()
                    || LeaveRequest::query()->assignedTo($profile)->exists());
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
