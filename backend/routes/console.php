<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:mark-absent')->everyMinute();
Schedule::command('attendance:auto-close-gate-entries')->everyMinute();
Schedule::command('attendance:weekly-summary')->weeklyOn(0, '18:00');
