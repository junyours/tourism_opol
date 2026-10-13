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

    // ── GET /api/guide/earnings ────────────────────────────────
    // Two separate figures, never merged into one:
    //   - SALARY: this guide's fixed 20% commission on every PACKAGE
    //     booking. A package is paid in FULL through the app, so the
    //     whole 20% cut already passed through the system — no on-hand
    //     split for salary.
    //   - EARNING: this guide's own share of every CUSTOM tour, which is
    //     the itinerary charge (per-day rate × days) — never the add-on
    //     services, which belong to the providers who ran them. Custom
    //     tours are only ever 20% paid through the app (the downpayment)
    //     with the remaining 80% collected by the guide in person, so
    //     earning is split the same way: 20% "in system" / 80% "on hand".
    // Both are grouped by the month the booking was PAID, since that's
    // when the money actually became real, not when the tour ran.
    public function earnings(Request $request)
    {
        $guideId = $request->user()->id;

        $bookings = TourGuideBooking::where('tour_guide_id', $guideId)
            ->whereNotNull('paid_at')
            ->whereIn('status', ['paid', 'completed'])
            ->whereIn('booking_type', ['package', 'custom'])
            ->with('package')
            ->orderBy('booking_date')
            ->get();

        // What each custom booking actually IS (its places) — one lookup for all.
        $placeInfo = $this->customBookingPlaces($bookings);

        // Approved/completed service rows + the services themselves for ALL
        // custom bookings in two queries (was 1 + N per custom booking).
        $customIds = $bookings->where('booking_type', 'custom')->pluck('id')->all();
        $rowsByBooking = $customIds
            ? \App\Models\BookingServiceStatus::whereIn('booking_id', $customIds)
                ->whereIn('status', ['approved', 'completed'])->get()->groupBy('booking_id')
            : collect();
        $serviceIds = $rowsByBooking->flatten(1)->pluck('service_id')->unique()->values()->all();
        $pre = [
            'rows'     => $rowsByBooking,
            'services' => $serviceIds ? \App\Models\Service::whereIn('id', $serviceIds)->get()->keyBy('id') : collect(),
        ];

        $blank = fn() => [
            'salary' => 0.0, 'package_sales' => 0.0, 'salary_remaining' => 0.0, 'package_count' => 0,
            'earning' => 0.0, 'earning_in_system' => 0.0, 'earning_on_hand' => 0.0, 'services_total' => 0.0, 'custom_count' => 0,
        ];
        $add = function (array &$acc, array $d) {
            if ($d['booking_type'] === 'package') {
                $acc['package_count']++;
                $acc['salary']           += $d['salary'];
                $acc['package_sales']    += $d['total_price'];
                $acc['salary_remaining'] += $d['remaining'];
            } else {
                $acc['custom_count']++;
                $acc['earning']           += $d['earning'];
                $acc['earning_in_system'] += $d['in_system'];
                $acc['earning_on_hand']   += $d['on_hand'];
                $acc['services_total']    += $d['services_total'];
            }
        };

        $months = [];
        $totals = $blank();

        foreach ($bookings as $b) {
            $monthKey = Carbon::parse($b->paid_at)->format('Y-m');
            $months[$monthKey] ??= ['month' => $monthKey, 'bookings' => []] + $blank();

            // One calculation per booking — the month and overall figures are just
            // these added up, so the totals and the detail rows can never disagree.
            $d = $this->guideBookingBreakdown($b, $placeInfo[$b->id] ?? null, $pre);
            $add($months[$monthKey], $d);
            $add($totals, $d);
            $months[$monthKey]['bookings'][] = $d;
        }

        $list = array_values($months);
        usort($list, fn($x, $y) => strcmp($y['month'], $x['month']));

        return response()->json([
            'months' => array_map(fn($m) => [
                'month'       => $m['month'],
                'month_label' => Carbon::parse($m['month'] . '-01')->format('F Y'),
                'bookings'    => $m['bookings'],
            ] + $this->earningsBlock($m), $list),
            'totals' => $this->earningsBlock($totals) + ['whole' => round($totals['salary'] + $totals['earning'], 2)],
        ]);
    }

    // The figures shown for one month or for everything — same keys either way.
    private function earningsBlock(array $a): array
    {
        return [
            'salary'            => round($a['salary'], 2),
            'package_sales'     => round($a['package_sales'], 2),
            'salary_remaining'  => round($a['salary_remaining'], 2),
            'package_count'     => $a['package_count'],
            'earning_total'     => round($a['earning'], 2),
            'earning_in_system' => round($a['earning_in_system'], 2),
            'earning_on_hand'   => round($a['earning_on_hand'], 2),
            'services_total'    => round($a['services_total'], 2),
            'custom_count'      => $a['custom_count'],
            'sub_total'         => round($a['salary'] + $a['earning'], 2),
        ];
    }

    // ONE booking's real numbers:
    //   - Package: Salary = 20% of the package price; the other 80% is not the
    //     guide's pay ("remaining").
    //   - Custom Booking: Earning = the itinerary charge (booking total minus its
    //     approved/completed add-on services, which belong to providers). Custom
    //     bookings are only 20% paid through the app, so that Earning splits 20%
    //     In-System / 80% On-Hand (collected in person).
    private function guideBookingBreakdown($b, ?array $placeInfo = null, ?array $pre = null): array
    {
        $total = (float) $b->total_price;
        $d = [
            'id'           => $b->id,
            'booking_type' => $b->booking_type,
            'booking_date' => $b->booking_date ? Carbon::parse($b->booking_date)->format('M d, Y') : null,
            'end_date'     => $b->end_date ? Carbon::parse($b->end_date)->format('M d, Y') : null,
            'total_price'  => round($total, 2),
        ];

        if ($b->booking_type === 'package') {
            $salary = round($total * 0.20, 2);
            return $d + [
                'label'     => $b->package->name ?? 'Package Booking',
                'salary'    => $salary,
                'remaining' => round($total - $salary, 2),
            ];
        }

        $servicesRaw = 0.0;
        $rows = $pre
            ? ($pre['rows']->get($b->id) ?? collect())
            : \App\Models\BookingServiceStatus::where('booking_id', $b->id)
                ->whereIn('status', ['approved', 'completed'])
                ->get();
        foreach ($rows as $row) {
            $service = $pre ? $pre['services']->get($row->service_id) : \App\Models\Service::find($row->service_id);
            if ($service) $servicesRaw += $this->guideEarningsServiceCost($service, $row);
        }

        $earning  = max(0, round($total - $servicesRaw, 2));
        $inSystem = round($earning * 0.20, 2);
        $onHand   = round($earning - $inSystem, 2);

        $days = 1;
        if ($b->end_date) {
            $days = (int) abs(Carbon::parse($b->booking_date)->startOfDay()->diffInDays(Carbon::parse($b->end_date)->startOfDay())) + 1;
        }

        return $d + [
            'label'          => 'Custom Booking',
            'earning'        => $earning,
            'services_total' => round($servicesRaw, 2),
            'days'           => $days,
            'rate_per_day'   => round($earning / $days, 2),
            'in_system'      => $inSystem,
            'on_hand'        => $onHand,
            'places'         => $placeInfo['places'] ?? [],
        ];
    }

    // A custom booking has no package name, so on its own it can only say
    // "Custom Booking". This turns its saved itinerary (which stores only
    // attraction IDs) into place names so the screen can show WHAT it is.
    // One query covers every booking passed in. Returns [bookingId => ['places' => [names]]].
    private function customBookingPlaces($bookings): array
    {
        $custom = [];
        foreach ($bookings as $b) {
            if ($b->booking_type === 'custom') $custom[] = $b;
        }
        if (!$custom) return [];

        $ids = [];
        foreach ($custom as $b) {
            foreach ($this->decodeJsonList($b->itinerary) as $day) {
                if (!is_array($day)) continue;
                foreach ($this->decodeJsonList($day['spot_ids'] ?? []) as $id) $ids[$id] = true;
            }
            foreach ($this->decodeJsonList($b->spot_ids) as $id) $ids[$id] = true;
        }
        $names = $ids
            ? \App\Models\TouristAttraction::whereIn('id', array_keys($ids))->pluck('name', 'id')->all()
            : [];
        $nameOf = fn($id) => $names[$id] ?? 'Unknown Spot';

        $out = [];
        foreach ($custom as $b) {
            $days = array_values(array_filter($this->decodeJsonList($b->itinerary), 'is_array'));
            usort($days, fn($x, $y) => strcmp((string) ($x['date'] ?? ''), (string) ($y['date'] ?? '')));

            $places = [];
            foreach ($days as $day) {
                foreach ($this->decodeJsonList($day['spot_ids'] ?? []) as $id) $places[$nameOf($id)] = true;
            }
            // Older custom bookings saved a flat list of places, not per-day.
            if (!$places) {
                foreach ($this->decodeJsonList($b->spot_ids) as $id) $places[$nameOf($id)] = true;
            }
            $out[$b->id] = ['places' => array_keys($places)];
        }
        return $out;
    }

    // These columns are JSON — an Eloquent model may already hand back an array,
    // or the raw JSON text. Either way, give back a plain array.
    private function decodeJsonList($value): array
    {
        if (is_string($value)) $value = json_decode($value, true);
        return is_array($value) ? $value : [];
    }

    // Same per-service cost formula CustomBookingController::serviceCostFromRow()
    // uses — kept local (rather than a shared trait) since this controller has no
    // other reason to depend on that one; a stay's own nights, a ride's own
    // distance, or a flat rate otherwise.
    private function guideEarningsServiceCost($service, $row): float
    {
        // FIX: was checking $row->is_transport — booking_service_statuses has no
        // such column at all, so this always evaluated falsy and every transport
        // service (base_fare/price_per_km set, price usually null) silently fell
        // through to `return (float) $service->price`, undercounting it (often
        // to 0). is_transport is never stored on the row — every other place in
        // this codebase (ProviderApiController, CustomBookingController) derives
        // it from the SERVICE's own fields, exactly like this.
        $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
        if ($isTransport) {
            $distance = (float) ($row->service_distance_km ?? 0);
            return (float) ($service->base_fare ?? 0) + (float) ($service->price_per_km ?? 0) * $distance;
        }
        if ($row->service_check_in && $row->service_check_out) {
            $nights = max(1, \Carbon\Carbon::parse($row->service_check_in)->diffInDays(\Carbon\Carbon::parse($row->service_check_out)));
            return (float) $service->price * $nights;
        }
        return (float) $service->price;
    }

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

        $list = $query->get();

        // Attraction names for every custom itinerary in ONE query (was one per booking).
        $spotIds = [];
        foreach ($list as $b) {
            if ($b->booking_type !== 'custom') continue;
            foreach ($this->decodeJsonList($b->itinerary) as $day) {
                if (!is_array($day)) continue;
                foreach ($this->decodeJsonList($day['spot_ids'] ?? []) as $id) $spotIds[$id] = true;
            }
        }
        $spotNames = $spotIds
            ? \App\Models\TouristAttraction::whereIn('id', array_keys($spotIds))->pluck('name', 'id')
            : collect();

        $bookings = $list->map(fn($b) => $this->formatBooking($b, $spotNames));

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

    // Which of $dates (YYYY-MM-DD) fall inside any [start, end] range in $ranges (inclusive, YYYY-MM-DD strings).
    // ISO dates compare correctly as plain strings. Returned sorted and without duplicates.
    private static function datesInsideRanges(array $dates, array $ranges): array
    {
        $hit = [];
        foreach ($dates as $d) {
            $d = substr((string) $d, 0, 10);
            foreach ($ranges as [$start, $end]) {
                if ($d >= $start && $d <= $end) { $hit[$d] = true; break; }
            }
        }
        $out = array_keys($hit);
        sort($out);
        return $out;
    }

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

        // A day that already has a PAID tour on it can't be handed back as "available": the tourist has paid for
        // this guide on that day, and freeing it would let a second tourist pay for the same guide. (Blocking such
        // a day is harmless — it is already blocked — so only freeing is refused.)
        if ($request->status === 'available') {
            $ranges = TourGuideBooking::where('tour_guide_id', $guideId)
                ->where('status', 'paid')
                ->get(['booking_date', 'end_date'])
                ->map(fn($b) => [
                    Carbon::parse($b->booking_date)->toDateString(),
                    Carbon::parse($b->end_date ?? $b->booking_date)->toDateString(),
                ])->all();

            $taken = self::datesInsideRanges($request->dates, $ranges);
            if ($taken) {
                return response()->json([
                    'message'      => 'You already have a paid tour on ' . implode(', ', array_map(fn($d) => Carbon::parse($d)->format('M j'), $taken)) . '. Those days can\'t be changed.',
                    'booked_dates' => $taken,
                ], 422);
            }
        }

        // One transaction instead of a separate commit per date.
        DB::transaction(function () use ($request, $guideId) {
            foreach ($request->dates as $date) {
                Availability::updateOrCreate(
                    ['user_id' => $guideId, 'date' => $date],
                    ['status'  => $request->status]
                );
            }
        });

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

        // Every salary line for this guide in ONE query, looked up by month below
        // (was one query per month). If a month somehow has several, the first wins,
        // as before.
        $salaryByMonth = DB::table('salary_request_items as si')
            ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
            ->where('si.tour_guide_id', $guideId)
            ->select('sr.year', 'sr.month', 'si.is_paid', 'si.paid_at')
            ->get()
            ->groupBy(fn($r) => (int) $r->year . '-' . (int) $r->month)
            ->map(fn($g) => $g->first());

        $result = $completed->map(function ($item) use ($totals, $salaryByMonth) {
            $key = $item->year . '-' . $item->month;

            $salaryItem = $salaryByMonth->get((int) $item->year . '-' . (int) $item->month);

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
        // ONE grouped query gives the count per star; the average and total are
        // worked out from it (was 7 separate queries: avg, count, 5 per-star counts).
        $perStar = $baseQuery()
            ->selectRaw('rating, COUNT(*) as c')
            ->groupBy('rating')
            ->pluck('c', 'rating');

        $total = (int) $perStar->sum();
        $avg   = $total > 0 ? $perStar->map(fn($c, $r) => $r * $c)->sum() / $total : null;

        $breakdown = [];
        for ($i = 5; $i >= 1; $i--) {
            $breakdown[$i] = (int) ($perStar[$i] ?? 0);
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

    private function formatBooking(TourGuideBooking $b, $spotNames = null): array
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
            if ($spotNames === null) {
                $allSpotIds = collect($rawItinerary)->pluck('spot_ids')->flatten()->unique()->values()->all();
                $spotNames  = \App\Models\TouristAttraction::whereIn('id', $allSpotIds)->pluck('name', 'id');
            }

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