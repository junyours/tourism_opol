<?php

namespace App\Console\Commands;

use App\Models\TourGuideBooking;
use App\Services\PayMongoService;
use App\Support\Notify;
use App\Support\PaymentWindow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AutoCancelUnpaidBookings extends Command
{
    protected $signature = 'bookings:auto-cancel-unpaid';

    protected $description = 'Starts the 48-hour payment clock on service_only / custom bookings that are ready to pay, and cancels the ones not paid in time.';

    public function handle(): int
    {
        $bookings = TourGuideBooking::whereIn('booking_type', ['service_only', 'custom'])
            ->whereIn('status', ['approved', 'accepted'])
            ->where('is_archived', false)
            ->get();

        $cancelled = 0;

        foreach ($bookings as $booking) {
            // Starts the clock for newly-ready bookings, clears it for ones that
            // stopped being ready.
            $due = PaymentWindow::sync($booking);
            if (!$due) continue;

            if ($due->isFuture()) {
                $this->remindIfDue($booking, $due);
                continue;
            }

            // A payment may be in flight: never cancel a booking that was paid.
            if ($booking->paymongo_link_id) {
                try {
                    $paymongo = new PayMongoService();
                    if ($paymongo->getLinkStatus($booking->paymongo_link_id) === 'paid') {
                        continue;   // the webhook / app check will mark it paid
                    }
                    $paymongo->expireCheckoutSession($booking->paymongo_link_id);
                } catch (\Throwable $e) {
                    Log::warning("auto-cancel-unpaid: PayMongo check failed for {$booking->id}: " . $e->getMessage());
                    continue;   // try again next run rather than risk cancelling a paid booking
                }
            }

            DB::table($booking->getTable())->where('id', $booking->id)->update([
                'status'           => 'cancelled',
                'rejection_reason' => 'Auto-cancelled: not paid within ' . PaymentWindow::HOURS . ' hours of approval.',
                'payment_due_at'   => null,
                'updated_at'       => now(),
            ]);

            // The guide (custom tours) and the providers are told too.
            Notify::guideCancelled($booking, 'The tourist did not pay within ' . PaymentWindow::HOURS . ' hours of approval.');
            Notify::providersCancelled($booking, 'The tourist did not pay within ' . PaymentWindow::HOURS . ' hours of approval.');

            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $booking->tourist_id,
                'type'         => 'booking',
                'title'        => '⏰ Booking Auto-Cancelled',
                'message'      => 'Your booking was cancelled because it was not paid within ' . PaymentWindow::HOURS . ' hours of approval. You have not been charged. You can book again anytime.',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);

            $cancelled++;
        }

        $this->info("Auto-cancelled {$cancelled} unpaid booking(s).");
        return self::SUCCESS;
    }

    // One reminder per booking, once 12 hours or less are left to pay.
    private function remindIfDue(TourGuideBooking $booking, $due): void
    {
        if (now()->diffInHours($due, false) > 12) return;

        $already = DB::table('notifications')
            ->where('user_id', $booking->tourist_id)
            ->where('related_id', $booking->id)
            ->where('title', '⏳ Payment reminder')
            ->exists();
        if ($already) return;

        $hours = max(1, (int) ceil(now()->diffInMinutes($due, false) / 60));
        Notify::to(
            $booking->tourist_id,
            '⏳ Payment reminder',
            "Your booking will be cancelled in about {$hours} hour(s) if it isn't paid. Tap to pay your 20% downpayment.",
            $booking->id
        );
    }
}