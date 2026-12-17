<?php

namespace App\Leave;

class LeaveAmount
{
    public const RULE = 'regex:/\A[0-9]{1,6}(?:\.[0-9]{1,2})?\z/';

    public static function hundredths(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
