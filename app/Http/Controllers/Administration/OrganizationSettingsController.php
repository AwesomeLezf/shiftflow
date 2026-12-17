<?php

namespace App\Http\Controllers\Administration;

use App\Models\ContractType;
use App\Models\Location;
use App\Models\Position;
use DateTimeZone;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
        $organization = $request->user()->employeeProfile->organization;
        $organization->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'timezone'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Organization settings saved.')]);

        return to_route('administration.settings.show');
    }

    public function catalog(Request $request, string $catalog): Response
    {
        return Inertia::render('administration/Catalog', [
            'catalog' => $catalog,
            'entries' => $this->entries($request, $catalog)->orderBy('name')->get(),
            'timezones' => $catalog === 'locations' ? DateTimeZone::listIdentifiers() : [],
            'holidayCalendars' => $catalog === 'locations' ? $request->user()->employeeProfile->organization
                ->holidayCalendars()->orderBy('name')->get(['id', 'name']) : [],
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

    private function saveEntry(Request $request, string $catalog, ?int $entryId = null): RedirectResponse
    {
        $actor = $request->user();
        $organization = $actor->employeeProfile->organization;

        DB::transaction(function () use ($request, $catalog, $entryId, $actor, $organization): void {
            $organization->newQuery()->lockForUpdate()->findOrFail($organization->getKey());
            $actor->unsetRelation('employeeProfile');
            abort_unless($actor->can('view-administration'), 403);

            $entries = $this->entries($request, $catalog);
            $entry = $entryId === null ? $entries->make() : $entries->findOrFail($entryId);
            $name = Rule::unique($entry->getTable())->where('organization_id', $organization->getKey());

            $entry->fill($request->validate([
                'name' => ['required', 'string', 'max:255', $name->ignoreModel($entry)],
                ...($catalog === 'locations' ? [
                    'timezone' => ['required', 'timezone'],
                    'holiday_calendar_id' => ['nullable', 'integer', Rule::exists('holiday_calendars', 'id')
                        ->where('organization_id', $organization->id)],
                ] : []),
            ]))->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Entry saved.')]);

        return to_route('administration.catalog.index', $catalog);
    }

    /** @return HasMany<Position, *>|HasMany<Location, *>|HasMany<ContractType, *> */
    private function entries(Request $request, string $catalog): HasMany
    {
        $organization = $request->user()->employeeProfile->organization;

        return match ($catalog) {
            'positions' => $organization->positions(),
            'locations' => $organization->locations(),
            'contract-types' => $organization->contractTypes(),
            default => abort(404),
        };
    }
}
