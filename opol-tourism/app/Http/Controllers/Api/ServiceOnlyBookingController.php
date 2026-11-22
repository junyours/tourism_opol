<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\Service;
use App\Models\ServiceAvailability;
use App\Models\ServiceRating;
use App\Models\BookingServiceStatus;
use App\Services\PayMongoService;
use Illuminate\Http\Request;
use App\Support\Notify;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

// Deliberately separate from TouristBookingApiController — that file
// already handles package/custom/service_only booking creation AND all
// their shared payment methods in one place. Building service-only's
// new behavior (multi-service, real availability checks, a 20%
// downpayment instead of full payment) inside that shared file risked
// a mistake there affecting Package or Custom's already-working
// payment flow. This controller owns service_only bookings completely
// on its own — its own creation method, its own payment methods, all
// scoped specifically to booking_type = 'service_only' — so nothing
// here can ever reach into or break the other booking types.
class ServiceOnlyBookingController extends Controller
{
    // Service-only bookings pay this fraction upfront once a provider
    // approves — the remainder is presumably settled some other way
    // (on-site, or a future "pay remaining" step not built yet). Kept
    // as one named constant rather than a magic 0.2 scattered through
    // the file.
    //
    // Status naming note: 'approved' (not 'accepted') is the correct,
    // established value for a provider-approved-but-not-yet-paid
    // booking — confirmed against the real tourist-facing screens
    // (TouristBookingScreen.tsx / BookingDetailScreen.tsx), which watch
    // for 'approved' specifically to show the payment step. An earlier
    // pass here mistakenly used 'accepted' instead, based on
    // TourGuideBookingController's own convention — that assumption
    // turned out to be wrong for this specific flow.
    private const DOWNPAYMENT_RATE = 0.20;

    // Only meaningful for transportation services — everything else
    // has no start_time requirement at all, so this returns null for
    // them, preserving the old whole-day availability check unchanged.
    // Anything before noon counts as morning, matching how a provider
    // would naturally think about splitting their day.
    private function derivePeriod(Service $service, ?string $startTime): ?string
    {
        $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
        if (!$isTransport || !$startTime) return null;
        return substr($startTime, 0, 2) < '12' ? 'morning' : 'afternoon';
    }

    // ── POST /api/bookings/service-only/check-availability ─────
    // Lightweight sibling to store() — called repeatedly while the
    // tourist is browsing dates/adjusting their selection, so they can
    // see per-service conflicts and resolve them (re-pick date, drop
    // the conflicting service, or cancel) BEFORE ever submitting.
    // store() still re-validates from scratch as a final safety check
    // (matching the same race-condition guard Package's confirm step
    // already uses) — this endpoint is purely advisory, never itself
    // creates or changes anything.
    public function checkAvailability(Request $request)
    {
        $validated = $request->validate([
            'service_ids'   => 'required|array|min:1',
            'service_ids.*' => 'required|uuid|exists:services,id',
            'booking_date'  => 'required|date',
            // Only meaningful for transportation — used to derive
            // whether this check is for the morning or afternoon half
            // of the day. Optional since non-transportation services
            // don't have (or need) a start time at all.
            'start_time'    => 'nullable|date_format:H:i',
        ]);

        $services = Service::where('is_active', true)
            ->where('status', 'approved')   // pending/rejected transport can't be booked
            ->where('is_archived', false)
            ->whereIn('id', $validated['service_ids'])
            ->get();

        $results = $services->map(function ($service) use ($validated) {
            // Availability is now keyed by the service's own id, not
            // the provider's account — always present, so unlike the
            // old provider_id-based check, there's no "unlinked
            // service" case to guard against here at all.
            $available = ServiceAvailability::isAvailable(
                $service->id,
                $validated['booking_date'],
                $this->derivePeriod($service, $validated['start_time'] ?? null)
            );

            return [
                'service_id' => $service->id,
                'name'       => $service->name,
                'available'  => $available,
            ];
        });

        $foundIds = $services->pluck('id')->all();
        $missing  = array_diff($validated['service_ids'], $foundIds);
        foreach ($missing as $missingId) {
            $results->push([
                'service_id' => $missingId,
                'name'       => null,
                'available'  => false,
            ]);
        }

        return response()->json([
            'booking_date'   => $validated['booking_date'],
            'services'       => $results->values(),
            'all_available'  => $results->every(fn($r) => $r['available']),
        ]);
    }

    // ── POST /api/bookings/service-only/check-period-availability ──
    // Companion to checkAvailability() above — that one checks a
    // single specific start_time; this checks BOTH halves of a date at
    // once, so the mobile time picker can proactively disable whichever
    // half is blocked before the tourist ever taps a specific time,
    // rather than only finding out after picking one. Only meaningful
    // for transportation services (the only ones with a morning/
    // afternoon distinction at all) — non-transportation services in
    // the request are simply ignored here.
    public function checkPeriodAvailability(Request $request)
    {
        $validated = $request->validate([
            'service_ids'   => 'required|array|min:1',
            'service_ids.*' => 'required|uuid|exists:services,id',
            'booking_date'  => 'required|date',
        ]);

        $services = Service::where('is_active', true)
            ->where('status', 'approved')   // pending/rejected transport can't be booked
            ->where('is_archived', false)
            ->whereIn('id', $validated['service_ids'])
            ->where(function ($q) {
                $q->whereNotNull('base_fare')->orWhereNotNull('price_per_km');
            })
            ->get();

        $morningAvailable   = true;
        $afternoonAvailable = true;
        foreach ($services as $service) {
            if (!ServiceAvailability::isAvailable($service->id, $validated['booking_date'], 'morning')) {
                $morningAvailable = false;
            }
            if (!ServiceAvailability::isAvailable($service->id, $validated['booking_date'], 'afternoon')) {
                $afternoonAvailable = false;
            }
        }

        return response()->json([
            'booking_date'        => $validated['booking_date'],
            'morning_available'   => $morningAvailable,
            'afternoon_available' => $afternoonAvailable,
        ]);
    }

