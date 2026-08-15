<?php

namespace App\Console\Commands;

use App\Mail\EventNotificationMail;
use App\Models\Event;
use App\Models\EventNotification;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendEventReminders extends Command
{
    protected $signature = 'events:send-reminders';
    protected $description = 'Sends day-before and event-day reminders (email + in-app bell) to everyone subscribed to an event';

    public function handle(): int
    {
        $dayBeforeCount = $this->sendDayBeforeReminders();
        $eventDayCount  = $this->sendEventDayReminders();

        $this->info("Sent {$dayBeforeCount} day-before reminder(s) and {$eventDayCount} event-day reminder(s).");
        return self::SUCCESS;
    }

    // ── Day-before reminder ─────────────────────────────────────
    // Skips anyone who subscribed TODAY specifically — for them, today's
    // confirmation email already covers "you're set for tomorrow's
    // event", so a second email the same day would just feel redundant.
    // They still get the event-day reminder tomorrow, unaffected by
    // this skip — it only suppresses THIS one touchpoint for THIS one
    // subscription. Anyone who subscribed earlier (2+ days before the
    // event) is unaffected and gets this reminder normally.
    private function sendDayBeforeReminders(): int
    {
        $tomorrowStart = now()->addDay()->startOfDay();
        $tomorrowEnd   = now()->addDay()->endOfDay();

        $events = Event::where('is_active', true)
            ->where('is_archived', false)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('start_date', [$tomorrowStart, $tomorrowEnd])
            ->get();

        $sentCount = 0;

        foreach ($events as $event) {
            $pending = EventNotification::where('event_id', $event->id)
                ->whereNull('notified_at')
                ->whereDate('created_at', '!=', today())
                ->get();

            foreach ($pending as $subscription) {
                $user = User::find($subscription->tourist_id);
                if (!$user?->email) continue;

                Mail::to($user->email)->queue(new EventNotificationMail(
                    event:       $event,
                    touristName: $user->full_name ?? 'Traveler',
                    type:        'day_before',
                ));

                $this->createBellNotification(
                    $subscription->tourist_id,
                    $event,
                    "Tomorrow: {$event->name}",
                    "Don't forget — {$event->name} is happening tomorrow, {$event->start_date->format('F j')}."
                );

                $subscription->update(['notified_at' => now()]);
                $sentCount++;
            }
        }

        return $sentCount;
    }

    // ── Event-day reminder ───────────────────────────────────────
    // No same-day skip here on purpose — even someone who subscribed
    // minutes ago on the morning of the event still benefits from "it's
    // happening today" as a genuinely useful final nudge, unlike the
    // day-before case above.
    private function sendEventDayReminders(): int
    {
        $todayStart = now()->startOfDay();
        $todayEnd   = now()->endOfDay();

        $events = Event::where('is_active', true)
            ->where('is_archived', false)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('start_date', [$todayStart, $todayEnd])
            ->get();

        $sentCount = 0;

        foreach ($events as $event) {
            $pending = EventNotification::where('event_id', $event->id)
                ->whereNull('event_day_notified_at')
                ->get();

            foreach ($pending as $subscription) {
                $user = User::find($subscription->tourist_id);
                if (!$user?->email) continue;

                Mail::to($user->email)->queue(new EventNotificationMail(
                    event:       $event,
                    touristName: $user->full_name ?? 'Traveler',
                    type:        'event_day',
                ));

                $this->createBellNotification(
                    $subscription->tourist_id,
                    $event,
                    "Today: {$event->name}",
                    "{$event->name} is happening today! Look for the QR poster at the venue to check in."
                );

                $subscription->update(['event_day_notified_at' => now()]);
                $sentCount++;
            }
        }

        return $sentCount;
    }

    // ── In-app bell notification ────────────────────────────────
    // Schema confirmed directly against the real table (SHOW COLUMNS):
    // user_id, title, message, type, related_type, related_id, is_read,
    // read_at, expires_at, timestamps. id auto-generates via the
    // column's own DEFAULT (uuid()) — omitted here so MySQL applies it,
    // rather than generating a second UUID ourselves that would just be
    // redundant with what the column already does automatically.
    private function createBellNotification(string $userId, Event $event, string $title, string $message): void
    {
        DB::table('notifications')->insert([
            'user_id'      => $userId,
            'title'        => $title,
            'message'      => $message,
            'type'         => 'event_reminder',
            'related_type' => Event::class,
            'related_id'   => $event->id,
            'is_read'      => false,
            'read_at'      => null,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }
}