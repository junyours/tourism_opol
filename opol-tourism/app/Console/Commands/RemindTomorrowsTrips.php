<?php

namespace App\Console\Commands;

use App\Models\BookingServiceStatus;
use App\Models\Service;
use App\Models\TourGuideBooking;
use App\Support\Notify;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RemindTomorrowsTrips extends Command
{
    protected $signature = 'bookings:remind-tomorrow';

    protected $description = 'Reminds the tourist, the guide and the providers the day before a PAID booking starts (once each).';

    public function handle(): int
    {
        $tomorrow = Carbon::tomorrow()->toDateString();

        $bookings = TourGuideBooking::where('status', 'paid')
            ->where('is_archived', false)
            ->whereDate('booking_date', $tomorrow)
            ->get();

        $sent = 0;

        foreach ($bookings as $b) {
            try {
                $when = Notify::when($b);

                // Tourist
                $sent += $this->once($b->tourist_id, $b->id, '🧳 Your trip is tomorrow',
                    "Your booking starts tomorrow ({$when}). Check your booking for the time and meeting point.");

                // Guide (custom tours and packages)
                if ($b->tour_guide_id) {
                    $sent += $this->once($b->tour_guide_id, $b->id, '🗓️ Tour tomorrow',
                        "You have a paid tour starting tomorrow ({$when}). Check the booking for the details.");
                }

                // Providers with an approved service on this booking
                $rows = BookingServiceStatus::where('booking_id', $b->id)->where('status', 'approved')->get();
                if ($rows->isNotEmpty()) {
                    $services = Service::whereIn('id', $rows->pluck('service_id'))->get();
                    foreach ($services->groupBy('provider_id') as $providerId => $list) {
                        if (!$providerId) continue;
                        $sent += $this->once($providerId, $b->id, '🗓️ Booking tomorrow',
                            $list->pluck('name')->implode(', ') . " is booked for tomorrow ({$when}).");
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("remind-tomorrow failed for {$b->id}: " . $e->getMessage());
            }
        }

        $this->info("Sent {$sent} reminder(s).");
        return self::SUCCESS;
    }

    // One reminder per person per booking, ever.
    private function once(?string $userId, string $bookingId, string $title, string $message): int
    {
        if (!$userId) return 0;
        $exists = DB::table('notifications')
            ->where('user_id', $userId)->where('related_id', $bookingId)->where('title', $title)->exists();
        if ($exists) return 0;
        Notify::to($userId, $title, $message, $bookingId);
        return 1;
    }
}