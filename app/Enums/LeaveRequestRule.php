<?php

namespace App\Enums;

enum LeaveRequestRule: string
{
    case MinimumLength = 'minimum_length';
    case MaximumLength = 'maximum_length';
    case AdvanceNotice = 'advance_notice';
    case RetroactiveLimit = 'retroactive_limit';
    case HireDate = 'hire_date';
    case WeeklyLimit = 'weekly_limit';
    case RequireSubstitute = 'require_substitute';
    case SubstituteConflict = 'substitute_conflict';

    /** @return array{int, int}|null */
    public function bounds(): ?array
    {
        return match ($this) {
            self::MinimumLength, self::MaximumLength => [1, 3660],
            self::AdvanceNotice, self::RetroactiveLimit => [0, 3660],
            self::WeeklyLimit => [1, 7],
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::MinimumLength => __('Minimum request length (working days)'),
            self::MaximumLength => __('Maximum request length (working days)'),
            self::AdvanceNotice => __('Minimum advance notice (calendar days)'),
            self::RetroactiveLimit => __('Maximum backdating (calendar days)'),
            self::HireDate => __('Start on or after the hire date'),
            self::WeeklyLimit => __('Maximum leave per week (working days)'),
            self::RequireSubstitute => __('Require a substitute'),
            self::SubstituteConflict => __('Check substitute availability'),
        };
    }
}
