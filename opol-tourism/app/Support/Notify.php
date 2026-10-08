<?php

namespace App\Support;

use App\Models\BookingServiceStatus;
use App\Models\Service;
use App\Models\TourGuideBooking;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Small helper for the in-app notification bell (the `notifications` table).
 * Every method is wrapped so a notification problem can NEVER break the
 * action that triggered it (cancelling, paying, resolving...).
 */
class Notify
{
    public static function to(?string $userId, string $title, string $message, ?string $relatedId = null, string $relatedType = 'booking', string $type = 'booking'): void
    {
        if (!$userId) return;
        try {
            DB::table('notifications')->insert([
                'id'           => (string) Str::uuid(),
                'user_id'      => $userId,
                'type'         => $type,
                'title'        => $title,
                'message'      => $message,
                'related_type' => $relatedType,
                'related_id'   => $relatedId,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Notify failed: ' . $e->getMessage());
        }
    }

    // "Dec 15, 2026" or "Dec 15 – Dec 17, 2026"
    public static function when(TourGuideBooking $b): string
    {
        $start = Carbon::parse($b->booking_date);
        $end   = Carbon::parse($b->end_date ?? $b->booking_date);
        return $start->eq($end)
            ? $start->format('M d, Y')
            : $start->format('M d') . ' – ' . $end->format('M d, Y');
    }

    // Tells the tour guide a custom tour they were asked to do (or had
    // accepted) is no longer happening.
    public static function guideCancelled(TourGuideBooking $b, string $reason = 'The tourist cancelled it.'): void
    {
        if ($b->booking_type !== 'custom' || !$b->tour_guide_id) return;
        if (!in_array($b->guide_status ?? '', ['pending', 'accepted'], true)) return;

        self::to(
            $b->tour_guide_id,
            '❌ Tour cancelled',
            'The custom tour on ' . self::when($b) . ' was cancelled. Reason: ' . $reason . ' Your dates are free.',
            $b->id
        );
    }

    // Tells each provider on a booking (once per provider) that it was
    // cancelled. Skips providers who already rejected their part. Call BEFORE
    // the per-service rows are deleted.
    public static function providersCancelled(TourGuideBooking $b, string $reason = 'The tourist cancelled it.'): void
    {
        try {
            $rows = BookingServiceStatus::where('booking_id', $b->id)
                ->whereIn('status', ['pending', 'approved'])
                ->get();
            if ($rows->isEmpty()) return;

            $services = Service::whereIn('id', $rows->pluck('service_id'))->get()->keyBy('id');
            $byProvider = [];
            foreach ($rows as $row) {
                $s = $services->get($row->service_id);
                if ($s && $s->provider_id) $byProvider[$s->provider_id][] = $s->name;
            }
            foreach ($byProvider as $providerId => $names) {
                self::to(
                    $providerId,
                    '❌ Booking cancelled',
                    'The booking for ' . implode(', ', array_unique($names)) . ' (' . self::when($b) . ') was cancelled. Reason: ' . $reason,
                    $b->id
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Notify::providersCancelled failed: ' . $e->getMessage());
        }
    }

    // Tells ONE provider the tourist took their service out of the booking.
    public static function providerServiceRemoved(TourGuideBooking $b, string $serviceId): void
    {
        try {
            $s = Service::find($serviceId);
            if (!$s || !$s->provider_id) return;
            self::to(
                $s->provider_id,
                'ℹ️ Service removed',
                'The tourist removed ' . $s->name . ' from their booking (' . self::when($b) . ').',
                $b->id
            );
        } catch (\Throwable $e) {
            Log::warning('Notify::providerServiceRemoved failed: ' . $e->getMessage());
        }
    }

    // Tells every provider on a new service-only booking that a request is waiting.
    public static function providersNewRequest(TourGuideBooking $b): void
    {
        try {
            $rows = BookingServiceStatus::where('booking_id', $b->id)->get();
            $services = Service::whereIn('id', $rows->pluck('service_id'))->get();
            foreach ($services->groupBy('provider_id') as $providerId => $list) {
                if (!$providerId) continue;
                self::to(
                    $providerId,
                    '🔔 New Booking Request!',
                    $list->pluck('name')->implode(', ') . ' was requested for ' . self::when($b) . '. Please approve or reject it within 12 hours.',
                    $b->id
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Notify::providersNewRequest failed: ' . $e->getMessage());
        }
    }
}