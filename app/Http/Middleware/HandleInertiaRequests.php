<?php

namespace App\Http\Middleware;

use App\Notifications\LeaveRequestNotification;
use App\Support\OrganizationSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $workspaces = [];

        if ($user !== null && $user->employeeProfile?->is_active !== false) {
            $workspaces[] = ['key' => 'personal', 'label' => __('My workspace'), 'href' => route('dashboard', absolute: false)];

            if ($user->can('view-team-workspace')) {
                $workspaces[] = ['key' => 'team', 'label' => __('Team workspace'), 'href' => route('team.workspace', absolute: false)];
            }

            if ($user->can('view-administration')) {
                $workspaces[] = ['key' => 'administration', 'label' => __('Administration'), 'href' => route('administration.workspace', absolute: false)];
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            'translations' => fn () => (object) Lang::getLoader()->load(app()->getLocale(), '*', '*'),
            'auth' => [
                'user' => $user,
                'workspaces' => $workspaces,
                'canViewPeople' => $user?->employeeProfile?->is_active === true,
                'canViewTeamCalendar' => $user?->employeeProfile?->is_active === true,
                'canViewApprovals' => fn () => $user?->can('view-approvals') ?? false,
                'showSetupGuide' => fn () => $request->routeIs('administration.*')
                    && $user?->can('view-administration')
                    && ($request->routeIs('administration.setup-guide')
                        || app(OrganizationSetup::class)->needsGuide($user->employeeProfile->organization)),
            ],
            'unreadNotifications' => fn () => $user?->employeeProfile?->is_active === true
                ? $user->unreadNotifications()->where('type', LeaveRequestNotification::DATABASE_TYPE)->count()
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
