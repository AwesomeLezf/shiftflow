<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** @property list<int> $working_days */
#[Fillable(['name', 'slug', 'timezone', 'working_days', 'minutes_per_workday'])]
class Organization extends Model
{
    /** @return HasMany<EmployeeProfile, $this> */
    public function employeeProfiles(): HasMany
    {
        return $this->hasMany(EmployeeProfile::class);
    }

    /** @return HasMany<Position, $this> */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    /** @return HasMany<Location, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /** @return HasMany<ContractType, $this> */
    public function contractTypes(): HasMany
    {
        return $this->hasMany(ContractType::class);
    }

    /** @return HasMany<Team, $this> */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** @return HasMany<HolidayCalendar, $this> */
    public function holidayCalendars(): HasMany
    {
        return $this->hasMany(HolidayCalendar::class);
    }

    /** @return HasOne<HolidayCalendar, $this> */
    public function holidayCalendar(): HasOne
    {
        return $this->hasOne(HolidayCalendar::class)->oldestOfMany();
    }

    /** @return HasMany<LeaveType, $this> */
    public function leaveTypes(): HasMany
    {
        return $this->hasMany(LeaveType::class);
    }

    /** @return HasMany<LeavePolicy, $this> */
    public function leavePolicies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class);
    }

    /** @return HasMany<HrFieldCategory, $this> */
    public function hrFieldCategories(): HasMany
    {
        return $this->hasMany(HrFieldCategory::class);
    }

    /** @return HasMany<EmployeeSavedView, $this> */
    public function employeeSavedViews(): HasMany
    {
        return $this->hasMany(EmployeeSavedView::class);
    }

    protected function casts(): array
    {
        return [
            'working_days' => 'array',
            'minutes_per_workday' => 'integer',
            'setup_guide_finished_at' => 'datetime',
            'setup_settings_confirmed_at' => 'datetime',
        ];
    }
}
