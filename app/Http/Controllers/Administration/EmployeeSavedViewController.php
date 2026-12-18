<?php

namespace App\Http\Controllers\Administration;

use App\Models\EmployeeSavedView;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EmployeeSavedViewController
{
    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $view = OrganizationAdminWrite::run($actor, function (Organization $organization) use ($request, $actor): EmployeeSavedView {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:80'],
                'filters' => ['present', 'array:search,team,position,status'],
                'filters.search' => ['nullable', 'string', 'max:100'],
                'filters.team' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('organization_id', $organization->id)],
                'filters.position' => ['nullable', 'integer', Rule::exists('positions', 'id')->where('organization_id', $organization->id)],
                'filters.status' => ['nullable', Rule::in(['active', 'inactive'])],
                'columns' => ['present', 'array', 'list', 'max:5'],
                'columns.*' => ['required', 'distinct', Rule::in(EmployeeSavedView::COLUMNS)],
            ]);

            return $organization->employeeSavedViews()->updateOrCreate(
                ['name' => $data['name'], 'user_id' => $actor->id],
                ['filters' => $data['filters'], 'columns' => $data['columns']],
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Employee view saved.')]);

        return to_route('administration.employees.index', ['view' => $view->id]);
    }
}
