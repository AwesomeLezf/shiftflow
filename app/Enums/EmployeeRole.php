<?php

namespace App\Enums;

enum EmployeeRole: string
{
    case Employee = 'employee';
    case TeamManager = 'team_manager';
    case Administrator = 'administrator';
}
