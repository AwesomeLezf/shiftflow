<?php

namespace App\Http\Controllers\Administration;

use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use App\Support\OrganizationSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

class SetupGuideController
{
    public function __invoke(Request $request, OrganizationSetup $setup): Response|RedirectResponse
    {
        $organization = $request->user()->employeeProfile->organization;

        if (! $setup->needsGuide($organization)) {
            return to_route('administration.employees.index');
        }

        return Inertia::render('administration/SetupGuide', [
            ...$setup->checklist($organization),
            'canFinish' => $setup->canFinish($organization),
            'localMail' => app()->environment('local') && config('mail.default') === 'log',
        ]);
    }

    public function finish(Request $request, OrganizationSetup $setup): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($setup): void {
            if ($setup->needsGuide($organization)) {
                abort_unless($setup->canFinish($organization), 403);
                $organization->forceFill(['setup_guide_finished_at' => Date::now()])->save();
            }
        });

        return to_route('administration.employees.index');
    }
}
