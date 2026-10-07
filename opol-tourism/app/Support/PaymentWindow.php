<?php

namespace App\Support;

use App\Models\BookingServiceStatus;
use App\Models\TourGuideBooking;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The payment window for service_only / custom bookings: once everyone has
 * approved (the booking is "ready to pay") the tourist has HOURS hours to pay,
 * then the booking is cancelled automatically.
 *
 * The clock is kept in tour_guide_bookings.payment_due_at. It starts the first
 * time the booking is seen ready, and is cleared again if the booking stops
 * being ready (a service was added, a guide changed...) so it restarts fresh
 * next time. Nothing here depends on hooking into the approval code.
 */
class PaymentWindow
{
    public const HOURS = 48;

    // Ready to pay: service_only 'approved', or custom 'accepted' with every
    // service approved.
    public static function isReady(TourGuideBooking $b): bool
    {
        if ($b->booking_type === 'service_only') {
            return $b->status === 'approved';
        }
        if ($b->booking_type === 'custom') {
            return $b->status === 'accepted'
                && BookingServiceStatus::where('booking_id', $b->id)
                    ->where('status', '!=', 'approved')
                    ->doesntExist();
        }
        return false;
    }

    // Brings payment_due_at in line with the booking's real state and returns
    // the deadline (null when there is none). Safe to call repeatedly.
    public static function sync(TourGuideBooking $b): ?Carbon
    {
        if (!in_array($b->booking_type, ['service_only', 'custom'], true)) return null;
        if (!in_array($b->status, ['pending', 'approved', 'accepted'], true)) return null;

        $due = $b->payment_due_at ? Carbon::parse($b->payment_due_at) : null;

        if (self::isReady($b)) {
            if (!$due) {
                $due = now()->addHours(self::HOURS);
                DB::table($b->getTable())->where('id', $b->id)->update(['payment_due_at' => $due]);
            }
            return $due;
        }

        if ($due) {
            DB::table($b->getTable())->where('id', $b->id)->update(['payment_due_at' => null]);
        }
        return null;
    }
}