<?php

namespace App\Console\Commands;

use App\Models\TourGuideBooking;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AutoCancelPendingServiceBookings extends Command
{
    protected $signature = 'bookings:auto-cancel-pending';

    protected $description = 'Auto-cancels service_only bookings still pending provider approval after 12 hours. No payment has been made at this stage (payment only happens after approval), so no refund is needed — this is purely a status change plus a tourist notification.';

    public function handle(): int
    {
        // Custom tours have their own 12-hour rule (they're REJECTED, not
        // cancelled, so the tourist can fix the unanswered part) — run it
        // from here so a single scheduler entry covers both.
        $this->call('bookings:auto-reject-custom');

        $cutoff = now()->subHours(12);

        // Scoped to service_only + status='pending' only — per confirmed
        // scope, package/custom bookings (which wait on a tour guide, not
        // a provider) are NOT affected by this command.
        $stale = TourGuideBooking::where('booking_type', 'service_only')
            ->where('status', 'pending')
            ->where('is_archived', false)
            ->where('created_at', '<=', $cutoff)
            ->get();

        if ($stale->isEmpty()) {
            $this->info('No stale pending service_only bookings found.');
            return self::SUCCESS;
        }

        foreach ($stale as $booking) {
            // FIX: 'cancelled' is a real, already-established status
            // value in this system — confirmed from
            // ServiceOnlyBookingController::cancel(), which explicitly
            // documents it as distinct from 'rejected' (a provider's
            // decision) since a cancellation is someone giving up on
            // the booking, not an active decision by the other party.
            // An earlier version of this command reused 'rejected'
            // before that method was found; this now matches the
            // real, correct value.
            $booking->update([
                'status'           => 'cancelled',
                'rejection_reason' => 'Auto-cancelled: the provider did not respond within 12 hours.',
            ]);

            // FIX: originally deleted BookingServiceStatus rows here to
            // match ServiceOnlyBookingController::cancel()'s exact
            // behavior — but the provider screen's entire price/service
            // breakdown (my_service_statuses) is built FROM those same
            // rows. Deleting them left the provider looking at a
            // cancelled booking with no prices or service details at
            // all. status='cancelled' on the booking itself already
            // makes clear it's over; there's no need to also wipe the
            // historical per-service record providers and admins still
            // need to see.

            // FIX (confirmed against the actual live database via a
            // real SQL dump, not just a migration file — an earlier
            // "fix" based on a migration file was wrong, because that
            // migration was apparently never run against this
            // database): the real, live notifications table has
            // related_type/related_id as their own direct columns —
            // there is no 'data' JSON column at all.
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $booking->tourist_id,
                'type'         => 'booking',
                'title'        => '⏰ Booking Auto-Cancelled',
                'message'      => 'Your service booking was automatically cancelled because the provider did not respond within 12 hours. No payment was taken.',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        $this->info("Auto-cancelled {$stale->count()} stale pending service_only booking(s).");
        return self::SUCCESS;
    }
}