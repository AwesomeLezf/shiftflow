<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function personal(Request $request): Response
    {
        return $this->render($request, 'personal');
    }

    public function team(Request $request): Response
    {
        return $this->render($request, 'team');
    }

    public function administration(Request $request): Response
    {
        return $this->render($request, 'administration');
    }

    private function render(Request $request, string $workspace): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_if($profile?->is_active === false, 403);

        return Inertia::render('Dashboard', [
            'workspace' => $workspace,
            'managedTeams' => $workspace === 'team'
                ? $profile?->teams()->where('teams.organization_id', $profile->organization_id)
                    ->wherePivot('is_manager', true)->withCount('members')->orderBy('name')->get()
                : [],
            'profile' => $profile === null ? null : [
                'role' => $profile->role->value,
                'organization' => [
                    'name' => $profile->organization->name,
                    'timezone' => $profile->organization->timezone,
                ],
            ],
        ]);
    }
}
