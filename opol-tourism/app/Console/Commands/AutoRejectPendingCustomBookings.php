<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\CustomBookingController;
use App\Models\BookingServiceStatus;
use App\Models\Service;
use App\Models\TourGuideBooking;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AutoRejectPendingCustomBookings extends Command
{
    protected $signature = 'bookings:auto-reject-custom';

    protected $description = "Auto-REJECTS the parts of a custom tour that haven't answered within 12 hours: the tour guide's part, and each provider's service. Only that PART is rejected — the tour itself goes to Rejected only when every part is rejected, otherwise it stays Pending so the tourist can fix the rejected parts. No payment exists at this stage, so nothing is refunded.";

    public function handle(): int
    {
        $cutoff   = now()->subHours(12);
        $custom   = new CustomBookingController();
        $guides   = 0;
        $services = 0;
        $touched  = [];

        // 1) The GUIDE's part: still pending after 12 hours. The clock runs
        //    from guide_requested_at (restarted on every resubmit / guide
        //    change), falling back to created_at.
        $staleGuide = TourGuideBooking::where('booking_type', 'custom')
            ->where('status', 'pending')
            ->where('guide_status', 'pending')
            ->where('is_archived', false)
            ->whereRaw('COALESCE(guide_requested_at, created_at) <= ?', [$cutoff])
            ->get();

        foreach ($staleGuide as $booking) {
            $custom->setGuideStatus(
                $booking,
                'rejected',
                'Auto-rejected: your tour guide did not respond within 12 hours. You can choose another guide.'
            );
            $touched[$booking->id] = true;

            $this->notifyTourist(
                $booking->tourist_id,
                $booking->id,
                '⏰ Guide did not respond',
                'Your tour guide did not respond within 12 hours, so the guide part was rejected. Open your booking to choose another guide — your itinerary and services are kept.'
            );
            $guides++;
        }

        // 2) Each PROVIDER's service: pending on a tour that is still being
        //    decided. updated_at is when that service was last (re)submitted —
        //    bumped on every resubmit and whenever the tour goes back to
        //    pending — so the clock restarts fairly.
        $staleRows = BookingServiceStatus::where('status', 'pending')
            ->where('updated_at', '<=', $cutoff)
            ->whereIn('booking_id',
                TourGuideBooking::where('booking_type', 'custom')
                    ->whereIn('status', ['pending', 'accepted'])
                    ->where('is_archived', false)
                    ->select('id')
            )
            ->get();

        foreach ($staleRows as $row) {
            BookingServiceStatus::where('id', $row->id)->update([
                'status'           => 'rejected',
                'rejection_reason' => 'Auto-rejected: the provider did not respond within 12 hours.',
                'was_resubmitted'  => false,
            ]);
            $touched[$row->booking_id] = true;

            $booking = TourGuideBooking::find($row->booking_id);
            $name    = Service::find($row->service_id)?->name ?? 'A service';
            if ($booking) {
                $this->notifyTourist(
                    $booking->tourist_id,
                    $booking->id,
                    '⏰ Service not answered',
                    "{$name} was rejected because its provider did not respond within 12 hours. Open your booking to edit and resubmit it, choose a different service, or remove it."
                );
            }
            $services++;
        }

        // 3) Rejecting parts can leave a tour with EVERY part rejected — that
        //    is the only case where the tour itself becomes Rejected. Anything
        //    else stays Pending.
        foreach (array_keys($touched) as $bookingId) {
            if ($b = TourGuideBooking::find($bookingId)) {
                $custom->syncCustomStatus($b);
            }
        }

        $this->info("Auto-rejected {$guides} guide part(s) and {$services} service(s) that did not respond within 12 hours.");
        return self::SUCCESS;
    }

    private function notifyTourist(?string $userId, string $bookingId, string $title, string $message): void
    {
        if (!$userId) return;
        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $userId,
            'type'         => 'booking',
            'title'        => $title,
            'message'      => $message,
            'related_type' => 'booking',
            'related_id'   => $bookingId,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }
}