<?php

namespace App\Http\Controllers\Administration;

use App\Support\OrganizationSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SetupGuideController
{
    public function __invoke(Request $request, OrganizationSetup $setup): Response|RedirectResponse
    {
        $checklist = $setup->checklist($request->user()->employeeProfile->organization);

        if ($setup->complete($checklist)) {
            return to_route('administration.employees.index');
        }

        return Inertia::render('administration/SetupGuide', [
            ...$checklist,
            'localMail' => app()->environment('local') && config('mail.default') === 'log',
        ]);
    }
}
