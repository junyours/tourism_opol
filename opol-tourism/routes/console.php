<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sends a reminder email to everyone subscribed ("Notify Me") to an
// event starting the next day. 9am is arbitrary — change the time if
// you'd rather it go out earlier/later.
Schedule::command('events:send-reminders')->dailyAt('09:00');