<?php

use App\Services\Alerts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('alerts:send', function (Alerts $alerts) {
    $this->info("{$alerts->send()} new alerts");
})->purpose('Alert on lines behind target and material shortages');

Schedule::command('alerts:send')->everyFifteenMinutes()->withoutOverlapping();
