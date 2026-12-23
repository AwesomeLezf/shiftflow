<?php

namespace App\Http\Controllers\Administration;

use App\Http\Requests\DeleteSelectedRecords;
use App\Models\ContractType;
use App\Models\LeaveApprovalWorkflow;
use App\Models\LeavePolicyVersion;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Position;
use App\Support\OrganizationAdminWrite;
use DateTimeZone;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationSettingsController
{
    public function show(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/OrganizationSettings', [
            'organization' => $organization->only(['name', 'timezone']),
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $settings = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'timezone'],
        ]);
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($settings): void {
            $organization->fill($settings)->forceFill([
                'setup_settings_confirmed_at' => $organization->setup_settings_confirmed_at ?? Date::now(),
            ])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Organization settings saved.')]);

        return to_route('administration.settings.show');
    }

    public function catalog(Request $request, string $catalog): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/Catalog', [
            'catalog' => $catalog,
            'entries' => $this->entries($organization, $catalog)->orderBy('name')->get(),
            'timezones' => $catalog === 'locations' ? DateTimeZone::listIdentifiers() : [],
            'defaultTimezone' => $request->user()->employeeProfile->organization->timezone,
        ]);
    }

    public function storeEntry(Request $request, string $catalog): RedirectResponse
    {
        return $this->saveEntry($request, $catalog);
    }

    public function updateEntry(Request $request, string $catalog, int $entry): RedirectResponse
    {
        return $this->saveEntry($request, $catalog, $entry);
    }

    public function destroyEntry(Request $request, string $catalog, int $entry): RedirectResponse
    {
        $this->deleteEntries($request, $catalog, [$entry]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Entry deleted.')]);

        return to_route('administration.catalog.index', $catalog);
    }

    public function destroySelected(DeleteSelectedRecords $request, string $catalog): RedirectResponse
    {
        $this->deleteEntries($request, $catalog, $request->ids());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Selected entries deleted.')]);

        return to_route('administration.catalog.index', $catalog);
    }

    /** @param list<int> $ids */
    private function deleteEntries(Request $request, string $catalog, array $ids): void
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($catalog, $ids): void {
            $entries = $this->entries($organization, $catalog)->findOrFail($ids);
            $column = match ($catalog) {
                'positions' => 'position_id',
                'locations' => 'location_id',
                'contract-types' => 'contract_type_id',
                default => abort(404),
            };

            foreach ($entries as $entry) {
                if ($catalog === 'contract-types' && $organization->leaveTypes()
                    ->whereHas('eligibleContractTypes', fn ($query) => $query->whereKey($entry->id))->exists()) {
                    throw ValidationException::withMessages([
                        'deletion' => __('The contract type “:name” controls access to a leave type.', ['name' => $entry->getAttribute('name')]),
                    ]);
                }

                if ($organization->employeeProfiles()->where($column, $entry->id)->exists()
                    || ($catalog !== 'positions' && LeavePolicyVersion::query()->where($column, $entry->id)->exists())
                    || ($catalog === 'locations' && LeaveApprovalWorkflow::query()->where('location_id', $entry->id)->exists())) {
                    throw ValidationException::withMessages([
                        'deletion' => __('The entry “:name” is used by an employee profile, leave policy, or approval workflow.', ['name' => $entry->getAttribute('name')]),
                    ]);
                }

                $entry->delete();
            }
        });
    }

    private function saveEntry(Request $request, string $catalog, ?int $entryId = null): RedirectResponse
    {
        $actor = $request->user();
        $organization = $actor->employeeProfile->organization;

        DB::transaction(function () use ($request, $catalog, $entryId, $actor, $organization): void {
            $organization->newQuery()->lockForUpdate()->findOrFail($organization->getKey());
            $actor->unsetRelation('employeeProfile');
            abort_unless($actor->can('view-administration'), 403);

            $entries = $this->entries($organization, $catalog);
            $entry = $entryId === null ? $entries->make() : $entries->findOrFail($entryId);
            $name = Rule::unique($entry->getTable())->where('organization_id', $organization->getKey());

            $entry->fill($request->validate([
                'name' => ['required', 'string', 'max:255', $name->ignoreModel($entry)],
                ...($catalog === 'locations' ? [
                    'timezone' => ['required', 'timezone'],
                ] : []),
                ...($catalog === 'positions' ? [
                    'minimum_staffing' => ['sometimes', 'required', 'integer', 'between:0,2147483647'],
                ] : []),
            ]))->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Entry saved.')]);

        return to_route('administration.catalog.index', $catalog);
    }

    /** @return HasMany<Position, *>|HasMany<Location, *>|HasMany<ContractType, *> */
    private function entries(Organization $organization, string $catalog): HasMany
    {
        return match ($catalog) {
            'positions' => $organization->positions(),
            'locations' => $organization->locations(),
            'contract-types' => $organization->contractTypes(),
            default => abort(404),
        };
    }
}
