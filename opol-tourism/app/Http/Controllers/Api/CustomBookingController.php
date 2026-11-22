<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\TouristAttraction;
use App\Models\Service;
use App\Models\ServiceAvailability;
use App\Models\BookingServiceStatus;
use App\Models\Availability;
use App\Models\Setting;
use App\Models\User;
use App\Models\TourGuideRating;
use App\Support\AttractionRules;
use App\Support\BookingBlockers;
use App\Support\Notify;
use App\Models\ServiceRating;
use App\Services\PayMongoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class CustomBookingController extends Controller
{
    // Flat per-day itinerary charge, confirmed separate from whatever
    // the guide charges for their own time — ₱500 for every day in the
    // range, regardless of how many attractions (1-3) are visited that day.
    private const ITINERARY_RATE_PER_DAY = 500;

    private const MAX_DAYS = 7;

    // Matches the confirmed scope: 20% downpayment, same rate
    // service_only already uses — paid once the guide accepts, not at
    // creation time.
    private const DOWNPAYMENT_RATE = 0.20;

    // Only meaningful for transportation services — matches
    // ServiceOnlyBookingController::derivePeriod() exactly. A
    // transport service's availability is split into two half-day
    // slots (morning/afternoon), not a single whole-day block — two
    // separate rides on the same day, one in each half, are genuinely
    // non-conflicting. Everything else has no such split at all.
    private function derivePeriod(Service $service, ?string $startTime): ?string
    {
        $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
        if (!$isTransport || !$startTime) return null;
        return substr($startTime, 0, 2) < '12' ? 'morning' : 'afternoon';
    }

    public function store(Request $request)
    {
        if ($msg = \App\Support\BookingLimit::exceeded($request->user()->id, 'custom')) {
            return response()->json(['message' => $msg], 422);
        }

        $validated = $request->validate([
            // Resolved through the User model rather than a literal
            // 'users' table name — this project's User model maps to a
            // differently-named table, so hard-coding 'users' here
            // threw "Table 'users' doesn't exist" on every submit.
            'tour_guide_id'          => 'required|exists:' . User::class . ',id',
            'booking_date'           => 'required|date|after_or_equal:' . now()->addDays(3)->toDateString(),
            'end_date'               => 'required|date|after_or_equal:booking_date',
            'days'                   => 'required|array|min:1',
            'days.*.date'            => 'required|date',
            'days.*.spot_ids'        => 'required|array|min:1|max:3',
            'days.*.spot_ids.*'      => 'required|string|exists:tourist_attractions,id',
            'group_size'             => 'required|integer|min:1',
            'meeting_point'          => 'nullable|string|max:255',
            'notes'                  => 'nullable|string',
            'services'               => 'nullable|array',
            'services.*.service_id'  => 'required_with:services|exists:services,id',
            // Each add-on service's own date(s) — validated against the
            // trip's own range further below, since a plain 'date' rule
            // here can't compare against booking_date/end_date, which
            // aren't known to be valid yet at this point in validation.
            'services.*.check_in'    => 'nullable|date',
            'services.*.check_out'   => 'nullable|date',
            'services.*.date'        => 'nullable|date',
            // Only meaningful for a transportation service — a
            // departure time, not just a date.
            'services.*.time'        => 'nullable|date_format:H:i',
            // Only meaningful (and only required, checked below) for a
            // transportation service — same reasoning
            // ServiceOnlyBookingController::store() already documents
            // for its own distance_km field.
            'services.*.distance_km'   => 'nullable|numeric|min:0',
            'services.*.meeting_point' => 'nullable|string|max:1000',
        ]);

        $startDate = Carbon::parse($validated['booking_date'])->startOfDay();
        $endDate   = Carbon::parse($validated['end_date'])->startOfDay();

        // Inclusive day count — a range that starts and ends on the
        // same date is still 1 day, not 0.
        $totalDays = $startDate->diffInDays($endDate) + 1;

        if ($totalDays > self::MAX_DAYS) {
            return response()->json([
                'message' => 'A custom tour can span at most ' . self::MAX_DAYS . ' days.',
            ], 422);
        }

        // Every single day in the range must have its own itinerary
        // entry — a 3-day trip with only 2 days filled in is invalid,
        // not just "incomplete". Built as a date=>entry map first so
        // gaps are easy to detect by simple key presence.
        $dayMap = collect($validated['days'])->keyBy(fn($d) => Carbon::parse($d['date'])->toDateString());

        $cursor = $startDate->copy();
        $missingDates = [];
        while ($cursor->lte($endDate)) {
            if (!$dayMap->has($cursor->toDateString())) {
                $missingDates[] = $cursor->toDateString();
            }
            $cursor->addDay();
        }

        if (!empty($missingDates)) {
            return response()->json([
                'message' => 'Missing an itinerary for: ' . implode(', ', $missingDates) . '. Every day in the range needs 1 to 3 attractions.',
            ], 422);
        }

        // Also rejects a day entry whose date falls OUTSIDE the
        // declared range — e.g. a day dated one past end_date sneaking
        // in from a frontend bug, rather than silently accepting it.
        foreach ($dayMap->keys() as $dateStr) {
            $d = Carbon::parse($dateStr);
            if ($d->lt($startDate) || $d->gt($endDate)) {
                return response()->json([
                    'message' => "The itinerary day {$dateStr} falls outside the selected {$startDate->toDateString()} to {$endDate->toDateString()} range.",
                ], 422);
            }
        }

        // ── Attraction availability — each day's attractions checked
        // against their OWN specific_date/recurring_weekday blocks for
        // THAT day's exact date, same isBlockedOn() TouristAttraction
        // already exposes and Package::isAvailableOnDate() already uses
        // for the same purpose. A day's itinerary is only valid if
        // every attraction in it is actually open that day.
        // First: every attraction in the whole itinerary must be usable at
        // all (approved, active, not archived, not deleted). A missing or
        // closed attraction is REJECTED — it used to be skipped silently.
        $everySpot = collect($validated['days'])->pluck('spot_ids')->flatten()->unique()->values()->all();
        $problems  = AttractionRules::problemsFor($everySpot);
        if ($problems) {
            return response()->json([
                'message' => AttractionRules::summary($problems) . ' Please remove it from your itinerary and pick another attraction.',
            ], 422);
        }

        foreach ($validated['days'] as $day) {
            $dayDate = Carbon::parse($day['date']);
            foreach ($day['spot_ids'] as $spotId) {
                $spot = TouristAttraction::find($spotId);
                if (!$spot) continue;
                $block = $spot->isBlockedOn($dayDate);
                if ($block) {
                    return response()->json([
                        'message' => "{$spot->name} is closed on {$dayDate->toDateString()}: {$block['reason']}. Please pick a different attraction for that day.",
                    ], 422);
                }
            }
        }

        // ── Guide availability — checked across EVERY day in the
        // range, not just the start date. A guide with even one
        // conflicting day anywhere in the range cannot take this
        // booking at all, since the whole range is one continuous trip.
        $guideId = $validated['tour_guide_id'];
        $conflictDates = [];
        $cursor = $startDate->copy();
        while ($cursor->lte($endDate)) {
            if (!Availability::isAvailable($guideId, $cursor->toDateString())) {
                $conflictDates[] = $cursor->toDateString();
            }
            $cursor->addDay();
        }

        if (!empty($conflictDates)) {
            return response()->json([
                'message' => 'This guide is unavailable on: ' . implode(', ', $conflictDates) . '. Please pick a different guide or date range.',
            ], 422);
        }

        $guide = User::findOrFail($guideId);

        // ── Services — each add-on's own date(s) must fall within the
        // trip's range. Transport can extend slightly past end_date
        // (confirmed scope); accommodation check-in/check-out must sit
        // fully inside the range.
        $services = $validated['services'] ?? [];
        $serviceModels = [];
        foreach ($services as $svc) {
            $service = Service::findOrFail($svc['service_id']);
            if ($service->status !== 'approved' || !$service->is_active || $service->is_archived) {
                return response()->json([
                    'message' => "\"{$service->name}\" is not available for booking right now.",
                ], 422);
            }
            $serviceModels[] = $service;

            $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
            // FIX: previously branched only on isTransport, treating
            // EVERY non-transport service as accommodation (expecting
            // check_in/check_out) — a plain service like "Massage"
            // (neither transport nor accommodation) never had its own
            // `date` checked against availability at all, since the
            // frontend sends `date` for these but this branch only
            // ever looked for check_in/check_out. Matches
            // ServiceOnlyBookingController's own reliable category_id
            // === 23 check for accommodation specifically.
            $isAccommodation = (int) $service->category_id === 23;

            if ($isTransport) {
                // Same requirement service_only enforces — a route
                // must be picked before there's any real fare to charge
                // at all (base_fare + price_per_km × distance).
                if (empty($svc['distance_km'])) {
                    return response()->json([
                        'message' => "A route must be picked for {$service->name} before booking.",
                    ], 422);
                }
                if (!empty($svc['date'])) {
                    $svcDate = Carbon::parse($svc['date']);
                    // "Can extend to the out period" — allowed to land
                    // on end_date or slightly after it, but never
                    // before the trip even starts.
                    if ($svcDate->lt($startDate)) {
                        return response()->json([
                            'message' => "{$service->name}'s date must be on or after {$startDate->toDateString()}.",
                        ], 422);
                    }
                    if (!ServiceAvailability::isAvailable($service->id, $svcDate->toDateString(), $this->derivePeriod($service, $svc['time'] ?? null))) {
                        return response()->json([
                            'message' => "{$service->name} is not available at that time on {$svcDate->toDateString()}.",
                        ], 422);
                    }
                }
            } elseif ($isAccommodation) {
                $checkIn  = !empty($svc['check_in'])  ? Carbon::parse($svc['check_in'])  : null;
                $checkOut = !empty($svc['check_out']) ? Carbon::parse($svc['check_out']) : null;
                if ($checkIn && ($checkIn->lt($startDate) || $checkIn->gt($endDate))) {
                    return response()->json([
                        'message' => "{$service->name}'s check-in must fall within {$startDate->toDateString()} to {$endDate->toDateString()}.",
                    ], 422);
                }
                if ($checkOut && ($checkOut->lt($startDate) || $checkOut->gt($endDate->copy()->addDay()))) {
                    return response()->json([
                        'message' => "{$service->name}'s check-out must fall within {$startDate->toDateString()} to {$endDate->copy()->addDay()->toDateString()} (check-out may be the day after your last day).",
                    ], 422);
                }
                // Checks every night of the stay, not just check-in —
                // same reasoning as ServiceOnlyBookingController::store(),
                // since a multi-night stay could otherwise silently
                // double-book night 2 or 3.
                if ($checkIn && $checkOut) {
                    $nightCursor = $checkIn->copy();
                    while ($nightCursor->lt($checkOut)) {
                        if (!ServiceAvailability::isAvailable($service->id, $nightCursor->toDateString())) {
                            return response()->json([
                                'message' => "{$service->name} is not available on {$nightCursor->toDateString()}.",
                            ], 422);
                        }
                        $nightCursor->addDay();
                    }
                }
            } else {
                // Plain service (neither transport nor accommodation)
                // — a single `date` within the trip range, checked
                // against availability the same as transport's date,
                // just without the "can extend one day past end_date"
                // allowance transport specifically gets.
                if (!empty($svc['date'])) {
                    $svcDate = Carbon::parse($svc['date']);
                    if ($svcDate->lt($startDate) || $svcDate->gt($endDate)) {
                        return response()->json([
                            'message' => "{$service->name}'s date must fall within {$startDate->toDateString()} to {$endDate->toDateString()}.",
                        ], 422);
                    }
                    if (!ServiceAvailability::isAvailable($service->id, $svcDate->toDateString())) {
                        return response()->json([
                            'message' => "{$service->name} is not available on {$svcDate->toDateString()}.",
                        ], 422);
                    }
                }
            }
        }

        // ── Pricing ──────────────────────────────────────────────
        // No separate guide_rate x hours charge — guide_rate is
        // specifically Package's own overtime rate, not a general fee;
        // the guide's compensation for a custom tour comes entirely
        // from the itinerary rate below, which covers both their time
        // and the attraction-visiting service as one flat daily charge.
        //
        // Admin-configurable — set via the Tour Guide admin list's own
        // "Set Daily Rate" button, stored in the generic settings
        // table. Falls back to the old flat ₱500/day if never set.
        $itineraryRatePerDay = (float) Setting::get('custom_tour_daily_rate', self::ITINERARY_RATE_PER_DAY);
        $itineraryTotal = $itineraryRatePerDay * $totalDays;

        $servicesTotal = 0;
        foreach ($services as $svc) {
            $service = Service::find($svc['service_id']);
            if (!$service) continue;
            $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
            $isAccommodation = (int) $service->category_id === 23;

            if ($isTransport) {
                // Real distance-based fare, matching
                // ServiceOnlyBookingController::store() exactly —
                // distance_km is now required and validated above, so
                // this is never silently undercharged.
                $servicesTotal += $service->computeTransportFare((float) $svc['distance_km']) ?? 0;
            } elseif ($isAccommodation) {
                // FIX: previously used a flat, un-multiplied price
                // regardless of how many nights the stay actually was
                // — a 5-night stay was charged the same as 1 night.
                // Matches ServiceOnlyBookingController::store()'s own
                // price × nights pattern, computed from THIS service's
                // own check_in/check_out (not the trip's overall
                // totalDays, which could differ from this one
                // service's own, possibly shorter, stay within it).
                $nights = 1;
                if (!empty($svc['check_in']) && !empty($svc['check_out'])) {
                    $nights = max(1, Carbon::parse($svc['check_in'])->diffInDays(Carbon::parse($svc['check_out'])));
                }
                $servicesTotal += (float) ($service->price ?? 0) * $nights;
            } else {
                $servicesTotal += (float) ($service->price ?? 0);
            }
        }

        $totalPrice = round($itineraryTotal + $servicesTotal, 2);

        // Flat, deduplicated list of every attraction across all days —
        // kept for any existing code that reads spot_ids directly
        // (e.g. a simple "X spots" count display). The real per-day
        // breakdown lives only in the new 'itinerary' column.
        $allSpotIds = collect($validated['days'])
            ->pluck('spot_ids')
            ->flatten()
            ->unique()
            ->values()
            ->all();

        $booking = TourGuideBooking::create([
            'id'            => Str::uuid(),
            'booking_type'  => 'custom',
            'tourist_id'    => Auth::id(),
            'tour_guide_id' => $guideId,
            'booking_date'  => $startDate->toDateString(),
            'end_date'      => $endDate->toDateString(),
            'spot_ids'      => $allSpotIds,
            'itinerary'     => $validated['days'],
            'services'      => !empty($services) ? array_map(fn($s) => $s['service_id'], $services) : null,
            'group_size'    => $validated['group_size'],
            'meeting_point' => $validated['meeting_point'] ?? null,
            'notes'         => $validated['notes'] ?? null,
            'guide_rate'    => $guide->guide_rate ?? 0,
            'total_price'   => $totalPrice,
            'status'        => 'pending',
            'is_archived'   => false,
        ]);

        // The day-by-day itinerary is written straight to the column
        // instead of relying on mass-assignment above: if the
        // TourGuideBooking model doesn't list 'itinerary' in $fillable,
        // create() silently drops it and the booking is left with only
        // the flat spot_ids — which is why the tourist's screen showed
        // "Spot 1, Spot 2…" with no days. Idempotent when the model
        // does save it (same JSON either way).
        DB::table($booking->getTable())
            ->where('id', $booking->id)
            ->update(['itinerary' => json_encode($validated['days'])]);

        // Starts the guide's 12-hour response window and tells the guide a
        // request has arrived (otherwise they'd only find it by opening the app).
        $this->restartApprovalClocks($booking);

        // ── Wire services into the same provider approval flow
        // service_only bookings already use — one independent status
        // row per service, so each provider approves/rejects only
        // their own piece. Without this, a service attached to a
        // custom booking would just sit as a plain id with no way for
        // any provider to ever see or act on it.
        //
        // FIX: iterates over $services (the original request array,
        // which has each service's own date/check_in/check_out) rather
        // than $serviceModels (a flat list of Service objects with no
        // link back to that per-service date data) — looping over
        // $serviceModels here would have created every row with no
        // date saved at all, the exact bug this was built to fix.
        foreach ($services as $svc) {
            $service = collect($serviceModels)->firstWhere('id', $svc['service_id']);
            if (!$service) continue;

            BookingServiceStatus::create([
                'booking_id'        => $booking->id,
                'service_id'        => $service->id,
                'status'            => 'pending',
                'service_date'      => $svc['date'] ?? null,
                'service_time'      => $svc['time'] ?? null,
                'service_distance_km'    => $svc['distance_km'] ?? null,
                'service_meeting_point'  => $svc['meeting_point'] ?? null,
                'service_check_in'  => $svc['check_in'] ?? null,
                'service_check_out' => $svc['check_out'] ?? null,
            ]);

            if ($service->provider_id) {
                DB::table('notifications')->insert([
                    'id'           => Str::uuid(),
                    'user_id'      => $service->provider_id,
                    'title'        => '🔔 New Booking Request!',
                    'message'      => "{$service->name} was requested as part of a custom tour booking. Please review it.",
                    'type'         => 'booking',
                    'related_type' => 'booking',
                    'related_id'   => $booking->id,
                    'is_read'      => false,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }
        }

        return response()->json([
            'message' => 'Custom booking submitted — waiting for the guide to respond.',
            'data'    => $booking,
        ], 201);
    }

    // ── GET /api/bookings/custom/attraction-blocked-dates ───────
    // One request for the WHOLE trip range, same reasoning
    // availableGuides()/the mobile app's own guidesBlockedInRange()
    // already use — the itinerary step needs to gray out unavailable
    // attractions the moment the tourist switches which day they're
    // viewing, not fire a fresh request per day. Response shape:
    // { blocked_by_date: { "2026-10-01": { "<spot_id>": "reason" } } }
    // — a date with no blocked attractions is simply absent, so the
    // frontend can safely default to "nothing blocked" for it.
    public function attractionBlockedDatesInRange(Request $request)
    {
        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after_or_equal:start_date',
        ]);

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end   = Carbon::parse($validated['end_date'])->startOfDay();

        // Loaded once, checked in-memory per date below — isBlockedOn()
        // is a plain array scan, not a query, so this stays cheap even
        // across a 7-day range.
        $spots = TouristAttraction::active()->get();

        $blockedByDate = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
            $dateStr = $cursor->toDateString();
            foreach ($spots as $spot) {
                $block = $spot->isBlockedOn($cursor);
                if ($block) {
                    $blockedByDate[$dateStr] ??= [];
                    $blockedByDate[$dateStr][$spot->id] = $block['reason'] ?? 'Closed on this date';
                }
            }
        }

        return response()->json(['blocked_by_date' => $blockedByDate]);
    }

    // ── GET /api/bookings/custom/available-guides ──────────────
    // Same base query as the shared TouristBookingApiController::guides()
    // (role/is_active/is_archived), kept as its own copy here rather
    // than touching that shared file, per instruction — package
    // bookings must keep working exactly as they do today. Adds the
    // one thing that query doesn't do: excluding any guide with a
    // conflict on even a single day anywhere in the requested range.
    // ── GET /api/bookings/custom/itinerary-rate ─────────────────
    // The mobile app's own read access to the same admin-configurable
    // rate used in store()'s pricing above — needed so the booking
    // flow's live price preview (before ever submitting) reflects the
    // real, current rate rather than a stale hardcoded number.
    public function getItineraryRate()
    {
        return response()->json([
            'rate' => (float) Setting::get('custom_tour_daily_rate', self::ITINERARY_RATE_PER_DAY),
        ]);
    }

    // ── GET /api/bookings/custom/service-blocked-dates ──────────
    // One request for the whole trip range (same shape/reasoning as
    // attractionBlockedDatesInRange above): for every active service,
    // which dates are blocked. Transportation is split, since its
    // availability is per half-day — a date is only fully blocked when
    // both halves are; one blocked half is reported separately so the
    // app can still allow the other half. Non-transport services (and
    // accommodation nights) are blocked whenever ANY block exists that
    // day, matching ServiceAvailability::isAvailable() with no period.
    // A service with nothing blocked is simply absent from the result.
    public function serviceBlockedDatesInRange(Request $request)
    {
        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after_or_equal:start_date',
        ]);

        $start = Carbon::parse($validated['start_date'])->toDateString();
        $end   = Carbon::parse($validated['end_date'])->toDateString();

        $services = Service::where('is_active', true)
            ->where('status', 'approved')   // pending/rejected transport can't be booked
            ->where('is_archived', false)
            ->get(['id', 'base_fare', 'price_per_km']);

        // One query for every blocked row in range, grouped in memory
        // — not a query per service per date.
        $rows = ServiceAvailability::where('status', 'blocked')
            ->whereBetween('date', [$start, $end])
            ->whereIn('service_id', $services->pluck('id'))
            ->get()
            ->groupBy('service_id');

        $result = [];
        foreach ($services as $service) {
            $svcRows = $rows->get($service->id);
            if (!$svcRows || $svcRows->isEmpty()) continue;

            $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
            $blocked = []; $morning = []; $afternoon = [];

            foreach ($svcRows->groupBy(fn($r) => $r->date->toDateString()) as $dateStr => $dayRows) {
                if (!$isTransport) { $blocked[] = $dateStr; continue; }

                $full = $dayRows->contains(fn($r) => $r->period === null || $r->period === 'full_day');
                $m    = $dayRows->contains(fn($r) => $r->period === 'morning');
                $a    = $dayRows->contains(fn($r) => $r->period === 'afternoon');

                if ($full || ($m && $a)) $blocked[]   = $dateStr;
                elseif ($m)              $morning[]   = $dateStr;
                elseif ($a)              $afternoon[] = $dateStr;
            }

            $result[$service->id] = [
                'blocked'           => $blocked,
                'morning_blocked'   => $morning,
                'afternoon_blocked' => $afternoon,
            ];
        }

        // (object) so an empty result serializes as {} not [].
        return response()->json(['services' => (object) $result]);
    }

    public function availableGuides(Request $request)
    {
        $validated = $request->validate([
            'booking_date' => 'required|date',
            'end_date'     => 'required|date|after_or_equal:booking_date',
        ]);

        $startDate = Carbon::parse($validated['booking_date'])->startOfDay();
        $endDate   = Carbon::parse($validated['end_date'])->startOfDay();

        $guideRows = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->where('is_archived', false)
            ->get();

        // ONE query for every guide blocked on any day in the range (was one
        // availability query per guide per day), then filter in memory.
        $blockedIds = Availability::where('status', 'blocked')
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->pluck('user_id')
            ->unique()
            ->flip();
        $guideRows = $guideRows->reject(fn ($g) => $blockedIds->has($g->id))->values();

        $ids = $guideRows->pluck('id');

        // Two grouped queries for ALL guides (was two queries per guide).
        $bookingModel = new TourGuideBooking;
        $bookingTable = $bookingModel->getTable();
        $ratingTable  = (new TourGuideRating)->getTable();
        $softDeletes  = in_array(
            \Illuminate\Database\Eloquent\SoftDeletes::class,
            class_uses_recursive($bookingModel)
        );

        $ratingQ = TourGuideRating::query()
            ->join($bookingTable, "$bookingTable.id", '=', "$ratingTable.booking_id")
            ->whereIn("$bookingTable.tour_guide_id", $ids);
        if ($softDeletes) $ratingQ->whereNull("$bookingTable.deleted_at");
        $avgByGuide = $ratingQ
            ->groupBy("$bookingTable.tour_guide_id")
            ->selectRaw("$bookingTable.tour_guide_id as gid, AVG($ratingTable.rating) as avg_rating")
            ->pluck('avg_rating', 'gid');

        $toursByGuide = TourGuideBooking::whereIn('tour_guide_id', $ids)
            ->where('status', 'completed')
            ->groupBy('tour_guide_id')
            ->selectRaw('tour_guide_id, COUNT(*) as c')
            ->pluck('c', 'tour_guide_id');

        $guides = $guideRows->map(function ($g) use ($avgByGuide, $toursByGuide) {
            $avgRating = $avgByGuide[$g->id] ?? null;
            return [
                'id'          => $g->id,
                'full_name'   => $g->full_name,
                'email'       => $g->email,
                'phone'       => $g->phone ?? null,
                'bio'         => $g->bio ?? null,
                'avatar_url'  => $g->avatar_url ?? null,
                'guide_rate'  => (float) ($g->guide_rate ?? 0),
                'avg_rating'  => $avgRating ? round((float) $avgRating, 1) : null,
                'total_tours' => (int) ($toursByGuide[$g->id] ?? 0),
            ];
        })->values();

        return response()->json(['data' => $guides]);
    }

    // Run right before a payment link is created: every attached service must
    // still be switched on and still free on its own booked date/time. Reads the
    // dates saved on each service row. Returns plain-language problems; empty
    // means safe to pay.
    private function servicePaymentBlockers(TourGuideBooking $booking): array
    {
        $problems = [];
        $rows = BookingServiceStatus::where('booking_id', $booking->id)->get();
        $servicesById = Service::whereIn('id', $rows->pluck('service_id'))->get()->keyBy('id');

        foreach ($rows as $row) {
            $service = $servicesById->get($row->service_id);
            if (!$service || !$service->is_active || $service->status !== 'approved' || $service->is_archived) {
                $problems[] = ($service?->name ?? 'A service') . ' is no longer available.';
                continue;
            }

            if ($row->service_check_in && $row->service_check_out) {
                $night = Carbon::parse($row->service_check_in)->startOfDay();
                $end   = Carbon::parse($row->service_check_out)->startOfDay();
                while ($night->lt($end)) {
                    if (!ServiceAvailability::isAvailable($service->id, $night->toDateString())) {
                        $problems[] = "{$service->name} is no longer available on {$night->toDateString()}.";
                        break;
                    }
                    $night->addDay();
                }
            } elseif ($row->service_date) {
                $date = Carbon::parse($row->service_date)->toDateString();
                if (!ServiceAvailability::isAvailable($service->id, $date, $this->derivePeriod($service, $row->service_time))) {
                    $problems[] = "{$service->name} is no longer available on {$date}.";
                }
            }
        }

        return $problems;
    }

    // ── POST /api/bookings/custom/{id}/payment-link ────────────
    // Dedicated to custom bookings, deliberately separate from the
    // shared TouristBookingApiController::createPaymentLink() — that
    // one only allows status IN ('pending','approved'), but this new
    // flow's post-guide-approval status is 'accepted', a real mismatch
    // that would otherwise silently block every payment attempt.
    // Mirrors ServiceOnlyBookingController's own dedicated payment
    // endpoints, both in why this exists and in charging only the 20%
    // downpayment, never the full total.
    public function createPaymentLink(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->where('status', 'accepted')
            ->firstOrFail();

        // The guide has accepted (status = 'accepted'), but every
        // add-on service also needs ITS provider's approval before any
        // money is taken — otherwise the tourist could pay a downpayment
        // for a service that was never confirmed (or was declined).
        $notApproved = BookingServiceStatus::where('booking_id', $booking->id)
            ->where('status', '!=', 'approved')
            ->count();
        if ($notApproved > 0) {
            return response()->json([
                'message' => $notApproved === 1
                    ? 'One of your services is still waiting for its provider to approve it, so you can\'t pay yet.'
                    : "{$notApproved} of your services are still waiting for their providers to approve them, so you can't pay yet.",
            ], 422);
        }

        // An approved service can still be switched off, or have its date
        // blocked, before the tourist pays. Check again BEFORE taking money.
        $svcProblems = $this->servicePaymentBlockers($booking);
        if (!empty($svcProblems)) {
            return response()->json([
                'message' => implode(' ', $svcProblems) . ' You have not been charged. Please contact the admin so it can be replaced before you pay.',
            ], 422);
        }

        // First to pay keeps the guide: nothing is blocked until someone
        // pays, so several tourists can hold an accepted request for the
        // same days. Check the guide is still free on every day of the
        // tour BEFORE taking any money.
        // A guide who has since been switched off or archived can't be paid either.
        $guideRow = User::find($booking->tour_guide_id);
        if (!$guideRow || !$guideRow->is_active || ($guideRow->is_archived ?? false)) {
            return response()->json([
                'message' => 'Your guide is no longer available. You have not been charged. Please choose another guide before you pay.',
            ], 422);
        }

        $gStart = Carbon::parse($booking->booking_date)->startOfDay();
        $gEnd   = Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay();
        // One query for the whole range instead of one per day.
        $taken = Availability::where('user_id', $booking->tour_guide_id)
            ->where('status', 'blocked')
            ->whereBetween('date', [$gStart->toDateString(), $gEnd->toDateString()])
            ->orderBy('date')
            ->get(['date'])
            ->map(fn ($r) => Carbon::parse($r->date)->toDateString())
            ->unique()->values()->all();
        if (!empty($taken)) {
            return response()->json([
                'message' => 'Your guide is no longer available on: ' . implode(', ', $taken) . '. Another tourist booked them first — please make a new booking with a different guide or dates.',
            ], 422);
        }

        $downpayment = round((float) $booking->total_price * self::DOWNPAYMENT_RATE, 2);

        try {
            $paymongo = new PayMongoService();
            $link = $paymongo->createPaymentLink(
                bookingId:   $booking->id,
                amount:      $downpayment,
                description: '20% Downpayment: Custom Tour',
            );

            $booking->update([
                'paymongo_link_id'   => $link['link_id'],
                'paymongo_reference' => $link['reference'],
            ]);

            return response()->json([
                'checkout_url'   => $link['checkout_url'],
                'reference'      => $link['reference'],
                'link_id'        => $link['link_id'],
                'downpayment'    => $downpayment,
                'total_price'    => (float) $booking->total_price,
                'net_amount'     => $link['net_amount'],
                'charged_amount' => $link['charged_amount'],
                'fee_amount'     => $link['fee_amount'],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create payment link: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ── POST /api/bookings/custom/{id}/check-payment ────────────
    public function checkPaymentStatus(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->firstOrFail();

        if ($booking->status === 'paid') {
            return response()->json(['status' => 'paid', 'already_paid' => true]);
        }

        if (!$booking->paymongo_link_id) {
            return response()->json(['status' => $booking->status, 'already_paid' => false]);
        }

        try {
            $paymongo = new PayMongoService();
            $details  = $paymongo->getLinkDetails($booking->paymongo_link_id);
            $status   = $details['status'];

            if ($status === 'paid') {
                // Nothing is blocked before this point — neither the
                // guide's days nor any service's dates — so an accepted
                // but unpaid request never holds anyone's calendar (a
                // guide or provider who never gets paid shouldn't have
                // theirs blocked). Payment confirmed: lock in every
                // service's dates and the guide's whole range.
                $this->blockServicesForBooking($booking);
                $this->lockInGuideForBooking($booking);

                $booking->update([
                    'status'            => 'paid',
                    'payment_reference' => $booking->paymongo_reference,
                    'payment_method'    => $details['method'] ?? null,
                    'paid_at'           => now(),
                ]);

                DB::table('notifications')->insert([
                    'id'           => Str::uuid(),
                    'user_id'      => $booking->tour_guide_id,
                    'title'        => '💰 Downpayment Received!',
                    'message'      => 'The tourist paid the 20% downpayment for your custom tour booking.',
                    'type'         => 'payment',
                    'related_type' => 'booking',
                    'related_id'   => $booking->id,
                    'is_read'      => false,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }

            return response()->json([
                'status'       => $status === 'paid' ? 'paid' : $booking->status,
                'already_paid' => $status === 'paid',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Could not check payment status.',
                'status'  => $booking->status,
            ], 500);
        }
    }

    // Blocks each service attached to this custom booking on its own
    // specific date(s) — accommodation blocks every night of its stay,
    // transport blocks its single date. Reads back the dates saved in
    // store() (service_date / service_check_in / service_check_out),
    // the fix for the bug where those were previously validated but
    // never actually persisted anywhere.
    // Made public (was private) so handlePaymongoWebhook() in
    // TouristBookingApiController can reuse this exact logic for
    // webhook-driven payment confirmation — same reasoning
    // ServiceOnlyBookingController::blockProvidersForBooking() already
    // documents for itself.
    public function blockServicesForBooking(TourGuideBooking $booking): void
    {
        $rows = BookingServiceStatus::where('booking_id', $booking->id)->get();
        if ($rows->isEmpty()) return;

        foreach ($rows as $row) {
            if ($row->service_check_in && $row->service_check_out) {
                $cursor = Carbon::parse($row->service_check_in);
                $end    = Carbon::parse($row->service_check_out);
                while ($cursor->lt($end)) {
                    ServiceAvailability::block($row->service_id, $cursor->toDateString());
                    $cursor->addDay();
                }
            } elseif ($row->service_date) {
                // FIX: previously blocked the whole day regardless of
                // service type — a transport service booked only for
                // its morning half would incorrectly block the
                // afternoon too, matching the same bug just fixed in
                // store()'s own validation check.
                $service = Service::find($row->service_id);
                $period = $service ? $this->derivePeriod($service, $row->service_time) : null;
                ServiceAvailability::block($row->service_id, Carbon::parse($row->service_date)->toDateString(), $period);
            }
        }
    }

    // What one add-on service cost, from its own saved row — the same
    // formulas store() charged with (price x nights for a stay, base
    // fare + per-km x route distance for transport, plain price
    // otherwise). Used to take a removed service back out of the total.
    private function serviceCostFromRow(Service $service, BookingServiceStatus $row): float
    {
        $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
        if ($isTransport) {
            return (float) ($service->computeTransportFare((float) ($row->service_distance_km ?? 0)) ?? 0);
        }
        if ((int) $service->category_id === 23) {
            $nights = 1;
            if ($row->service_check_in && $row->service_check_out) {
                $nights = max(1, Carbon::parse($row->service_check_in)->diffInDays(Carbon::parse($row->service_check_out)));
            }
            return (float) ($service->price ?? 0) * $nights;
        }
        return (float) ($service->price ?? 0);
    }

    // ── POST /api/bookings/custom/{id}/remove-service ───────────
    // The way out when a provider declines (or simply hasn't answered)
    // a service: drop it from the tour and take its cost off the total,
    // instead of the booking being stuck unable to ever be paid. An
    // already-approved service can't be removed — its provider has
    // committed to it.
    public function removeService(Request $request, string $id)
    {
        $validated = $request->validate(['service_id' => 'required|string']);

        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->whereIn('status', ['pending', 'accepted', 'rejected'])
            ->firstOrFail();

        $row = BookingServiceStatus::where('booking_id', $booking->id)
            ->where('service_id', $validated['service_id'])
            ->firstOrFail();

        // An approved service is normally locked in — unless it has since become
        // unavailable (archived, switched off or blocked), when the tourist must
        // be able to drop it rather than be stuck with an unpayable booking.
        if ($row->status === 'approved') {
            $gone = collect(BookingBlockers::forBooking($booking))
                ->contains(fn($i) => $i['kind'] === 'service' && $i['id'] === $row->service_id);
            if (!$gone) {
                return response()->json([
                    'message' => 'This service was already approved by its provider, so it can\'t be removed now.',
                ], 422);
            }
        }

        $service   = Service::find($row->service_id);
        $removed   = $service ? $this->serviceCostFromRow($service, $row) : 0.0;
        $remaining = collect($booking->services ?? [])
            ->reject(fn($sid) => $sid === $row->service_id)
            ->values()
            ->all();

        if (in_array($row->status, ['pending', 'approved'], true)) {
            Notify::providerServiceRemoved($booking, $row->service_id);
        }
        $row->delete();
        $booking->update([
            'services'    => empty($remaining) ? null : $remaining,
            'total_price' => max(0, round((float) $booking->total_price - $removed, 2)),
        ]);
        $this->syncCustomStatus($booking);

        return response()->json([
            'message' => 'Service removed from your tour.',
            'data'    => ['id' => $booking->id, 'total_price' => (float) $booking->fresh()->total_price],
        ]);
    }

    // The same schedule rules store() enforces when a service is first
    // booked, applied to ONE service — used when a declined service is
    // edited and resubmitted. Returns an error message, or null if valid.
    private function scheduleError(Service $service, array $svc, Carbon $startDate, Carbon $endDate): ?string
    {
        $isTransport     = $service->base_fare !== null || $service->price_per_km !== null;
        $isAccommodation = (int) $service->category_id === 23;
        // A ride or a check-out may fall the day after the tour's last day.
        $lastPickable    = $endDate->copy()->addDay();

        if ($isTransport) {
            if (empty($svc['distance_km'])) return "A route must be picked for {$service->name}.";
            if (empty($svc['date']) || empty($svc['time'])) return "Pick a date and departure time for {$service->name}.";
            $d = Carbon::parse($svc['date'])->startOfDay();
            if ($d->lt($startDate) || $d->gt($lastPickable)) {
                return "{$service->name}'s date must fall within {$startDate->toDateString()} to {$lastPickable->toDateString()}.";
            }
            if (!ServiceAvailability::isAvailable($service->id, $d->toDateString(), $this->derivePeriod($service, $svc['time']))) {
                return "{$service->name} is not available at that time on {$d->toDateString()}.";
            }
            return null;
        }

        if ($isAccommodation) {
            if (empty($svc['check_in']) || empty($svc['check_out'])) {
                return "Pick check-in and check-out dates for {$service->name}.";
            }
            $in  = Carbon::parse($svc['check_in'])->startOfDay();
            $out = Carbon::parse($svc['check_out'])->startOfDay();
            if ($in->lt($startDate) || $in->gt($endDate)) {
                return "{$service->name}'s check-in must fall within {$startDate->toDateString()} to {$endDate->toDateString()}.";
            }
            if ($out->lte($in) || $out->gt($lastPickable)) {
                return "{$service->name}'s check-out must be after check-in and no later than {$lastPickable->toDateString()}.";
            }
            for ($n = $in->copy(); $n->lt($out); $n->addDay()) {
                if (!ServiceAvailability::isAvailable($service->id, $n->toDateString())) {
                    return "{$service->name} is not available on {$n->toDateString()}.";
                }
            }
            return null;
        }

        if (empty($svc['date'])) return "Pick a date for {$service->name}.";
        $d = Carbon::parse($svc['date'])->startOfDay();
        if ($d->lt($startDate) || $d->gt($endDate)) {
            return "{$service->name}'s date must fall within {$startDate->toDateString()} to {$endDate->toDateString()}.";
        }
        if (!ServiceAvailability::isAvailable($service->id, $d->toDateString())) {
            return "{$service->name} is not available on {$d->toDateString()}.";
        }
        return null;
    }

    // ── POST /api/bookings/custom/{id}/resubmit-service ─────────
    // Sends a DECLINED service back to the same provider, optionally
    // with a new date/time/route (fields left out keep their old
    // value). Re-checks availability, re-prices just that service
    // inside the booking's total, resets it to pending, and tells the
    // provider. Mirrors what service-only's resubmit does.
    public function resubmitService(Request $request, string $id)
    {
        $v = $request->validate([
            'service_id'    => 'required|string',
            'date'          => 'nullable|date',
            'time'          => 'nullable|date_format:H:i',
            'check_in'      => 'nullable|date',
            'check_out'     => 'nullable|date',
            'distance_km'   => 'nullable|numeric|min:0',
            'meeting_point' => 'nullable|string|max:1000',
        ]);

        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->whereIn('status', ['pending', 'accepted', 'rejected'])
            ->firstOrFail();

        $row = BookingServiceStatus::where('booking_id', $booking->id)
            ->where('service_id', $v['service_id'])
            ->firstOrFail();

        if ($row->status !== 'rejected') {
            return response()->json(['message' => 'Only a declined service can be resubmitted.'], 422);
        }

        $service   = Service::findOrFail($row->service_id);
        $startDate = Carbon::parse($booking->booking_date)->startOfDay();
        $endDate   = Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay();

        $new = [
            'service_date'          => $v['date']          ?? $row->service_date,
            'service_time'          => $v['time']          ?? $row->service_time,
            'service_check_in'      => $v['check_in']      ?? $row->service_check_in,
            'service_check_out'     => $v['check_out']     ?? $row->service_check_out,
            'service_distance_km'   => $v['distance_km']   ?? $row->service_distance_km,
            'service_meeting_point' => $v['meeting_point'] ?? $row->service_meeting_point,
        ];

        $error = $this->scheduleError($service, [
            'date'        => $new['service_date'],
            'time'        => $new['service_time'],
            'check_in'    => $new['service_check_in'],
            'check_out'   => $new['service_check_out'],
            'distance_km' => $new['service_distance_km'],
        ], $startDate, $endDate);

        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        // Swap this one service's old cost for its new cost inside the
        // total, leaving the itinerary charge and other services alone.
        $oldCost = $this->serviceCostFromRow($service, $row);
        $row->forceFill($new);
        $newCost = $this->serviceCostFromRow($service, $row);

        $row->forceFill([
            'status'           => 'pending',
            'rejection_reason' => null,
            'was_resubmitted'  => true,
        ])->save();

        $booking->update([
            'total_price' => max(0, round((float) $booking->total_price - $oldCost + $newCost, 2)),
        ]);
        $this->syncCustomStatus($booking);

        if ($service->provider_id) {
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $service->provider_id,
                'title'        => '🔁 Booking Resubmitted',
                'message'      => "{$service->name}: the tourist updated their details and resubmitted this request. Please review it again.",
                'type'         => 'booking',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        return response()->json([
            'message' => 'Sent back to the provider for another look.',
            'data'    => ['id' => $booking->id, 'total_price' => (float) $booking->fresh()->total_price],
        ]);
    }

    // Locks in the guide once the tourist has actually PAID: blocks every
    // day of the tour on their calendar, then rejects any other custom
    // request to the same guide for overlapping days that hasn't been
    // paid — first to pay keeps the guide. Public because the PayMongo
    // webhook (TouristBookingApiController) confirms payments too.
    public function lockInGuideForBooking(TourGuideBooking $booking): void
    {
        if (!$booking->tour_guide_id) return;

        $start = Carbon::parse($booking->booking_date)->startOfDay();
        $end   = Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay();

        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            Availability::block($booking->tour_guide_id, $d->toDateString());
        }

        // Only unpaid custom requests — never a paid booking, and never a
        // package (those are paid before the guide even sees them).
        $others = TourGuideBooking::where('tour_guide_id', $booking->tour_guide_id)
            ->where('id', '!=', $booking->id)
            ->where('booking_type', 'custom')
            ->whereIn('status', ['pending', 'accepted'])
            ->get();

        foreach ($others as $other) {
            $oStart = Carbon::parse($other->booking_date)->startOfDay();
            $oEnd   = Carbon::parse($other->end_date ?? $other->booking_date)->startOfDay();
            if ($oStart->gt($end) || $oEnd->lt($start)) continue;   // no overlap

            // Only the GUIDE part is lost — that tour's other parts stay as they are.
            $this->setGuideStatus($other, 'rejected', 'Your guide was booked and paid for by another tourist on these dates. Please choose another guide.', false);
            $this->syncCustomStatus($other);

            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $other->tourist_id,
                'title'        => '❌ Guide no longer available',
                'message'      => 'Your guide was booked and paid for by another tourist on those dates. Open your booking to choose another guide — your itinerary and services are kept.',
                'type'         => 'booking',
                'related_type' => 'booking',
                'related_id'   => $other->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }
    }

    // ── The guide is ONE PART of a custom tour ──────────────────
    // A custom tour is the guide plus each add-on service, and every part is
    // approved or rejected on its own. The guide's decision lives in
    // guide_status (pending / accepted / rejected); each service's on its own
    // row. The tour's overall status is worked out from ALL of them
    // (syncCustomStatus) — so a guide saying no does not reject the whole tour
    // while other parts are still pending or approved.
    public function setGuideStatus(TourGuideBooking $booking, string $state, ?string $reason = null, bool $tellTourist = true): void
    {
        DB::table($booking->getTable())
            ->where('id', $booking->id)
            ->update([
                'guide_status'     => $state,
                // A reason only belongs to a rejection.
                'rejection_reason' => $state === 'rejected' ? $reason : null,
                'updated_at'       => now(),
            ]);
        $booking->refresh();

        // The tourist hears about the guide's answer (the swap flow tells them itself).
        if ($tellTourist && in_array($state, ['accepted', 'rejected'], true)) {
            try {
                $guide = \App\Models\User::find($booking->tour_guide_id);
                $who   = $guide->full_name ?? $guide->name ?? 'Your guide';
                if ($state === 'accepted') {
                    Notify::to($booking->tourist_id, '✅ Guide accepted',
                        "{$who} accepted your custom tour (" . Notify::when($booking) . ').', $booking->id);
                    // Guide was the last one outstanding -> it's time to pay.
                    if (!BookingServiceStatus::where('booking_id', $booking->id)->where('status', '!=', 'approved')->exists()) {
                        Notify::to($booking->tourist_id, '💳 Ready to pay',
                            'Your guide and every provider have approved your custom tour. You can now pay the 20% downpayment within 48 hours.', $booking->id);
                    }
                } else {
                    Notify::to($booking->tourist_id, '❌ Guide declined',
                        "{$who} declined your custom tour" . ($reason ? ": {$reason}" : '.') . ' Open your booking to choose another guide or cancel.', $booking->id);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Guide decision notify failed: ' . $e->getMessage());
            }
        }
    }

    // The tour's overall status while it is still being decided (before payment):
    //   guide rejected AND every service rejected (or there are none) -> 'rejected'
    //   guide accepted                                                 -> 'accepted'
    //   anything else (something still pending, or a mix)              -> 'pending'
    // A mix stays 'pending' until the 12-hour rule settles what is unanswered,
    // or the tourist fixes the rejected parts. Paid / completed / cancelled
    // tours are never touched.
    public function syncCustomStatus(TourGuideBooking $booking): void
    {
        $booking->refresh();
        if ($booking->booking_type !== 'custom') {
            return;
        }

        // Any change to any part (a provider approving a service, a guide declining,
        // a swap, an auto-reject…) is activity on the tour — bump its updated time so
        // the "latest updated first" lists (New) reflect it. Without this the
        // booking's own updated_at only moved when the OVERALL status changed.
        DB::table($booking->getTable())->where('id', $booking->id)->update(['updated_at' => now()]);

        // PAID: the tour becomes Completed only when the guide's part AND every
        // service are completed — each part is completed on its own (the guide
        // in their app or by the admin, each service by the admin). Completing
        // one part must not complete the whole tour while the others are open.
        if ($booking->status === 'paid') {
            $allDone = ($booking->guide_status ?? '') === 'completed'
                && BookingServiceStatus::where('booking_id', $booking->id)
                    ->where('status', '!=', 'completed')
                    ->doesntExist();

            if ($allDone) {
                DB::table($booking->getTable())
                    ->where('id', $booking->id)
                    ->update(['status' => 'completed', 'updated_at' => now()]);
                $booking->refresh();

                // The tourist is told — and can rate their guide — only now.
                DB::table('notifications')->insert([
                    'id'           => Str::uuid(),
                    'user_id'      => $booking->tourist_id,
                    'title'        => '🎉 Tour Completed!',
                    'message'      => 'Your Custom Tour is complete. Tap here to rate your guide!',
                    'type'         => 'rating',
                    'related_type' => 'booking',
                    'related_id'   => $booking->id,
                    'is_read'      => false,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }
            return;
        }

        if (!in_array($booking->status, ['pending', 'accepted', 'rejected'], true)) {
            return;
        }

        $guide = $booking->guide_status ?? 'pending';
        $allServicesRejected = BookingServiceStatus::where('booking_id', $booking->id)
            ->where('status', '!=', 'rejected')
            ->doesntExist();

        $new = ($guide === 'rejected' && $allServicesRejected) ? 'rejected'
            : ($guide === 'accepted' ? 'accepted' : 'pending');

        if ($new !== $booking->status) {
            DB::table($booking->getTable())
                ->where('id', $booking->id)
                ->update(['status' => $new, 'updated_at' => now()]);
            $booking->refresh();
        }
    }

    // (Re)starts the 12-hour response windows for a custom tour that has
    // just been sent to its guide — created, resubmitted, or handed to a
    // different guide — and tells that guide a request is waiting. The
    // guide's clock runs from guide_requested_at; each pending service's
    // from its own updated_at, bumped here because providers can't see a
    // tour while it is rejected, so they must not be timed out for it.
    // Public: the generic whole-booking resubmit calls it too.
    public function restartApprovalClocks(TourGuideBooking $booking): void
    {
        DB::table($booking->getTable())
            ->where('id', $booking->id)
            ->update(['guide_requested_at' => now(), 'guide_status' => 'pending']);

        DB::table('booking_service_statuses')
            ->where('booking_id', $booking->id)
            ->where('status', 'pending')
            ->update(['updated_at' => now()]);

        if ($booking->tour_guide_id) {
            $start = Carbon::parse($booking->booking_date);
            $end   = Carbon::parse($booking->end_date ?? $booking->booking_date);
            $when  = $start->eq($end)
                ? $start->format('M d, Y')
                : $start->format('M d') . ' – ' . $end->format('M d, Y');

            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $booking->tour_guide_id,
                'title'        => '🗺️ New Custom Tour Request',
                'message'      => "You have a custom tour request for {$when}. Please accept or reject it within 12 hours — it is rejected automatically if there is no answer.",
                'type'         => 'booking',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }
    }

    // ── POST /api/bookings/custom/{id}/change-guide ─────────────
    // For a tour the guide rejected (or never answered — auto-rejected):
    // hand it to a DIFFERENT guide, keeping the itinerary and services.
    // The guide can be changed but never removed — a custom tour without
    // a guide isn't a custom tour.
    public function changeGuide(Request $request, string $id)
    {
        $validated = $request->validate(['tour_guide_id' => 'required|string']);

        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->whereIn('status', ['pending', 'accepted', 'rejected'])
            ->firstOrFail();

        // Normally only for a guide who rejected. Also allowed when the guide
        // accepted but has since become unavailable (taken by another tourist).
        if (($booking->guide_status ?? '') !== 'rejected' && !BookingBlockers::guideItem($booking)) {
            return response()->json(['message' => 'Your guide is still available for this tour.'], 422);
        }

        if ($validated['tour_guide_id'] === $booking->tour_guide_id) {
            return response()->json([
                'message' => 'That is the same guide — use Resubmit to send it to them again.',
            ], 422);
        }

        $guide = User::find($validated['tour_guide_id']);
        if (!$guide || $guide->role !== 'tour_guide' || !$guide->is_active || ($guide->is_archived ?? false)) {
            return response()->json(['message' => 'That guide is not available.'], 422);
        }

        $start   = Carbon::parse($booking->booking_date)->startOfDay();
        $end     = Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay();
        $blocked = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if (!Availability::isAvailable($guide->id, $d->toDateString())) {
                $blocked[] = $d->toDateString();
            }
        }
        if (!empty($blocked)) {
            return response()->json([
                'message' => "{$guide->full_name} is not available on: " . implode(', ', $blocked) . '.',
            ], 422);
        }

        // The guide being replaced is told — unless they already said no themselves.
        $oldGuideId = $booking->tour_guide_id;
        $oldWasLive = in_array($booking->guide_status ?? '', ['pending', 'accepted'], true);
        $oldWhen    = Notify::when($booking);

        $booking->update([
            'tour_guide_id'    => $guide->id,
            'guide_rate'       => $guide->guide_rate ?? 0,
            'rejection_reason' => null,
        ]);
        if ($oldWasLive && $oldGuideId && $oldGuideId !== $guide->id) {
            Notify::to($oldGuideId, '🔁 Tour reassigned',
                "The tourist chose another guide for the custom tour on {$oldWhen}. Your dates are free.", $booking->id);
        }
        $this->restartApprovalClocks($booking);   // guide part back to pending + 12h clock + tells the guide
        $this->syncCustomStatus($booking);

        return response()->json([
            'message' => "Sent to {$guide->full_name}.",
            'data'    => ['id' => $booking->id],
        ]);
    }

    // ── POST /api/bookings/custom/{id}/cancel ───────────────────
    // The tourist gives up on the whole custom tour. Only BEFORE payment:
    // nothing is blocked on anyone's calendar yet, so there is nothing to
    // release, and a paid tour has no refund path in the app.
    public function cancel(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->firstOrFail();

        if (!in_array($booking->status, ['pending', 'accepted', 'rejected'], true)) {
            return response()->json([
                'message' => $booking->status === 'cancelled'
                    ? 'This booking is already cancelled.'
                    : 'A booking that has been paid can no longer be cancelled.',
            ], 422);
        }

        // Tell the guide and every provider BEFORE the rows are deleted.
        Notify::guideCancelled($booking);
        Notify::providersCancelled($booking);

        $booking->update(['status' => 'cancelled']);
        BookingServiceStatus::where('booking_id', $booking->id)->delete();

        return response()->json(['message' => 'Booking cancelled.', 'data' => ['id' => $booking->id]]);
    }

    // ── POST /api/bookings/custom/{id}/add-service ──────────────
    // Adds a service to a tour that is still being decided — or, with
    // replace_service_id, SWAPS a declined/unanswered one for a different
    // service in one step. Same schedule rules and pricing as when the
    // tour was first booked; the new service starts pending with its own
    // provider and its own 12-hour window.
    public function addService(Request $request, string $id)
    {
        $v = $request->validate([
            'service_id'         => 'required|string',
            'replace_service_id' => 'nullable|string',
            'date'               => 'nullable|date',
            'time'               => 'nullable|date_format:H:i',
            'check_in'           => 'nullable|date',
            'check_out'          => 'nullable|date',
            'distance_km'        => 'nullable|numeric|min:0',
            'meeting_point'      => 'nullable|string|max:1000',
        ]);

        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->whereIn('status', ['pending', 'accepted', 'rejected'])
            ->firstOrFail();

        $service = Service::where('id', $v['service_id'])
            ->where('is_active', true)
            ->where('is_archived', false)
            ->first();
        if (!$service) {
            return response()->json(['message' => 'That service is not available.'], 422);
        }

        $replacingId = $v['replace_service_id'] ?? null;
        $oldRow      = null;
        if ($replacingId) {
            if ($replacingId === $service->id) {
                return response()->json(['message' => 'Use Edit & resubmit to change the same service.'], 422);
            }
            $oldRow = BookingServiceStatus::where('booking_id', $booking->id)
                ->where('service_id', $replacingId)
                ->firstOrFail();
            if ($oldRow->status === 'approved') {
                return response()->json(['message' => 'That service was already approved, so it cannot be swapped.'], 422);
            }

            // A swap replaces like with like — a ride for a ride, a stay for a
            // stay, another kind of service for another — which keeps the
            // one-ride / one-stay limit intact.
            $kindOf = fn($s) => ($s->base_fare !== null || $s->price_per_km !== null)
                ? 'ride'
                : ((int) $s->category_id === 23 ? 'stay' : 'service');
            $oldSvc = Service::find($oldRow->service_id);
            if ($oldSvc && $kindOf($oldSvc) !== $kindOf($service)) {
                return response()->json([
                    'message' => 'A swap has to be like for like — a ride for a ride, a stay for a stay, another service for another service.',
                ], 422);
            }
        }

        $keptIds = collect($booking->services ?? [])->reject(fn($sid) => $sid === $replacingId)->values();
        if ($keptIds->contains($service->id)) {
            return response()->json(['message' => 'That service is already part of your tour.'], 422);
        }

        // One ride and one stay at most — the same limit the booking screen enforces.
        $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
        $isAcc       = (int) $service->category_id === 23;
        $kept        = Service::whereIn('id', $keptIds)->get();
        if ($isTransport && $kept->contains(fn($s) => $s->base_fare !== null || $s->price_per_km !== null)) {
            return response()->json(['message' => 'Your tour already has a ride. Remove or swap it first.'], 422);
        }
        if ($isAcc && $kept->contains(fn($s) => (int) $s->category_id === 23)) {
            return response()->json(['message' => 'Your tour already has accommodation. Remove or swap it first.'], 422);
        }

        $startDate = Carbon::parse($booking->booking_date)->startOfDay();
        $endDate   = Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay();

        $fields = [
            'service_date'          => $v['date']          ?? null,
            'service_time'          => $v['time']          ?? null,
            'service_check_in'      => $v['check_in']      ?? null,
            'service_check_out'     => $v['check_out']     ?? null,
            'service_distance_km'   => $v['distance_km']   ?? null,
            'service_meeting_point' => $v['meeting_point'] ?? null,
        ];

        $error = $this->scheduleError($service, [
            'date'        => $fields['service_date'],
            'time'        => $fields['service_time'],
            'check_in'    => $fields['service_check_in'],
            'check_out'   => $fields['service_check_out'],
            'distance_km' => $fields['service_distance_km'],
        ], $startDate, $endDate);
        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        $tmp = new BookingServiceStatus();
        $tmp->forceFill($fields);
        $newCost = $this->serviceCostFromRow($service, $tmp);

        $oldCost = 0.0;
        if ($oldRow) {
            $oldService = Service::find($oldRow->service_id);
            $oldCost    = $oldService ? $this->serviceCostFromRow($oldService, $oldRow) : 0.0;
        }

        DB::transaction(function () use ($booking, $service, $fields, $oldRow, $keptIds, $newCost, $oldCost) {
            if ($oldRow) $oldRow->delete();

            BookingServiceStatus::create(array_merge($fields, [
                'booking_id' => $booking->id,
                'service_id' => $service->id,
                'status'     => 'pending',
            ]));

            $booking->update([
                'services'    => $keptIds->push($service->id)->values()->all(),
                'total_price' => max(0, round((float) $booking->total_price - $oldCost + $newCost, 2)),
            ]);
        });
        $this->syncCustomStatus($booking);

        if ($service->provider_id) {
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $service->provider_id,
                'title'        => '🔔 New Booking Request!',
                'message'      => "{$service->name} was requested as part of a custom tour booking. Please review it.",
                'type'         => 'booking',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        return response()->json([
            'message' => $oldRow ? "Swapped in {$service->name}." : "{$service->name} added to your tour.",
            'data'    => ['id' => $booking->id, 'total_price' => (float) $booking->fresh()->total_price],
        ]);
    }

    // ── POST /api/bookings/custom/{id}/rate-services ────────────
    // Rates the add-on SERVICES of a completed custom tour — one rating per
    // service. The guide is rated separately (POST /bookings/{id}/rate), so a
    // tourist can rate the guide AND each service. Some can be rated now and
    // the rest later; each service only once. Ratings land in the same
    // service_ratings table service-only bookings use, so they also show up
    // on that service's own reviews.
    public function rateServices(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'custom')
            ->first();

        // Say what is actually wrong, not "No query results for model …".
        if (!$booking) {
            return response()->json(['message' => 'Custom tour not found.'], 404);
        }
        if ($booking->status !== 'completed') {
            return response()->json(['message' => 'You can rate the services once the whole tour is completed.'], 422);
        }

        $validated = $request->validate([
            'ratings'              => 'required|array|min:1',
            'ratings.*.service_id' => 'required|string',
            'ratings.*.rating'     => 'required|integer|min:1|max:5',
            'ratings.*.comment'    => 'nullable|string|max:1000',
            'is_anonymous'         => 'nullable|boolean',
            'anonymous_name'       => 'nullable|string|max:100',
        ]);

        // Only services that were actually on this tour can be rated.
        $onTour = $booking->services ?? [];
        foreach ($validated['ratings'] as $r) {
            if (!in_array($r['service_id'], $onTour, true)) {
                return response()->json(['message' => 'One or more services in this rating are not part of this booking.'], 422);
            }
        }

        $ids = collect($validated['ratings'])->pluck('service_id');
        if ($ids->count() !== $ids->unique()->count()) {
            return response()->json(['message' => 'Each service can only be rated once.'], 422);
        }

        // Clear, specific message instead of a raw duplicate-key error.
        $already = ServiceRating::where('booking_id', $booking->id)
            ->whereIn('service_id', $ids->all())
            ->pluck('service_id');
        if ($already->isNotEmpty()) {
            $names = Service::whereIn('id', $already->all())->pluck('name')->implode(', ');
            return response()->json(['message' => "You have already rated: {$names}."], 422);
        }

        $isAnonymous = $validated['is_anonymous'] ?? false;
        foreach ($validated['ratings'] as $r) {
            ServiceRating::create([
                'booking_id'     => $booking->id,
                'service_id'     => $r['service_id'],
                'tourist_id'     => $request->user()->id,
                'rating'         => $r['rating'],
                'comment'        => $r['comment'] ?? null,
                'is_anonymous'   => $isAnonymous,
                'anonymous_name' => $isAnonymous ? ($validated['anonymous_name'] ?? null) : null,
            ]);
        }

        return response()->json(['message' => 'Thank you for your feedback!']);
    }
}