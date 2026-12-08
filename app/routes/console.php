<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// In-process on purpose: shared hosting often disables proc_open, which Schedule::command needs.
Schedule::call(fn () => Artisan::call('versand:abarbeiten'))
    ->name('versand:abarbeiten')
    ->everyMinute()
    ->withoutOverlapping(10);

Schedule::call(fn () => Artisan::call('datenschutz:aufraeumen'))
    ->name('datenschutz:aufraeumen')
    ->daily();
