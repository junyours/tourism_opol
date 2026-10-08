<?php

namespace App\Console\Commands;

use App\Models\TourGuideBooking;
use App\Support\BookingBlockers;
use App\Support\Notify;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotifyUnavailableBookings extends Command
{
    protected $signature = 'bookings:notify-unavailable';

    protected $description = 'Tells the tourist when a service or guide on their unpaid booking is no longer available (one notification per item).';

    public function handle(): int
    {
        $bookings = TourGuideBooking::whereIn('booking_type', ['service_only', 'custom'])
            ->whereIn('status', ['pending', 'approved', 'accepted'])
            ->where('is_archived', false)
            ->get();

        $sent = 0;

        foreach ($bookings as $booking) {
            try {
                $items = BookingBlockers::forBooking($booking);
            } catch (\Throwable $e) {
                Log::warning("notify-unavailable: check failed for {$booking->id}: " . $e->getMessage());
                continue;
            }

            foreach ($items as $item) {
                $name = $item['name'] ?? 'An item';
                $kind = $item['kind'] === 'guide' ? 'guide' : 'service';

                // One notification per booking per item, ever.
                $already = DB::table('notifications')
                    ->where('user_id', $booking->tourist_id)
                    ->where('related_id', $booking->id)
                    ->where('title', '⚠️ Action needed')
                    ->where('message', 'like', '%' . $name . '%')
                    ->exists();
                if ($already) continue;

                $fix = $kind === 'guide'
                    ? 'Open your booking to choose another guide or cancel it.'
                    : 'Open your booking to remove it or cancel the booking.';

                Notify::to(
                    $booking->tourist_id,
                    '⚠️ Action needed',
                    "{$name} is no longer available for your booking (" . Notify::when($booking) . "). {$fix}",
                    $booking->id
                );
                $sent++;
            }
        }

        $this->info("Sent {$sent} unavailable notification(s).");
        return self::SUCCESS;
    }
}