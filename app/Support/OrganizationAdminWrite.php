<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

class OrganizationAdminWrite
{
    /**
     * @template TResult
     *
     * @param  Closure(Organization): TResult  $write
     * @return TResult
     */
    public static function run(User $actor, Closure $write): mixed
    {
        return DB::transaction(function () use ($actor, $write) {
            $organization = Organization::query()->lockForUpdate()->findOrFail($actor->employeeProfile->organization_id);
            $actor->unsetRelation('employeeProfile');
            abort_unless($actor->can('view-administration'), 403);

            return $write($organization);
        });
    }
}