    // ── POST /api/bookings/service-only/check-availability-range ──
    // Companion to checkAvailability() above, for a genuinely different
    // job: that one checks a SINGLE date the tourist has already
    // picked; this one checks an entire visible date range at once, so
    // the date grid can gray out conflicting dates before the tourist
    // ever taps one. Deliberately loops server-side over
    // Availability::isAvailable() (the same, already-proven check used
    // everywhere else in this file) rather than trying to write a new
    // raw query against the availabilities table's exact schema —
    // safer, and the loop is bounded (at most ~30 days × however many
    // services are selected), not expensive enough to matter.
    public function checkAvailabilityRange(Request $request)
    {
        $validated = $request->validate([
            'service_ids'   => 'required|array|min:1',
            'service_ids.*' => 'required|uuid|exists:services,id',
            'start_date'    => 'required|date',
            'end_date'      => 'required|date|after_or_equal:start_date',
        ]);

        $services = Service::where('is_active', true)
            ->where('status', 'approved')   // pending/rejected transport can't be booked
            ->where('is_archived', false)
            ->whereIn('id', $validated['service_ids'])
            ->get();

        $start = \Carbon\Carbon::parse($validated['start_date']);
        $end   = \Carbon\Carbon::parse($validated['end_date']);
        if ($start->diffInDays($end) > 62) $end = $start->copy()->addDays(62);   // bound the work per request

        // ONE query for every blocked row of the selected services in the
        // range (was ~2 queries per service per day), then checked in memory
        // with the same rules as ServiceAvailability::isAvailable().
        $blockedRows = ServiceAvailability::where('status', 'blocked')
            ->whereIn('service_id', $services->pluck('id'))
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get(['service_id', 'date', 'period'])
            ->groupBy(fn ($r) => $r->service_id . '|' . $r->date->toDateString());

        // No period => any block that day counts. With a period => full-day
        // blocks and that half's own blocks count.
        $isFree = function (string $serviceId, string $dateStr, ?string $period = null) use ($blockedRows): bool {
            $rows = $blockedRows->get($serviceId . '|' . $dateStr);
            if (!$rows) return true;
            if ($period === null) return false;
            return !$rows->contains(fn ($r) => $r->period === null || $r->period === 'full_day' || $r->period === $period);
        };

        $blockedDates = [];
        $partiallyBlockedMorningDates   = [];
        $partiallyBlockedAfternoonDates = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $dateStr = $date->toDateString();

            // A date is only grayed out if some selected service is blocked
            // for the ENTIRE date (for transport: both halves). One blocked
            // half is reported separately so the grid can fade the right side.
            $anyFullyBlocked  = false;
            $anyMorningOnly   = false;
            $anyAfternoonOnly = false;
            foreach ($services as $service) {
                $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
                if (!$isTransport) {
                    if (!$isFree($service->id, $dateStr)) $anyFullyBlocked = true;
                    continue;
                }
                $morningBlocked   = !$isFree($service->id, $dateStr, 'morning');
                $afternoonBlocked = !$isFree($service->id, $dateStr, 'afternoon');
                if ($morningBlocked && $afternoonBlocked) {
                    $anyFullyBlocked = true;
                } elseif ($morningBlocked) {
                    $anyMorningOnly = true;
                } elseif ($afternoonBlocked) {
                    $anyAfternoonOnly = true;
                }
            }

            if ($anyFullyBlocked) {
                $blockedDates[] = $dateStr;
            } elseif ($anyMorningOnly) {
                $partiallyBlockedMorningDates[] = $dateStr;
            } elseif ($anyAfternoonOnly) {
                $partiallyBlockedAfternoonDates[] = $dateStr;
            }
        }

