<?php

namespace App\Support;

use App\Models\Availability;
use App\Models\BookingServiceStatus;
use App\Models\Service;
use App\Models\ServiceAvailability;
use App\Models\TourGuideBooking;
use App\Models\User;
use Carbon\Carbon;

/**
 * Finds the parts of a not-yet-paid service_only / custom booking that can no
 * longer be honoured: a service that was archived, switched off, un-approved or
 * blocked on its booked date, or a guide who has since been taken by someone
 * else. Used by the booking list/detail so the tourist sees it BEFORE tapping
 * Pay. (The payment endpoints run their own copy of these checks too.)
 *
 * Each item: ['kind' => 'service'|'guide', 'id' => string, 'name' => string,
 *             'reason' => string]
 */
class BookingBlockers
{
    public static function forBooking(TourGuideBooking $b): array
    {
        if (!in_array($b->booking_type, ['service_only', 'custom'], true)) return [];
        if (!in_array($b->status, ['pending', 'approved', 'accepted'], true)) return [];

        $items = [];

        if ($b->booking_type === 'service_only') {
            foreach (self::serviceOnly($b) as $i) $items[] = $i;
        } else {
            foreach (self::customServices($b) as $i) $items[] = $i;
            if (($b->guide_status ?? '') === 'accepted' && $b->tour_guide_id) {
                $g = self::guideItem($b);
                if ($g) $items[] = $g;
            }
        }

        return $items;
    }

    // The guide part only (custom tour) — null when still free.
    public static function guideItem(TourGuideBooking $b): ?array
    {
        $guide = User::find($b->tour_guide_id);
        $name  = $guide?->full_name ?? 'Your guide';

        if (!$guide || !$guide->is_active || ($guide->is_archived ?? false)) {
            return ['kind' => 'guide', 'id' => (string) $b->tour_guide_id, 'name' => $name,
                    'reason' => "$name is no longer available."];
        }

        $taken = [];
        $d   = Carbon::parse($b->booking_date)->startOfDay();
        $end = Carbon::parse($b->end_date ?? $b->booking_date)->startOfDay();
        for (; $d->lte($end); $d->addDay()) {
            if (!Availability::isAvailable($b->tour_guide_id, $d->toDateString())) {
                $taken[] = $d->toDateString();
            }
        }
        if (!empty($taken)) {
            return ['kind' => 'guide', 'id' => (string) $b->tour_guide_id, 'name' => $name,
                    'reason' => "$name is no longer available on " . implode(', ', $taken) . '.'];
        }
        return null;
    }

    private static function period(Service $s, ?string $time): ?string
    {
        $isTransport = $s->base_fare !== null || $s->price_per_km !== null;
        if (!$isTransport || !$time) return null;
        return substr($time, 0, 2) < '12' ? 'morning' : 'afternoon';
    }

    private static function service(string $id, ?Service $s): array
    {
        return ['kind' => 'service', 'id' => $id, 'name' => $s?->name ?? 'A service'];
    }

    private static function serviceOnly(TourGuideBooking $b): array
    {
        $out = [];
        $ids = $b->services ?? [];
        $services = Service::whereIn('id', $ids)->get()->keyBy('id');

        foreach ($ids as $sid) {
            $s = $services->get($sid);
            if (!$s || !$s->is_active || $s->status !== 'approved' || $s->is_archived) {
                $out[] = self::service($sid, $s) + ['reason' => ($s?->name ?? 'A service') . ' is no longer available.'];
                continue;
            }

            if ((int) $s->category_id === 23 && $b->end_date) {
                $n = Carbon::parse($b->booking_date)->startOfDay();
                $e = Carbon::parse($b->end_date)->startOfDay();
                for (; $n->lt($e); $n->addDay()) {
                    if (!ServiceAvailability::isAvailable($s->id, $n->toDateString())) {
                        $out[] = self::service($sid, $s) + ['reason' => "{$s->name} is no longer available on {$n->toDateString()}."];
                        break;
                    }
                }
                continue;
            }

            $date = Carbon::parse($b->transport_date ?? $b->booking_date)->toDateString();
            if (!ServiceAvailability::isAvailable($s->id, $date, self::period($s, $b->start_time))) {
                $out[] = self::service($sid, $s) + ['reason' => "{$s->name} is no longer available on {$date}."];
            }
        }
        return $out;
    }

    private static function customServices(TourGuideBooking $b): array
    {
        $out  = [];
        $rows = BookingServiceStatus::where('booking_id', $b->id)->get();

        foreach ($rows as $row) {
            $s = Service::find($row->service_id);
            if (!$s || !$s->is_active || $s->status !== 'approved' || $s->is_archived) {
                $out[] = self::service($row->service_id, $s) + ['reason' => ($s?->name ?? 'A service') . ' is no longer available.'];
                continue;
            }

            if ($row->service_check_in && $row->service_check_out) {
                $n = Carbon::parse($row->service_check_in)->startOfDay();
                $e = Carbon::parse($row->service_check_out)->startOfDay();
                for (; $n->lt($e); $n->addDay()) {
                    if (!ServiceAvailability::isAvailable($s->id, $n->toDateString())) {
                        $out[] = self::service($row->service_id, $s) + ['reason' => "{$s->name} is no longer available on {$n->toDateString()}."];
                        break;
                    }
                }
            } elseif ($row->service_date) {
                $date = Carbon::parse($row->service_date)->toDateString();
                if (!ServiceAvailability::isAvailable($s->id, $date, self::period($s, $row->service_time))) {
                    $out[] = self::service($row->service_id, $s) + ['reason' => "{$s->name} is no longer available on {$date}."];
                }
            }
        }
        return $out;
    }
}