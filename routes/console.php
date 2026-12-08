<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Illuminate\Support\Facades\Schedule::command('sst:alertas')->dailyAt('07:00');
Illuminate\Support\Facades\Schedule::command('sst:recordatorios')->everyMinute();
Illuminate\Support\Facades\Schedule::command('sst:indicadores')->monthlyOn(1, '06:00');
