<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('leave:accrue')->dailyAt('00:15')->timezone('UTC')->withoutOverlapping();
Schedule::command('leave:remind-approvers')->hourly()->withoutOverlapping();
