<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\TouristAttraction;
use App\Models\Service;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    // ── Barangay-scoped base query ────────────────────────────
    // A booking is relevant to this barangay when either:
    //   - it's a 'custom' tour whose spot_ids includes one of this
    //     barangay's own attractions, or
    //   - it's a 'service_only' booking whose services includes one of
    //     this barangay's own services.
    // 'package' bookings are excluded entirely for now (per instructor
    // scope — package tours aren't tied to a single barangay the same
    // way, and can be added later if that changes).
    private function scopedQuery()
    {
        $barangayId = auth()->user()->barangay_id;

        $spotIds    = TouristAttraction::where('barangay_id', $barangayId)->pluck('id');
        $serviceIds = Service::where('barangay_id', $barangayId)->pluck('id');

        return TourGuideBooking::whereIn('booking_type', ['custom', 'service_only'])
            ->where(function ($q) use ($spotIds, $serviceIds) {
                $q->where(function ($sub) use ($spotIds) {
                    $sub->where('booking_type', 'custom');
                    if ($spotIds->isNotEmpty()) {
                        $sub->where(function ($spotQ) use ($spotIds) {
                            foreach ($spotIds as $spotId) {
                                $spotQ->orWhereJsonContains('spot_ids', $spotId);
                            }
                        });
                    } else {
                        // No attractions in this barangay — no custom
                        // tour can ever be relevant to it.
                        $sub->whereRaw('1 = 0');
                    }
                })
                ->orWhere(function ($sub) use ($serviceIds) {
                    $sub->where('booking_type', 'service_only');
                    if ($serviceIds->isNotEmpty()) {
                        $sub->where(function ($svcQ) use ($serviceIds) {
                            foreach ($serviceIds as $serviceId) {
                                $svcQ->orWhereJsonContains('services', $serviceId);
                            }
                        });
                    } else {
                        $sub->whereRaw('1 = 0');
                    }
                });
            });
    }

    // ── Shared count helper for the stat/type/status filter chips ──
    // Same scoping pattern as Admin\TourGuideBookingController's own
    // scopedCount() — status counts respect the active $type, type
    // counts respect the active $status — just built on top of the
    // barangay-scoped base query above instead of the unscoped one.
    private function scopedCount(?string $type, ?string $status, ?string $bookingType = null): int
    {
        $query = $this->scopedQuery();

        if ($bookingType) {
            $query->where('booking_type', $bookingType);
        } elseif ($type && $type !== 'all') {
            $query->where('booking_type', $type);
        }

        if ($status === 'archived') {
            $query->where('is_archived', true);
        } else {
            $query->where('is_archived', false);
            if ($status === 'all' || $status === null) {
                $query->whereNotIn('status', ['rejected', 'cancelled']);
            } else {
                $query->where('status', $status);
            }
        }

        return $query->count();
    }

    // ── GET /barangay/bookings ─────────────────────────────────
    public function index(Request $request)
    {
        $status = $request->input('status', 'all');
        $type   = $request->input('type', 'all');
        $search = $request->input('search');

        $query = $this->scopedQuery()
            ->with(['tourist', 'tourGuide', 'package', 'service'])
            ->orderByDesc('created_at');

        if ($status === 'archived') {
            $query->where('is_archived', true);
        } elseif ($status === 'all') {
            $query->where('is_archived', false)
                  ->whereNotIn('status', ['rejected', 'cancelled']);
        } else {
            $query->where('is_archived', false)
                  ->where('status', $status);
        }

        if ($type !== 'all') {
            $query->where('booking_type', $type);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('tourist', fn($q) => $q->where('full_name', 'like', "%{$search}%"))
                  ->orWhereHas('tourGuide', fn($q) => $q->where('full_name', 'like', "%{$search}%"))
                  ->orWhere('payment_reference', 'like', "%{$search}%")
                  ->orWhere('paymongo_link_id', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%");
            });
        }

        $bookings = $query->paginate(20)->withQueryString();

        $counts = [
            'all'       => $this->scopedCount($type, 'all'),
            'pending'   => $this->scopedCount($type, 'pending'),
            'paid'      => $this->scopedCount($type, 'paid'),
            'accepted'  => $this->scopedCount($type, 'accepted'),
            'approved'  => $this->scopedCount($type, 'approved'),
            'completed' => $this->scopedCount($type, 'completed'),
            'rejected'  => $this->scopedCount($type, 'rejected'),
            'cancelled' => $this->scopedCount($type, 'cancelled'),
            'archived'  => $this->scopedCount($type, 'archived'),
        ];

        // 'package' deliberately excluded — see scopedQuery()'s comment.
        $typeCounts = [
            'custom'       => $this->scopedCount(null, $status, 'custom'),
            'service_only' => $this->scopedCount(null, $status, 'service_only'),
        ];

        return view('barangay-staff.bookings.index', compact(
            'bookings', 'counts', 'typeCounts', 'status', 'type', 'search'
        ));
    }
}