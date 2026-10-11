<?php

namespace App\Support;

use App\Models\PendingPayment;
use App\Models\TourGuideBooking;
use Carbon\Carbon;

// Daily booking limit: a tourist can create at most DAILY_MAX bookings of
// each type per day (package, custom, service_only — counted separately).
// The day runs midnight to midnight Manila time. Cancelled bookings still
// count, so cancelling and rebooking can't be used to get around the limit.
class BookingLimit
{
    public const DAILY_MAX = 10;

    private const LABELS = [
        'package'      => 'package',
        'custom'       => 'custom tour',
        'service_only' => 'service',
    ];

    // Returns an error message when the limit is reached, otherwise null.
    public static function exceeded(string $touristId, string $type): ?string
    {
        $tz    = config('app.timezone');
        $start = Carbon::now('Asia/Manila')->startOfDay()->setTimezone($tz);
        $end   = Carbon::now('Asia/Manila')->endOfDay()->setTimezone($tz);

        $count = TourGuideBooking::where('tourist_id', $touristId)
            ->where('booking_type', $type)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        // Package bookings only exist after payment, so payment links that
        // were started but not paid yet also count (confirmed ones already
        // became bookings above, so they are skipped to avoid counting twice).
        if ($type === 'package') {
            $count += PendingPayment::where('tourist_id', $touristId)
                ->where('kind', 'package')
                ->where('status', '!=', 'confirmed')
                ->whereBetween('created_at', [$start, $end])
                ->count();
        }

        if ($count >= self::DAILY_MAX) {
            $label = self::LABELS[$type] ?? $type;
            return 'You have reached the daily limit of ' . self::DAILY_MAX . ' ' . $label
                 . ' bookings. Please try again tomorrow.';
        }

        return null;
    }
}