<?php

namespace App\Enums;

enum LeaveBalanceEntryKind: string
{
    case Accrual = 'accrual';
    case CarryoverIn = 'carryover_in';
    case CarryoverOut = 'carryover_out';
    case Adjustment = 'adjustment';
}
