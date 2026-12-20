<?php

namespace App\Models;

use App\Enums\EmployeeRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property EmployeeRole $role
 * @property bool $is_active
 */
#[Fillable(['organization_id', 'role', 'is_active', 'position_id', 'location_id', 'holiday_calendar_id', 'contract_type_id', 'hired_on', 'work_percentage', 'work_phone', 'birthday_month_day'])]
class EmployeeProfile extends Model
{
    protected $hidden = ['work_email'];

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<ContractType, $this> */
    public function contractType(): BelongsTo
    {
        return $this->belongsTo(ContractType::class);
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->withPivot('is_manager');
    }

    /** @return HasMany<LeaveRequest, $this> */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /** @return HasMany<LeaveBalance, $this> */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function holidayCalendarId(): ?int
    {
        return $this->holiday_calendar_id ?? $this->location->holiday_calendar_id ?? null;
    }

    /** @return HasMany<EmployeeProfile, Organization> */
    public function substituteCandidates(): HasMany
    {
        return $this->organization->employeeProfiles()->where('is_active', true)->whereKeyNot($this->id)
            ->whereHas('teams', fn (Builder $teams) => $teams->where('teams.organization_id', $this->organization_id)
                ->whereHas('members', fn (Builder $members) => $members->whereKey($this->id)));
    }

    public function leaveTimezone(): string
    {
        return $this->location->timezone ?? $this->organization->timezone;
    }

    public function isOnlyActiveAdministrator(): bool
    {
        return $this->role === EmployeeRole::Administrator && $this->is_active
            && ! $this->organization->employeeProfiles()->whereKeyNot($this->getKey())
                ->where('role', EmployeeRole::Administrator)->where('is_active', true)->exists();
    }

    protected function casts(): array
    {
        return [
            'role' => EmployeeRole::class,
            'is_active' => 'boolean',
            'work_percentage' => 'integer',
        ];
    }
}
