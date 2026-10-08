<?php

namespace App\Support;

use App\Models\BookingServiceStatus;
use App\Models\Service;
use App\Models\TourGuideBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tells tourists RIGHT AWAY when a service on their unpaid booking stops being
 * available (switched off, archived, deleted, or sent back for approval).
 * Same title and wording as the bookings:notify-unavailable job, so the job
 * (the safety net) never sends a second copy.
 */
class UnavailableNotifier
{
    public static function forService(string $serviceId): int
    {
        $sent = 0;

        try {
            $name = Service::find($serviceId)?->name ?? 'A service';

            $viaRows = BookingServiceStatus::where('service_id', $serviceId)->pluck('booking_id')->all();

            $bookings = TourGuideBooking::whereIn('booking_type', ['service_only', 'custom'])
                ->whereIn('status', ['pending', 'approved', 'accepted'])
                ->where('is_archived', false)
                ->get()
                ->filter(fn($b) => in_array($b->id, $viaRows, true)
                    || in_array($serviceId, (array) ($b->services ?? []), true));

            foreach ($bookings as $booking) {
                $already = DB::table('notifications')
                    ->where('user_id', $booking->tourist_id)
                    ->where('related_id', $booking->id)
                    ->where('title', '⚠️ Action needed')
                    ->where('message', 'like', '%' . $name . '%')
                    ->exists();
                if ($already) continue;

                Notify::to(
                    $booking->tourist_id,
                    '⚠️ Action needed',
                    "{$name} is no longer available for your booking (" . Notify::when($booking) . '). Open your booking to remove it or cancel the booking.',
                    $booking->id
                );
                $sent++;
            }
        } catch (\Throwable $e) {
            Log::warning('UnavailableNotifier failed: ' . $e->getMessage());
        }

        return $sent;
    }
}