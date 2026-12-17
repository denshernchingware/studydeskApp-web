<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('telegram:send-reminders')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(2);

Schedule::command('telegram:send-daily-task-schedules')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(2);

Schedule::command('study:publish-reports')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(2);

Schedule::command('study:publish-reports --catch-up')
    ->hourly()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(15);

Schedule::command('youtube:sync')
    ->hourly()
    ->withoutOverlapping(15);

Schedule::command('youtube:remind')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping(2);