        return response()->json([
            'blocked_dates'                     => $blockedDates,
            'partially_blocked_morning_dates'   => $partiallyBlockedMorningDates,
            'partially_blocked_afternoon_dates' => $partiallyBlockedAfternoonDates,
        ]);
    }

    // ── POST /api/bookings/service-only ─────────────────────────
    public function store(Request $request)
    {
        if ($msg = \App\Support\BookingLimit::exceeded($request->user()->id, 'service_only')) {
            return response()->json(['message' => $msg], 422);
        }

        $validated = $request->validate([
            'service_ids'   => 'required|array|min:1',
            'service_ids.*' => 'required|uuid|exists:services,id',
            // 3-day approval lead time.
            'booking_date'  => 'required|date|after_or_equal:' . now()->addDays(3)->toDateString(),
            'start_time'    => 'required|date_format:H:i',
            'group_size'    => 'required|integer|min:1',
            // Only meaningful for a combined booking — how many are
            // actually riding, separate from group_size (how many are
            // staying). Nullable: everything else falls back to
            // group_size for the ride capacity check too, matching the
            // pre-existing single-count behavior exactly.
            'ride_group_size' => 'nullable|integer|min:1',
            'notes'         => 'nullable|string|max:500',
            // Reuses this existing, otherwise-unused-for-service_only
            // column to carry the actual route JSON (pickup/destination
            // coordinates, distance, duration) — see the provider's
            // "View Route" button that reads this back. Deliberately
            // not a new column; kept generously sized since it's a JSON
            // string, not free text.
            'meeting_point' => 'nullable|string|max:1000',
            // Only meaningful (and only required) when a transportation
            // service is among the selected services — see below.
            'distance_km'   => 'nullable|numeric|min:0',
            // Check-out date for accommodation — only meaningful (and
            // only required) when an accommodation service is
            // selected; basic format/ordering validated here, the
            // 1-week cap is checked separately below since Laravel's
            // declarative rules can't easily express "at most N days
            // after another field."
            'end_date'      => 'nullable|date|after:booking_date',
            // Only meaningful for a combined booking (accommodation +
            // transportation together) — when the trip should happen
            // on a different day than check-in. Basic format checked
            // here; the actual "must fall within the stay" bound is
            // checked below, since accommodation's real range isn't
            // resolved until after this point (defaults may still
            // apply to end_date).
            'transport_date' => 'nullable|date',
        ]);

        $services = Service::where('is_active', true)
            ->where('status', 'approved')   // pending/rejected transport can't be booked
            ->where('is_archived', false)
            ->whereIn('id', $validated['service_ids'])
            ->get();

        if ($services->count() !== count($validated['service_ids'])) {
            return response()->json([
                'message' => 'One or more selected services are no longer available.',
            ], 422);
        }

        // Transportation services (base_fare/price_per_km set) don't
        // have a flat `price` at all — their cost depends on a real
        // route distance, picked via the map on the mobile side and
        // sent here as distance_km. This was previously missing
        // entirely: $services->sum('price') silently treated every
        // transportation service as free, since `price` is always null
        // for them.
        $transportServices = $services->filter(
            fn($s) => $s->base_fare !== null || $s->price_per_km !== null
        );

        if ($transportServices->isNotEmpty() && empty($validated['distance_km'])) {
            return response()->json([
                'message' => 'A route must be selected for transportation services before booking.',
            ], 422);
        }

        // Simplification for this first pass: at most one
        // transportation service per booking, since each would
        // otherwise need its own separate route/distance rather than
        // one shared distance_km value. Multiple simultaneous rides in
        // a single booking is a real but deferred case, not silently
        // mishandled.
        if ($transportServices->count() > 1) {
            return response()->json([
                'message' => 'Only one transportation service can be booked at a time for now.',
            ], 422);
        }

        // Accommodation — identified by category_id === 23 (confirmed
        // against the real categories table, same reliable pattern as
        // transportation's category_id === 24), rather than by pricing
        // fields, since accommodation uses the plain `price` field just
        // like most other service types and has no distinguishing
        // pricing shape of its own.
        $accommodationServices = $services->filter(fn($s) => (int) $s->category_id === 23);

        // A stay needs an end_date to mean anything; default to a
        // single night (booking_date + 1) if the request somehow
        // didn't send one, rather than rejecting outright — the mobile
        // UI is expected to always collect a real range, so this is a
        // defensive fallback, not the primary path.
        $endDate = $validated['end_date'] ?? null;
        if ($accommodationServices->isNotEmpty() && !$endDate) {
            $endDate = \Carbon\Carbon::parse($validated['booking_date'])->addDay()->toDateString();
        }

        $nights = 1;
        if ($accommodationServices->isNotEmpty() && $endDate) {
            $nights = \Carbon\Carbon::parse($validated['booking_date'])->diffInDays(\Carbon\Carbon::parse($endDate));
            if ($nights < 1) {
                return response()->json([
                    'message' => 'Check-out must be at least one night after check-in.',
                ], 422);
            }
            if ($nights > 7) {
                return response()->json([
                    'message' => 'Stays can be booked for at most 7 nights at a time.',
                ], 422);
            }
        }

        // Defaults to check-in day; when accommodation is also
        // involved, must fall somewhere within the stay — INCLUDING
        // the check-out date itself, since a tourist should be able to
        // book a departure ride the morning they leave, not just
        // during the nights they're actually staying. String
        // comparison is safe here since both are YYYY-MM-DD.
        $transportDate = $validated['transport_date'] ?? $validated['booking_date'];
        if ($accommodationServices->isNotEmpty() && $endDate) {
            if ($transportDate < $validated['booking_date'] || $transportDate > $endDate) {
                return response()->json([
                    'message' => 'The transportation date must fall within your stay, up to and including check-out.',
                ], 422);
            }
        }

        // Hard capacity cap — a group larger than max_passengers simply
        // cannot book this service at all, not charged extra. Checks
        // each capped service against the RIGHT count: transportation
        // against ride_group_size (how many are riding), everything
        // else against group_size (how many are staying) — these can
        // genuinely differ for a combined booking (4 people staying
        // together, only 2 needing the ride), so they're no longer
        // forced to share one number capped by whichever service is
        // more restrictive.
        $rideGroupSize = $validated['ride_group_size'] ?? $validated['group_size'];
        foreach ($services as $service) {
            if ($service->max_passengers === null) continue;
            $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
            $relevantSize = $isTransport ? $rideGroupSize : $validated['group_size'];
            if ($relevantSize > $service->max_passengers) {
                return response()->json([
                    'message' => "{$service->name} can accommodate at most {$service->max_passengers} people — your group of {$relevantSize} exceeds this.",
                ], 422);
            }
        }

        // Per-service availability check — keyed by the service's own
        // id now, not the provider's account, so no "unlinked
        // provider_id" case to skip anymore.
        //
        // Accommodation needs every night in the stay checked, not just
        // the first — a 3-night booking that's only verified against
        // check-in day could silently double-book night 2 or 3.
        // Everything else keeps the original single-date check.
        $conflicts = [];
        foreach ($services as $service) {
            $isAccommodation = (int) $service->category_id === 23;
            if ($isAccommodation && $endDate) {
                $checkDate = \Carbon\Carbon::parse($validated['booking_date']);
                $checkEnd  = \Carbon\Carbon::parse($endDate);
                $anyNightBlocked = false;
                while ($checkDate->lt($checkEnd)) {
                    if (!ServiceAvailability::isAvailable($service->id, $checkDate->toDateString())) {
                        $anyNightBlocked = true;
                        break;
                    }
                    $checkDate->addDay();
                }
                if ($anyNightBlocked) {
                    $conflicts[] = ['service_id' => $service->id, 'name' => $service->name];
                }
                continue;
            }

            $period = $this->derivePeriod($service, $validated['start_time'] ?? null);
            if (!ServiceAvailability::isAvailable($service->id, $transportDate, $period)) {
                $conflicts[] = [
                    'service_id' => $service->id,
                    'name'       => $service->name,
                ];
            }
        }

        if (!empty($conflicts)) {
            return response()->json([
                'message'   => 'One or more selected services are not available on this date.',
                'conflicts' => $conflicts,
            ], 422);
        }

        // Sum each service's real cost — computeTransportFare() for
        // transportation, price × nights for accommodation (confirmed
        // per-night pricing, not a flat stay total), plain `price` for
        // everything else.
        $totalPrice = $services->sum(function ($service) use ($validated, $nights) {
            if ($service->base_fare !== null || $service->price_per_km !== null) {
                return $service->computeTransportFare((float) $validated['distance_km']) ?? 0;
            }
            if ((int) $service->category_id === 23) {
                return (float) ($service->price ?? 0) * $nights;
            }
            return (float) ($service->price ?? 0);
        });

        $totalPrice = round($totalPrice, 2);

        $booking = DB::transaction(function () use ($request, $validated, $services, $accommodationServices, $transportServices, $endDate, $transportDate, $rideGroupSize, $totalPrice) {
        $booking = TourGuideBooking::create([
            'id'           => Str::uuid(),
            'tourist_id'   => $request->user()->id,
            'booking_type' => 'service_only',
            // Kept populated for backward compatibility with any
            // existing code reading it directly (e.g. formatBooking()
            // if it hasn't been updated for multi-service yet).
            'service_id'   => $services->first()->id,
            'services'     => $validated['service_ids'],
            'booking_date' => $validated['booking_date'],
            // Only actually meaningful for accommodation — null for
            // everything else, exactly matching how this column is
            // already used elsewhere (package/custom bookings).
            'end_date'     => $accommodationServices->isNotEmpty() ? $endDate : null,
            // Only meaningful when a transportation service is
            // actually selected — null otherwise, same reasoning as
            // end_date above.
            'transport_date' => $transportServices->isNotEmpty() ? $transportDate : null,
            'start_time'   => $validated['start_time'],
            'group_size'   => $validated['group_size'],
            // Only meaningful when a transportation service is
            // selected — null otherwise, same reasoning as
            // transport_date above.
            'ride_group_size' => $transportServices->isNotEmpty() ? $rideGroupSize : null,
            'notes'        => $validated['notes'] ?? null,
            'meeting_point' => $validated['meeting_point'] ?? null,
            'total_price'  => $totalPrice,
            'status'       => 'pending',
        ]);

        // One independent status row per service — each service's own
        // provider approves/rejects only their own row, never the
        // whole booking directly. The booking's overall status above
        // (currently 'pending') gets recomputed from these as each
        // provider responds — see recomputeOverallStatus().
        foreach ($services as $service) {
            BookingServiceStatus::create([
                'booking_id' => $booking->id,
                'service_id' => $service->id,
                'status'     => 'pending',
            ]);
        }

        return $booking;
        });   // booking + its per-service rows are saved together, or not at all

        // Every provider is told a request is waiting (they only saw it in the app list before).
        Notify::providersNewRequest($booking);

        $booking->load(['service']);

        return response()->json([
            'message' => 'Service booking submitted successfully.',
            'data'    => $this->formatBooking($booking),
        ], 201);
    }

    // Run right before a payment link is created, so no money is taken for a
    // service that has been switched off, or whose booked date/time has since
    // been blocked by its provider (or taken by a tourist who paid first).
    // Returns a list of plain-language problems; empty means safe to pay.
    private function paymentBlockers(TourGuideBooking $booking): array
    {
        $problems = [];
        $ids      = $booking->services ?? [];
        $services = Service::whereIn('id', $ids)->get()->keyBy('id');

        foreach ($ids as $sid) {
            $service = $services->get($sid);
            if (!$service || !$service->is_active || $service->status !== 'approved' || $service->is_archived) {
                $problems[] = ($service?->name ?? 'A service') . ' is no longer available.';
                continue;
            }

            // Accommodation: every night of the stay, same as store() checks.
            if ((int) $service->category_id === 23 && $booking->end_date) {
                $night = \Carbon\Carbon::parse($booking->booking_date)->startOfDay();
                $end   = \Carbon\Carbon::parse($booking->end_date)->startOfDay();
                while ($night->lt($end)) {
                    if (!ServiceAvailability::isAvailable($service->id, $night->toDateString())) {
                        $problems[] = "{$service->name} is no longer available on {$night->toDateString()}.";
                        break;
                    }
                    $night->addDay();
                }
                continue;
            }

            // Everything else: the booked date (transport also checks its morning/afternoon half).
            $date = \Carbon\Carbon::parse($booking->transport_date ?? $booking->booking_date)->toDateString();
            if (!ServiceAvailability::isAvailable($service->id, $date, $this->derivePeriod($service, $booking->start_time))) {
                $problems[] = "{$service->name} is no longer available on {$date}.";
            }
        }

        return $problems;
    }

    // ── POST /api/bookings/service-only/{id}/payment-link ──────
    // Distinct route from the shared /bookings/{id}/payment-link used
    // by package/custom — this one is hardcoded to charge only the 20%
    // downpayment, never the full total, and only ever operates on a
    // booking already confirmed to be booking_type = 'service_only'.
    public function createPaymentLink(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'service_only')
            ->whereIn('status', ['pending', 'approved'])
            ->firstOrFail();

        // Never take money for a service that is switched off or no longer
        // free on the booked date.
        $problems = $this->paymentBlockers($booking);
        if (!empty($problems)) {
            return response()->json([
                'message' => implode(' ', $problems) . ' You have not been charged. You can cancel this booking and book again with different services or dates.',
            ], 422);
        }

        $downpayment = round((float) $booking->total_price * self::DOWNPAYMENT_RATE, 2);

        // Same fix as formatBooking() etc. — $booking->service?->name
        // is the singular relationship, only ever one service even for
        // a combined booking with multiple. Built from every service
        // actually in the booking's `services` array instead.
        $serviceNamesForPaymentDesc = Service::whereIn('id', $booking->services ?? [])->pluck('name');
        $paymentDescLabel = $serviceNamesForPaymentDesc->isNotEmpty()
            ? $serviceNamesForPaymentDesc->implode(' + ')
            : 'Service Booking';

        try {
            $paymongo = new PayMongoService();
            $link = $paymongo->createPaymentLink(
                bookingId:   $booking->id,
                amount:      $downpayment,
                description: '20% Downpayment: ' . $paymentDescLabel,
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

    // ── POST /api/bookings/service-only/{id}/check-payment ─────
    public function checkPaymentStatus(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'service_only')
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
                $booking->update([
                    'status'            => 'paid',
                    'payment_reference' => $booking->paymongo_reference,
                    'payment_method'    => $details['method'] ?? null,
                    'paid_at'           => now(),
                ]);

                $this->blockProvidersForBooking($booking);

                $booking->load(['service']);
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

    // ── POST /api/bookings/service-only/{id}/confirm-payment ───
    public function confirmPayment(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'service_only')
            ->whereIn('status', ['pending', 'approved'])
            ->firstOrFail();

        $validated = $request->validate([
            'payment_reference' => 'nullable|string|max:255',
        ]);

        // SECURITY: never trust the app's say-so that it paid. The payment
        // must actually be 'paid' at PayMongo for this booking's own link.
        if (!$booking->paymongo_link_id) {
            return response()->json(['message' => 'No payment has been started for this booking.'], 422);
        }
        try {
            $details = (new PayMongoService())->getLinkDetails($booking->paymongo_link_id);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not verify the payment. Please try again.'], 502);
        }
        if (($details['status'] ?? null) !== 'paid') {
            return response()->json(['message' => 'Payment has not been completed yet.'], 422);
        }

        $booking->update([
            'status'            => 'paid',
            'payment_reference' => $booking->paymongo_reference ?? ($validated['payment_reference'] ?? null),
            'payment_method'    => $details['method'] ?? null,
            'paid_at'           => now(),
        ]);

        $this->blockProvidersForBooking($booking);

        return response()->json([
            'message' => 'Downpayment confirmed. Booking is now paid!',
            'data'    => ['id' => $booking->id, 'status' => 'paid'],
        ]);
    }

    // Blocks each selected service specifically (not the provider's
    // whole account) on the relevant date(s) — the right period for
    // transportation, every night of the stay for accommodation.
    // Previously used a plain whole-day block regardless of service
    // type, which didn't match how availability is actually checked
    // elsewhere in this controller (derivePeriod()/the per-night loop
    // in store() above) — fixed to stay consistent with those.
    // Made public (was private) so handlePaymongoWebhook() in
    // TouristBookingApiController can reuse this exact logic for
    // webhook-driven payment confirmation, rather than duplicating it
    // or falling back to the guide-oriented Availability::block()
    // (which doesn't apply to service_only bookings at all — they
    // have no tour_guide_id).
    public function blockProvidersForBooking(TourGuideBooking $booking): void
    {
        $serviceIds = $booking->services ?? [];
        if (empty($serviceIds)) return;

        $services = Service::whereIn('id', $serviceIds)->get();
        foreach ($services as $service) {
            $isAccommodation = (int) $service->category_id === 23;
            if ($isAccommodation && $booking->end_date) {
                $checkDate = \Carbon\Carbon::parse($booking->booking_date);
                $checkEnd  = \Carbon\Carbon::parse($booking->end_date);
                while ($checkDate->lt($checkEnd)) {
                    ServiceAvailability::block($service->id, $checkDate->toDateString());
                    $checkDate->addDay();
                }
                continue;
            }

            $period = $this->derivePeriod($service, $booking->start_time);
            $transportDate = $booking->transport_date ?? $booking->booking_date;
            ServiceAvailability::block($service->id, $transportDate, $period);
        }

        $this->cancelConflictingBookings($booking, $services);
    }

    // "First pay wins" — the moment a booking's payment locks a slot in
    // for real, any OTHER booking still just holding a pending or
    // approved claim on that exact same service/date is genuinely no
    // longer viable (the provider can't serve two tourists in the same
    // slot), so it's cancelled here automatically rather than left to
    // silently linger with no explanation. Both pending AND approved
    // are cancelled — an approved-but-unpaid hold is still just a
    // hold, since payment is what actually locks a slot.
    private function cancelConflictingBookings(TourGuideBooking $booking, $services): void
    {
        foreach ($services as $service) {
            $isAccommodation = (int) $service->category_id === 23;

            $candidates = BookingServiceStatus::where('service_id', $service->id)
                ->where('booking_id', '!=', $booking->id)
                ->whereIn('status', ['pending', 'approved'])
                ->get();

            $otherBookings = TourGuideBooking::whereIn('id', $candidates->pluck('booking_id'))->get()->keyBy('id');

            foreach ($candidates as $row) {
                $otherBooking = $otherBookings->get($row->booking_id);
                if (!$otherBooking || $otherBooking->booking_type !== 'service_only') continue;

                $conflicts = false;
                if ($isAccommodation) {
                    // Standard date-range overlap check — the two stays
                    // conflict if either one starts before the other ends.
                    $thisStart  = \Carbon\Carbon::parse($booking->booking_date);
                    $thisEnd    = $booking->end_date ? \Carbon\Carbon::parse($booking->end_date) : $thisStart->copy()->addDay();
                    $otherStart = \Carbon\Carbon::parse($otherBooking->booking_date);
                    $otherEnd   = $otherBooking->end_date ? \Carbon\Carbon::parse($otherBooking->end_date) : $otherStart->copy()->addDay();
                    $conflicts  = $thisStart->lt($otherEnd) && $otherStart->lt($thisEnd);
                } else {
                    // Transport is a single-day, half-day slot — same
                    // date AND same period (morning/afternoon) means the
                    // same slot; different periods on the same day are
                    // genuinely two separate, non-conflicting slots.
                    // FIX: $booking->transport_date / booking_date are
                    // cast to Carbon instances by the model — comparing
                    // them with === checks object identity, not date
                    // value, so this could never actually match even
                    // for the exact same date. Converted to a plain
                    // 'Y-m-d' string first, so the comparison is on the
                    // actual date value instead.
                    $thisDate   = \Carbon\Carbon::parse($booking->transport_date ?? $booking->booking_date)->toDateString();
                    $otherDate  = \Carbon\Carbon::parse($otherBooking->transport_date ?? $otherBooking->booking_date)->toDateString();
                    $thisPeriod  = $this->derivePeriod($service, $booking->start_time);
                    $otherPeriod = $this->derivePeriod($service, $otherBooking->start_time);
                    $conflicts   = $thisDate === $otherDate && $thisPeriod === $otherPeriod;
                }

                if (!$conflicts) continue;

                $row->update([
                    'status'           => 'rejected',
                    'rejection_reason' => 'This slot was already booked and paid for by another tourist.',
                ]);
                $this->recomputeOverallStatus($otherBooking->id);

                DB::table('notifications')->insert([
                    'id'           => Str::uuid(),
                    'user_id'      => $otherBooking->tourist_id,
                    'title'        => '⚠️ Booking Cancelled',
                    'message'      => "{$service->name} on your booking was cancelled — another tourist already booked and paid for that slot first.",
                    'type'         => 'booking',
                    'related_type' => 'booking',
                    'related_id'   => $otherBooking->id,
                    'is_read'      => false,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }
        }
    }

    // Mirrors TouristBookingApiController's own formatBooking() shape —
    // kept minimal here since service-only's response needs are simpler
    // (no package/tour_guide relationships to include). If the shared
    // controller's version changes, check whether this needs to match.
    private function formatBooking(TourGuideBooking $booking): array
    {
        // Per-service approve/reject status — lets the mobile app show
        // exactly which service was rejected, by whom, and why, rather
        // than just the booking's own single derived status. Names
        // resolved here so the UI doesn't need a separate lookup call.
        $statusRows   = BookingServiceStatus::where('booking_id', $booking->id)->get();
        $serviceNames = Service::whereIn('id', $statusRows->pluck('service_id'))->pluck('name', 'id');
        $serviceStatuses = $statusRows->map(fn ($row) => [
            'service_id'       => $row->service_id,
            'service_name'     => $serviceNames[$row->service_id] ?? 'Service',
            'status'           => $row->status,
            'rejection_reason' => $row->rejection_reason,
        ]);

        return [
            'id'           => $booking->id,
            'booking_type' => $booking->booking_type,
            'service_id'   => $booking->service_id,
            'services'     => $booking->services,
            'service_statuses' => $serviceStatuses,
            'booking_date' => $booking->booking_date,
            'end_date'     => $booking->end_date,
            'transport_date' => $booking->transport_date,
            'start_time'   => $booking->start_time,
            'group_size'   => $booking->group_size,
            'ride_group_size' => $booking->ride_group_size,
            'notes'        => $booking->notes,
            'meeting_point' => $booking->meeting_point,
            'total_price'  => (float) $booking->total_price,
            'status'       => $booking->status,
            // Whether this booking's services have already been rated —
            // lets the mobile app decide whether to show the rate
            // prompt without a separate lookup call.
            'already_rated' => ServiceRating::where('booking_id', $booking->id)->exists(),
            'created_at'   => $booking->created_at,
        ];
    }

    // ── POST /api/bookings/service-only/{id}/rate ──────────────
    // Separate from TourGuideBooking's own rate() (which rates a single
    // guide) — a service_only booking can have multiple services, each
    // rated independently in one submission. Only reachable once the
    // booking is 'completed', matching the same lifecycle rule enforced
    // for marking a booking complete in the first place.
    public function rate(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'service_only')
            ->where('status', 'completed')
            ->firstOrFail();

        $validated = $request->validate([
            'ratings'              => 'required|array|min:1',
            'ratings.*.service_id' => 'required|uuid',
            'ratings.*.rating'     => 'required|integer|min:1|max:5',
            'ratings.*.comment'    => 'nullable|string|max:1000',
            'is_anonymous'         => 'nullable|boolean',
            'anonymous_name'       => 'nullable|string|max:100',
        ]);

        // Every service_id submitted must actually belong to this
        // booking — otherwise a tourist could rate any service in the
        // system, not just the ones they actually booked.
        $bookingServiceIds = $booking->services ?? [];
        foreach ($validated['ratings'] as $r) {
            if (!in_array($r['service_id'], $bookingServiceIds, true)) {
                return response()->json([
                    'message' => 'One or more services in this rating do not belong to this booking.',
                ], 422);
            }
        }

        // Checked here first (not just relying on the DB's own unique
        // constraint) so the response is a clear, specific message
        // rather than a raw constraint-violation error.
        $alreadyRated = ServiceRating::where('booking_id', $booking->id)->exists();
        if ($alreadyRated) {
            return response()->json([
                'message' => 'You have already rated this booking.',
            ], 422);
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

        return response()->json([
            'message' => 'Thank you for your feedback!',
        ]);
    }

    // Derives the booking's overall status from its individual
    // services' statuses — any single rejection blocks the whole
    // booking from proceeding to payment until resolved (resubmit,
    // remove, or cancel below); only once every service is approved
    // does the booking itself become 'approved'.
    private function recomputeOverallStatus(string $bookingId): void
    {
        $statuses = BookingServiceStatus::where('booking_id', $bookingId)->pluck('status');
        if ($statuses->isEmpty()) return;

        $overall = $statuses->contains('rejected')
            ? 'rejected'
            : ($statuses->every(fn($s) => $s === 'approved') ? 'approved' : 'pending');

        TourGuideBooking::where('id', $bookingId)->update(['status' => $overall]);
    }

    // ── POST /api/bookings/service-only/{id}/resubmit-service ──
    // Resets one specific rejected service back to 'pending' — the
    // same provider who rejected it gets another look, without
    // touching any other service in the same booking that may have
    // already been approved.
    public function resubmitService(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'service_only')
            ->firstOrFail();

        $validated = $request->validate([
            'service_id'      => 'required|uuid',
            // All optional — a resubmit doesn't have to change
            // anything, but usually should, since resending the exact
            // details that just got rejected would likely just get
            // rejected again for the same reason.
            'booking_date'    => 'nullable|date',
            'end_date'        => 'nullable|date',
            'transport_date'  => 'nullable|date',
            'start_time'      => 'nullable|string',
            'group_size'      => 'nullable|integer|min:1',
            'ride_group_size' => 'nullable|integer|min:1',
            'meeting_point'   => 'nullable|string|max:1000',
            'distance_km'     => 'nullable|numeric|min:0',
            // Optional — only present when the tourist explicitly
            // opted, via a confirmation prompt, to also reset a SECOND
            // service in this same combined booking back to pending.
            // Needed when changing this service's date breaks date
            // alignment with another service that's already approved
            // (e.g. accommodation's new stay no longer overlaps the
            // already-approved transport's ride date) — the tourist
            // chose to have that one re-reviewed too, rather than
            // leave it approved against now-mismatched dates.
            'also_reset_service_id' => 'nullable|uuid',
        ]);

        $row = BookingServiceStatus::where('booking_id', $booking->id)
            ->where('service_id', $validated['service_id'])
            ->firstOrFail();

        if ($row->status !== 'rejected') {
            return response()->json(['message' => 'This service was not rejected.'], 422);
        }

        // Only ever updates fields the tourist actually sent — a
        // combined booking's OTHER service(s) may still need their own
        // dates left exactly as they were, so nothing here is reset to
        // null just because it wasn't part of this particular
        // resubmission.
        $bookingUpdates = array_filter([
            'booking_date'    => $validated['booking_date'] ?? null,
            'end_date'        => $validated['end_date'] ?? null,
            'transport_date'  => $validated['transport_date'] ?? null,
            'start_time'      => $validated['start_time'] ?? null,
            'group_size'      => $validated['group_size'] ?? null,
            'ride_group_size' => $validated['ride_group_size'] ?? null,
            'meeting_point'   => $validated['meeting_point'] ?? null,
        ], fn($v) => $v !== null);

        if (!empty($bookingUpdates)) {
            $booking->update($bookingUpdates);
            $booking->refresh();
        }

        // Recompute the price for every service still in the booking —
        // same summing pattern removeService() already uses, just over
        // the full set rather than a smaller remaining one, since
        // nothing is being dropped here. Needed because a changed date
        // range (accommodation nights) or a changed route (transport
        // distance) both directly affect the total.
        $allServices = Service::whereIn('id', $booking->services ?? [])->get();
        $nights = 1;
        if ($booking->end_date) {
            $nights = max(1, \Carbon\Carbon::parse($booking->booking_date)->diffInDays(\Carbon\Carbon::parse($booking->end_date)));
        }
        $routeData = null;
        if ($booking->meeting_point) {
            $decoded = json_decode($booking->meeting_point, true);
            if (is_array($decoded)) $routeData = $decoded;
        }
        // The resubmitted distance_km takes priority over whatever was
        // already in the route JSON, since a tourist may have picked a
        // genuinely different route this time.
        $distanceKm = $validated['distance_km'] ?? ($routeData['distance_km'] ?? 0);

        $newTotal = $allServices->sum(function ($service) use ($nights, $distanceKm) {
            $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
            if ($isTransport) {
                return $service->computeTransportFare((float) $distanceKm) ?? 0;
            }
            if ((int) $service->category_id === 23) {
                return (float) ($service->price ?? 0) * $nights;
            }
            return (float) ($service->price ?? 0);
        });

        $booking->update(['total_price' => round($newTotal, 2)]);

        $row->update(['status' => 'pending', 'rejection_reason' => null, 'was_resubmitted' => true]);

        // If the tourist opted to also re-open a second, already-
        // approved service (see also_reset_service_id above) — verify
        // it genuinely belongs to this same booking before touching it
        // at all, since this is tourist-supplied input.
        if (!empty($validated['also_reset_service_id']) && in_array($validated['also_reset_service_id'], $booking->services ?? [])) {
            BookingServiceStatus::where('booking_id', $booking->id)
                ->where('service_id', $validated['also_reset_service_id'])
                ->update(['status' => 'pending', 'rejection_reason' => null, 'was_resubmitted' => true]);
        }

        $this->recomputeOverallStatus($booking->id);

        return response()->json([
            'message' => 'Resubmitted for the provider\'s review.',
            'data'    => $this->formatBooking($booking->fresh()),
        ]);
    }

    // ── POST /api/bookings/service-only/{id}/remove-service ──
    // Drops one specific service from the booking entirely — used when
    // the tourist would rather continue with just the approved
    // service(s) than wait on or resubmit a rejected one. Recomputes
    // both the price and the overall status afterward. Removing the
    // LAST remaining service cancels the whole booking instead, since
    // an empty booking isn't a meaningful state.
    public function removeService(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'service_only')
            ->firstOrFail();

        $validated = $request->validate([
            'service_id' => 'required|uuid',
        ]);

        $remainingServiceIds = collect($booking->services ?? [])
            ->reject(fn($sid) => $sid === $validated['service_id'])
            ->values();

        if ($remainingServiceIds->isEmpty()) {
            Notify::providersCancelled($booking);   // before the rows are deleted
            $booking->update(['status' => 'cancelled']);
            BookingServiceStatus::where('booking_id', $booking->id)->delete();

            return response()->json([
                'message' => 'This was the only service in the booking — the whole booking has been cancelled.',
                'data'    => $this->formatBooking($booking->fresh()),
            ]);
        }

        Notify::providerServiceRemoved($booking, $validated['service_id']);
        BookingServiceStatus::where('booking_id', $booking->id)
            ->where('service_id', $validated['service_id'])
            ->delete();

        // Recompute the price for whatever's left — at most one
        // transportation service can ever exist in a booking, so this
        // mirrors store()'s own per-service pricing logic exactly,
        // just re-run over the smaller remaining set. distance_km for
        // a remaining transport service is recovered from the route
        // JSON already saved in meeting_point (see store()), since
        // it's never stored as its own column.
        $remainingServices = Service::whereIn('id', $remainingServiceIds)->get();
        $nights = 1;
        if ($booking->end_date) {
            $nights = max(1, \Carbon\Carbon::parse($booking->booking_date)->diffInDays(\Carbon\Carbon::parse($booking->end_date)));
        }
        $routeData = null;
        if ($booking->meeting_point) {
            $decoded = json_decode($booking->meeting_point, true);
            if (is_array($decoded)) $routeData = $decoded;
        }

        $newTotal = $remainingServices->sum(function ($service) use ($nights, $routeData) {
            $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
            if ($isTransport) {
                $distanceKm = $routeData['distance_km'] ?? 0;
                return $service->computeTransportFare((float) $distanceKm) ?? 0;
            }
            if ((int) $service->category_id === 23) {
                return (float) ($service->price ?? 0) * $nights;
            }
            return (float) ($service->price ?? 0);
        });

        $stillHasTransport = $remainingServices->contains(fn($s) => $s->base_fare !== null || $s->price_per_km !== null);
        $stillHasAccommodation = $remainingServices->contains(fn($s) => (int) $s->category_id === 23);

        $booking->update([
            'services'     => $remainingServiceIds->all(),
            'total_price'  => round($newTotal, 2),
            // Cleared if the service that used them was the one removed
            // — e.g. removing the transport service means end_date's
            // accommodation-only meaning stays valid, but transport_date/
            // ride_group_size/meeting_point (route data) no longer apply.
            'end_date'        => $stillHasAccommodation ? $booking->end_date : null,
            'transport_date'  => $stillHasTransport ? $booking->transport_date : null,
            'ride_group_size' => $stillHasTransport ? $booking->ride_group_size : null,
            'meeting_point'   => $stillHasTransport ? $booking->meeting_point : null,
        ]);

        $this->recomputeOverallStatus($booking->id);

        return response()->json([
            'message' => 'Service removed. Continuing with the remaining service(s).',
            'data'    => $this->formatBooking($booking->fresh()),
        ]);
    }

    // ── POST /api/bookings/service-only/{id}/cancel ──
    // Gives up on the entire booking, rejected or not — distinct from
    // 'rejected' (a provider's decision) since this is the tourist's
    // own choice to walk away.
    public function cancel(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('booking_type', 'service_only')
            ->firstOrFail();

        // Only a booking that has NOT been paid can be cancelled here. A paid one has its dates blocked on the
        // provider's calendar (and there is no refund path in the app), so cancelling it would leave those dates
        // blocked for good — the app only offers this button before payment, and the server now agrees.
        if (!in_array($booking->status, ['pending', 'approved', 'accepted', 'rejected'], true)) {
            return response()->json([
                'message' => $booking->status === 'cancelled'
                    ? 'This booking is already cancelled.'
                    : 'A booking that has been paid can no longer be cancelled.',
            ], 422);
        }

        Notify::providersCancelled($booking);   // before the rows are deleted
        $booking->update(['status' => 'cancelled']);
        BookingServiceStatus::where('booking_id', $booking->id)->delete();

        return response()->json([
            'message' => 'Booking cancelled.',
            'data'    => $this->formatBooking($booking->fresh()),
        ]);
    }
}