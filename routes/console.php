<?php

use Illuminate\Support\Facades\Schedule;

// Aggregate the last closed days for every active merchant, at 00:30 UTC.
Schedule::command('usage:aggregate')
    ->dailyAt('00:30')
    ->timezone('UTC')
    ->withoutOverlapping();

// Release unit holds left pending by an interrupted URL validation request.
Schedule::command('units:release-stale')
    ->everyFiveMinutes()
    ->withoutOverlapping();
