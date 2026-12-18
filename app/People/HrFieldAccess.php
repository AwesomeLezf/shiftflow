<?php

namespace App\People;

use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\HrField;
use Illuminate\Database\Eloquent\Builder;

class HrFieldAccess
{
    /** @return list<string> */
    public function contexts(EmployeeProfile $viewer, EmployeeProfile $subject): array
    {
        if (! $viewer->is_active || $viewer->organization_id !== $subject->organization_id) {
            return [];
        }

        $contexts = $viewer->is($subject) ? ['employee'] : [];
        if ($viewer->role === EmployeeRole::Administrator) {
            $contexts[] = 'administrator';
        }
        if ($viewer->role === EmployeeRole::TeamManager && $subject->is_active
            && $viewer->teams()->where('teams.organization_id', $viewer->organization_id)->wherePivot('is_manager', true)
                ->whereHas('members', fn (Builder $members) => $members->whereKey($subject->id))->exists()) {
            $contexts[] = 'team_manager';
        }

        return $contexts;
    }

    /** @param list<string> $contexts */
    public function permission(HrField $field, array $contexts): string
    {
        $permission = 'hidden';
        foreach ($contexts as $context) {
            $access = $field->permissions[$context] ?? 'hidden';
            if ($access === 'edit') {
                return 'edit';
            }
            if ($access === 'read') {
                $permission = 'read';
            }
        }

        return $permission;
    }
}
