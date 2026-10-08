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

// Closes unpaid payment attempts after 24 hours (and closes the PayMongo
// link so it can't be paid later), creates the booking for any that turn out
// to be paid, and deletes finished rows after 7 days.
Schedule::command('payments:prune-pending')->hourly();

// Auto-cancels service bookings and auto-rejects custom tours that the
// provider or guide left unanswered for 12 hours.
Schedule::command('bookings:auto-cancel-pending')->hourly();

// Starts the 48-hour payment clock on approved service-only / custom bookings
// and cancels the ones the tourist did not pay in time.
Schedule::command('bookings:auto-cancel-unpaid')->everyTenMinutes();

// Tells the tourist when a service or guide on their unpaid booking is no
// longer available (one notification per item).
Schedule::command('bookings:notify-unavailable')->everyFiveMinutes();

// The day before a PAID booking starts: reminds the tourist, the guide and the
// providers (once each).
Schedule::command('bookings:remind-tomorrow')->dailyAt('08:00');

// Warns a provider / guide once when a request has about 3 hours left before the
// 12-hour auto-cancel / auto-reject.
Schedule::command('bookings:warn-pending')->everyTenMinutes();