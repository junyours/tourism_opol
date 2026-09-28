<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\Availability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;

class GuideApiController extends Controller
{
    // ── Profile ───────────────────────────────────────────────

    public function profile()
    {
        $user = Auth::user()->load('barangay');
        return response()->json([
            'id'          => $user->id,
            'full_name'   => $user->full_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'bio'         => $user->bio,
            'avatar_url'  => $user->avatar_url,
            'barangay'    => $user->barangay?->name,
            'barangay_id' => $user->barangay_id,
            'role'        => $user->role,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();
        $request->validate([
            'full_name' => 'required|string|max:255',
            'phone'     => 'nullable|string|max:20',
            'bio'       => 'nullable|string',
        ]);

        $user->update([
            'full_name' => $request->full_name,
            'phone'     => $request->phone,
            'bio'       => $request->bio,
        ]);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user'    => $user,
        ]);
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096',
        ]);

        $user = Auth::user();

        if ($user->avatar_url && !str_starts_with($user->avatar_url, 'http')) {
            Storage::disk('public')->delete($user->avatar_url);
        } elseif ($user->avatar_url && str_contains($user->avatar_url, '/storage/avatars/')) {
            $old = str_replace(url('storage') . '/', '', $user->avatar_url);
            Storage::disk('public')->delete($old);
        }

        $path    = $request->file('avatar')->store('avatars', 'public');
        $fullUrl = url('storage/' . $path);

        $user->update(['avatar_url' => $fullUrl]);

        return response()->json([
            'message'    => 'Avatar updated.',
            'avatar_url' => $fullUrl,
            'user'       => [
                'id'          => $user->id,
                'full_name'   => $user->full_name,
                'email'       => $user->email,
                'phone'       => $user->phone,
                'bio'         => $user->bio,
                'avatar_url'  => $fullUrl,
                'barangay_id' => $user->barangay_id,
                'role'        => $user->role,
            ],
        ]);
    }

    // ── Bookings ──────────────────────────────────────────────

    public function bookings(Request $request)
    {
        $guideId  = Auth::id();
        $status   = $request->get('status');
        $upcoming = $request->get('upcoming');

        $query = TourGuideBooking::with(['tourist', 'package', 'service'])
            ->where('tour_guide_id', $guideId)
            ->orderBy('booking_date', 'desc');

        if ($status) {
            if (in_array($status, ['pending', 'accepted', 'rejected'], true)) {
                // A custom tour still being decided is filed under the GUIDE's
                // own decision (guide_status), not the tour's overall status —
                // a tour can be Pending overall while this guide has already
                // declined their part of it.
                $query->where(function ($q) use ($status) {
                    $q->where(function ($c) use ($status) {
                        $c->where('booking_type', 'custom')
                          ->whereIn('status', ['pending', 'accepted', 'rejected'])
                          ->where('guide_status', $status);
                    })->orWhere(function ($o) use ($status) {
                        $o->where('status', $status)
                          ->where('booking_type', '!=', 'custom');
                    });
                });
            } elseif ($status === 'paid') {
                // A custom tour whose guide part is already completed shows as Completed to the guide.
                $query->where('status', 'paid')->where(function ($q) {
                    $q->where('booking_type', '!=', 'custom')->orWhere('guide_status', '!=', 'completed');
                });
            } elseif ($status === 'completed') {
                $query->where(function ($q) {
                    $q->where('status', 'completed')->orWhere(function ($c) {
                        $c->where('booking_type', 'custom')->where('status', 'paid')->where('guide_status', 'completed');
                    });
                });
            } else {
                $query->where('status', $status);
            }
        }

        if ($upcoming) {
            // FIX: real status values are 'paid' / 'accepted', never 'approved'.
            $query->whereIn('status', ['paid', 'accepted'])
                  ->where('booking_date', '>=', now())
                  ->orderBy('booking_date', 'asc')
                  ->limit(5);
        }

        $bookings = $query->get()->map(fn($b) => $this->formatBooking($b));

        return response()->json($bookings);
    }

    public function updateBookingStatus(Request $request, $id)
    {
        // FIX: mobile app (guideApi.ts) and admin panel both use 'accepted', never 'approved'.
        $request->validate([
            'status'           => 'required|in:accepted,rejected,completed',
            'rejection_reason' => 'nullable|string|required_if:status,rejected',
        ]);

        $booking = TourGuideBooking::where('id', $id)
            ->where('tour_guide_id', Auth::id())
            ->firstOrFail();

        if ($request->status === 'accepted') {
            // Custom bookings can span up to 7 days — a guide with even
            // one conflicting day anywhere in the range can't take the
            // whole trip, since it's one continuous booking. Package
            // bookings have no end_date and stay a single-day check,
            // exactly as before.
            $rangeEnd = $booking->end_date ?? $booking->booking_date;
            $cursor   = Carbon::parse($booking->booking_date)->startOfDay();
            $rangeEndDate = Carbon::parse($rangeEnd)->startOfDay();
            $conflictDates = [];
            while ($cursor->lte($rangeEndDate)) {
                if (!Availability::isAvailable(Auth::id(), $cursor->toDateString())) {
                    $conflictDates[] = $cursor->toDateString();
                }
                $cursor->addDay();
            }

            if (!empty($conflictDates)) {
                return response()->json([
                    'message' => 'You are already booked or unavailable on: ' . implode(', ', $conflictDates) . '. Please reject one of the conflicting requests first.',
                ], 422);
            }
        }

        if ($request->status === 'completed') {
            if (!in_array($booking->status, ['paid', 'accepted'])) {
                return response()->json(['message' => 'Only paid or accepted bookings can be marked complete.'], 422);
            }

            // A custom tour is completed only after it has been paid, and the
            // guide completes THEIR part — the tour itself becomes Completed
            // once every service is completed too.
            if ($booking->booking_type === 'custom') {
                if ($booking->status !== 'paid') {
                    return response()->json(['message' => 'A custom tour can only be completed after it has been paid.'], 422);
                }
                if (($booking->guide_status ?? '') === 'completed') {
                    return response()->json(['message' => 'You have already completed your part of this tour.'], 422);
                }
            }

            // FIX: multi-day custom bookings have their own end_date —
            // using booking_date alone would let a 7-day trip be marked
            // complete on day 1, well before it's actually over.
            // Package bookings have no end_date, so this falls back to
            // the exact same single-day check as before.
            $eligibleFrom = Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay();
            if (now()->startOfDay()->lt($eligibleFrom)) {
                return response()->json([
                    'message' => "This tour runs until {$eligibleFrom->format('M j, Y')}. You can mark it complete on or after that date.",
                ], 422);
            }
        }

        if ($booking->booking_type === 'custom' && in_array($request->status, ['accepted', 'rejected', 'completed'], true)) {
            // The guide's decision is ONE PART of a custom tour (see
            // CustomBookingController::setGuideStatus) — it does not reject the
            // whole tour while other parts are still pending or approved.
            $guideNow = $booking->guide_status ?? 'pending';
            if ($request->status === 'accepted' && ($guideNow !== 'pending' || $booking->status !== 'pending')) {
                return response()->json(['message' => 'This tour is no longer waiting for your answer.'], 422);
            }
            if ($request->status === 'rejected'
                && (!in_array($guideNow, ['pending', 'accepted'], true) || !in_array($booking->status, ['pending', 'accepted'], true))) {
                return response()->json(['message' => 'This tour can no longer be declined.'], 422);
            }
            $custom = new CustomBookingController();
            $custom->setGuideStatus($booking, $request->status, $request->status === 'rejected' ? $request->rejection_reason : null);
            $custom->syncCustomStatus($booking);   // 'completed' here is the guide's part only
        } else {
            $booking->update([
                'status'           => $request->status,
                'rejection_reason' => $request->status === 'rejected' ? $request->rejection_reason : null,
            ]);
        }

        // A CUSTOM tour doesn't block the guide's calendar when accepted —
        // only once the tourist has actually paid (see
        // CustomBookingController::lockInGuideForBooking()), so an unpaid
        // request never holds their days. Other booking types keep their
        // existing behavior.
        if ($request->status === 'accepted' && $booking->booking_type !== 'custom') {
            // Same reasoning as the availability check above — blocks
            // every day in the range, not just the start date, so a
            // second booking request can't slip in on day 3 of an
            // already-accepted 7-day trip.
            $rangeEnd = $booking->end_date ?? $booking->booking_date;
            $cursor   = Carbon::parse($booking->booking_date)->startOfDay();
            $rangeEndDate = Carbon::parse($rangeEnd)->startOfDay();
            while ($cursor->lte($rangeEndDate)) {
                Availability::block(Auth::id(), $cursor->toDateString());
                $cursor->addDay();
            }
        }

        // (A custom tour's "Tour Completed" notification is sent by
        // CustomBookingController::syncCustomStatus once every part is done.)
        if ($request->status === 'completed' && $booking->booking_type !== 'custom') {
            $booking->load(['tourist', 'package', 'service']);

            // FIX: previously hardcoded $booking->package?->name, which is null
            // for 'custom' and 'service_only' bookings — those notifications
            // rendered with a blank spot ("Your tour for  on ..."). Same
            // type-aware label used in TourGuideBookingController and
            // TouristBookingApiController.
            $label = match($booking->booking_type) {
                'package'      => $booking->package?->name ?? 'Package Tour',
                'custom'       => 'Custom Tour',
                'service_only' => $booking->service?->name ?? 'Service',
                default        => 'Booking',
            };

            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $booking->tourist_id,
                'title'        => '🎉 Tour Completed!',
                // FIX: the notifications table has a 'message' column, not
                // 'body'. This mismatch caused a "column not found" SQL
                // error every time a guide marked a tour complete —
                // same bug already fixed in TourGuideBookingController's
                // updateStatus(), just missed here.
                'message'      => "Your {$label} tour is complete. Tap here to rate your guide!",
                // FIX: this was still 'booking' — a completely separate,
                // never-updated code path from
                // TouristBookingApiController::confirm(), which handles
                // the OTHER way a booking reaches "completed" (tourist
                // confirms it themselves). Since a booking can be marked
                // completed from either side (tourist confirming, or the
                // guide marking it directly here), both paths need the
                // same 'rating' type — otherwise the "Rate your guide"
                // action button on Home never appears for bookings
                // completed via this route, exactly as reported.
                'type'         => 'rating',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        return response()->json(['message' => 'Booking status updated successfully.']);
    }

    // ── Availability ──────────────────────────────────────────

    public function availability()
    {
        $guideId = Auth::id();

        $availability = Availability::where('user_id', $guideId)
            ->orderBy('date')
            ->get()
            ->map(fn($a) => [
                'date'   => $a->date->toDateString(),
                'status' => $a->status,
            ]);

        return response()->json($availability);
    }

    public function setAvailability(Request $request)
    {
        $request->validate([
            'dates'  => 'required|array',
            'dates.*' => 'date',
            'status' => 'required|in:available,blocked',
        ]);

        $guideId = Auth::id();

        foreach ($request->dates as $date) {
            Availability::updateOrCreate(
                ['user_id' => $guideId, 'date' => $date],
                ['status'  => $request->status]
            );
        }

        return response()->json(['message' => 'Availability updated.']);
    }

    // ── Earnings ──────────────────────────────────────────────

    public function earningsSummary()
    {
        $guideId = Auth::id();
        $month   = now()->month;
        $year    = now()->year;

        $completed = TourGuideBooking::where('tour_guide_id', $guideId)
            ->where('status', 'completed')
            ->whereMonth('booking_date', $month)
            ->whereYear('booking_date', $year)
            ->selectRaw('COUNT(*) as completed_bookings, SUM(total_price) as total_earnings')
            ->first();

        // Every booking created this month regardless of status — real denominator
        // for a "completed/total" display (e.g. 13/20), distinct from completed_bookings above.
        $totalCount = TourGuideBooking::where('tour_guide_id', $guideId)
            ->whereMonth('booking_date', $month)
            ->whereYear('booking_date', $year)
            ->count();

        $salaryItem = DB::table('salary_request_items as si')
            ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
            ->where('si.tour_guide_id', $guideId)
            ->where('sr.month', $month)
            ->where('sr.year', $year)
            ->select('si.is_paid', 'si.paid_at', 'sr.status as request_status')
            ->first();

        return response()->json([
            'month'              => $month,
            'year'               => $year,
            'completed_bookings' => $completed->completed_bookings ?? 0,
            'total_bookings'     => $totalCount,
            'total_earnings'     => $completed->total_earnings ?? 0,
            'payment_status'     => $salaryItem?->is_paid ? 'paid' : 'pending',
            'paid_at'            => $salaryItem?->paid_at,
        ]);
    }

    public function earningsHistory()
    {
        $guideId = Auth::id();

        $completed = TourGuideBooking::where('tour_guide_id', $guideId)
            ->where('status', 'completed')
            ->selectRaw('MONTH(booking_date) as month, YEAR(booking_date) as year, COUNT(*) as completed_bookings, SUM(total_price) as total_earnings')
            ->groupByRaw('YEAR(booking_date), MONTH(booking_date)')
            ->orderByRaw('YEAR(booking_date) DESC, MONTH(booking_date) DESC')
            ->get();

        // Every booking created per month regardless of status — real denominator
        // for a "completed/total" display (e.g. 13/20).
        $totals = TourGuideBooking::where('tour_guide_id', $guideId)
            ->selectRaw('MONTH(booking_date) as month, YEAR(booking_date) as year, COUNT(*) as total_bookings')
            ->groupByRaw('YEAR(booking_date), MONTH(booking_date)')
            ->get()
            ->keyBy(fn($r) => $r->year . '-' . $r->month);

        $result = $completed->map(function ($item) use ($guideId, $totals) {
            $key = $item->year . '-' . $item->month;

            $salaryItem = DB::table('salary_request_items as si')
                ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
                ->where('si.tour_guide_id', $guideId)
                ->where('sr.month', $item->month)
                ->where('sr.year', $item->year)
                ->select('si.is_paid', 'si.paid_at')
                ->first();

            return [
                'month'              => (int) $item->month,
                'year'               => (int) $item->year,
                'completed_bookings' => (int) $item->completed_bookings,
                'total_bookings'     => (int) ($totals[$key]->total_bookings ?? $item->completed_bookings),
                'total_earnings'     => $item->total_earnings,
                'is_paid'            => $salaryItem?->is_paid ?? false,
                'paid_at'            => $salaryItem?->paid_at,
            ];
        });

        return response()->json($result->values());
    }

    // ── Ratings ───────────────────────────────────────────────

    public function ratings(Request $request)
    {
        $guideId = Auth::id();

        $baseQuery = fn() => TourGuideRating::whereHas('booking', fn($q) =>
            $q->where('tour_guide_id', $guideId)
        );

        // FIX: previously fetched every rating this guide has EVER
        // received in one unbounded ->get() call — fine for a handful of
        // reviews, but guaranteed to get slower (and eventually
        // memory-heavy) as a guide accumulates hundreds of ratings over
        // time. Stats now come from lightweight aggregate queries
        // (avg/count) instead of pulling every row into PHP just to tally
        // them, and the reviews list itself is now properly paginated —
        // 10 per page, matching the same pattern already used for spot
        // reviews (SpotApiController::reviews()).
        $avg   = $baseQuery()->avg('rating');
        $total = $baseQuery()->count();

        $breakdown = [];
        for ($i = 5; $i >= 1; $i--) {
            $breakdown[$i] = $baseQuery()->where('rating', $i)->count();
        }

        $paginated = $baseQuery()
            ->with(['tourist', 'booking'])
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'avg_rating' => $avg ? round($avg, 1) : 0,
            'total'      => $total,
            'breakdown'  => $breakdown,
            'reviews'    => collect($paginated->items())->map(fn($r) => [
                'id'             => $r->id,
                'rating'         => $r->rating,
                'comment'        => $r->comment,
                'created_at'     => $r->created_at,
                'tourist_name'   => $r->tourist?->full_name,
                'tourist_avatar' => $r->tourist?->avatar_url,
                'booking_type'   => $r->booking?->booking_type,
            ])->values(),
            'reviews_meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    // ── Format helper ─────────────────────────────────────────

    private function formatBooking(TourGuideBooking $b): array
    {
        $label = match($b->booking_type) {
            'package'      => $b->package?->name ?? '—',
            'custom'       => 'Custom Tour',
            'service_only' => $b->service?->name ?? '—',
            default        => '—',
        };

        // ── New: resolves each itinerary day's spot_ids into actual
        // attraction names — the raw 'itinerary' column only ever
        // stores UUIDs (see CustomBookingController::store()), which
        // is meaningless to show directly in the guide app. Only
        // meaningful for 'custom' bookings; every other type has no
        // itinerary at all.
        $itinerary = null;
        // Decoded here because, if the model doesn't cast 'itinerary' to an
        // array, it arrives as raw JSON text.
        $rawItinerary = $b->itinerary;
        if (is_string($rawItinerary)) $rawItinerary = json_decode($rawItinerary, true);
        if ($b->booking_type === 'custom' && !empty($rawItinerary)) {
            $allSpotIds = collect($rawItinerary)->pluck('spot_ids')->flatten()->unique()->values()->all();
            $spotNames  = \App\Models\TouristAttraction::whereIn('id', $allSpotIds)->pluck('name', 'id');

            $itinerary = collect($rawItinerary)->map(function ($day) use ($spotNames) {
                return [
                    'date' => $day['date'] ?? null,
                    'spots' => collect($day['spot_ids'] ?? [])
                        ->map(fn($id) => ['id' => $id, 'name' => $spotNames->get($id, 'Unknown Spot')])
                        ->values(),
                ];
            })->values();
        }

        return [
            'id'                => $b->id,
            'booking_type'      => $b->booking_type,
            'label'             => $label,
            'tourist_name'      => $b->tourist?->full_name ?? '—',
            'tourist_avatar'    => $b->tourist?->avatar_url ?? null,
            'tourist_phone'     => $b->tourist?->phone ?? null,
            'booking_date'      => $b->booking_date,
            'end_date'          => $b->end_date,
            'start_time'        => $b->start_time,
            'end_time'          => $b->end_time,
            'group_size'        => $b->group_size,
            'meeting_point'     => $b->meeting_point,
            'notes'             => $b->notes,
            'itinerary'         => $itinerary,
            'guide_rate'        => (float) $b->guide_rate,
            'total_price'       => (float) $b->total_price,
            // A custom tour still being decided shows the guide THEIR OWN
            // decision, not the tour's overall status (which also depends on
            // the services). Once paid / completed it is the tour's status.
            'status'            => ($b->booking_type === 'custom' && in_array($b->status, ['pending', 'accepted', 'rejected'], true))
                ? ($b->guide_status ?? 'pending')
                : (($b->booking_type === 'custom' && $b->status === 'paid' && ($b->guide_status ?? '') === 'completed')
                    ? 'completed'   // this guide's part is done, even though services may still be open
                    : $b->status),
            'rejection_reason'  => $b->rejection_reason,
            // Custom tour still waiting on THIS guide: when their 12-hour window
            // ends (the same clock the auto-reject uses)
            'guide_respond_by'  => ($b->booking_type === 'custom' && $b->status === 'pending' && ($b->guide_status ?? 'pending') === 'pending')
                ? \Carbon\Carbon::parse($b->guide_requested_at ?? $b->created_at)->addHours(12)->toIso8601String()
                : null,
            // ── New: needed for GuideBookingDetailScreen's receipt view,
            // which already reads booking.payment_reference / paid_at —
            // these were simply never sent, so the field silently no-oped.
            'payment_reference' => $b->payment_reference ?? null,
            'paid_at'           => $b->paid_at ?? null,
            'created_at'        => $b->created_at,
            // For the New tab's latest-updated-first ordering
            'updated_at'        => $b->updated_at,
        ];
    }
}