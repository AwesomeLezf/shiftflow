<?php

namespace App\Enums;

enum LeaveBalanceMode: string
{
    case Own = 'own';
    case Shared = 'shared';
    case Unlimited = 'unlimited';
}
