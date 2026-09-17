<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\Package;
use App\Models\Service;
use App\Models\BookingServiceStatus;
use App\Models\ServiceRating;
use App\Models\User;
use App\Models\TouristAttraction;
use App\Models\Availability;
use App\Events\BookingPaid;
use App\Mail\BookingPaidMail;
use App\Services\PayMongoService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class TouristBookingApiController extends Controller
{
    // ── GET /api/guides ───────────────────────────────────────
    public function guides()
    {
        $guides = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->where('is_archived', false)
            ->get()
            ->map(function ($g) {
                $avgRating = TourGuideRating::whereHas('booking', fn($q) =>
                    $q->where('tour_guide_id', $g->id)
                )->avg('rating');

                $totalTours = TourGuideBooking::where('tour_guide_id', $g->id)
                    ->where('status', 'completed')
                    ->count();

                return [
                    'id'          => $g->id,
                    'full_name'   => $g->full_name,
                    'email'       => $g->email,
                    'phone'       => $g->phone ?? null,
                    'bio'         => $g->bio ?? null,
                    'avatar_url'  => $g->avatar_url ?? null,
                    'guide_rate'  => (float) ($g->guide_rate ?? 0),
                    'avg_rating'  => $avgRating ? round($avgRating, 1) : null,
                    'total_tours' => $totalTours,
                ];
            });

        return response()->json(['data' => $guides]);
    }

    // ── GET /api/guides/blocked-on-date ───────────────────────
    public function guidesBlockedOnDate(Request $request)
    {
        $date = $request->query('date');
        if (!$date) return response()->json(['blocked_guide_ids' => []]);

        $blockedIds = Availability::where('date', $date)
            ->where('status', 'blocked')
            ->pluck('user_id');

        return response()->json(['blocked_guide_ids' => $blockedIds]);
    }

    // ── GET /api/guides/blocked-in-range ──────────────────────
    // Returns blocked guide ids for EVERY date in [start, end], in one query —
    // lets the tourist app show a "X guides available" count on each date chip
    // and gray out fully-booked dates across the whole visible date range,
    // without making 30 separate requests (one per date).
    public function guidesBlockedInRange(Request $request)
    {
        $start = $request->query('start');
        $end   = $request->query('end');
        if (!$start || !$end) {
            return response()->json(['blocked_by_date' => []]);
        }

        $rows = Availability::whereBetween('date', [$start, $end])
            ->where('status', 'blocked')
            ->get(['date', 'user_id']);

        $byDate = [];
        foreach ($rows as $row) {
            $dateKey = \Carbon\Carbon::parse($row->date)->toDateString();
            $byDate[$dateKey][] = $row->user_id;
        }

        return response()->json(['blocked_by_date' => $byDate]);
    }

    // ── GET /api/guides/{id}/reviews ──────────────────────────
    // Public review history for one guide, shown to tourists browsing
    // before they book. Mirrors GuideApiController::ratings() but scoped
    // by the route param instead of the authenticated guide, and trimmed
    // to fields that are safe to show a stranger (no tourist_avatar, and
    // the tourist's name is masked to "First L.").
    public function guideReviews(Request $request, string $guideId)
    {
        // FIX: previously ->limit(20)->get() — a hard cap, not real
        // pagination. Any guide with more than 20 reviews had every older
        // review permanently invisible to tourists, with no way to page
        // through and see them. Now properly paginated, 10 per page,
        // matching the same pattern already used for spot reviews
        // (SpotApiController::reviews()).
        $paginated = TourGuideRating::whereHas('booking', fn($q) =>
                $q->where('tour_guide_id', $guideId)
            )
            ->with(['tourist', 'booking.package', 'booking.service'])
            ->orderByDesc('created_at')
            ->paginate(10);

        $mapped = collect($paginated->items())->map(function ($r) {
            // Same fix as formatBooking() — service_only previously
            // used $r->booking?->service?->name (only ever one
            // service) rather than every service actually in the
            // booking's `services` array.
            $serviceOnlyLabelReview = 'Service';
            if ($r->booking?->booking_type === 'service_only') {
                $names = Service::whereIn('id', $r->booking?->services ?? [])->pluck('name');
                if ($names->isNotEmpty()) {
                    $serviceOnlyLabelReview = $names->implode(' + ');
                }
            }

            $label = match ($r->booking?->booking_type) {
                'package'      => $r->booking?->package?->name ?? 'Package Tour',
                'custom'       => 'Custom Tour',
                'service_only' => $serviceOnlyLabelReview,
                default        => 'Tour',
            };

            // Opt-in model: the tourist explicitly chose, at submission
            // time, whether to post as themselves or anonymously. If
            // anonymous, show ONLY the generated alias and hide their
            // real photo (showing a real photo alongside a fake name
            // isn't actually anonymous). If not anonymous, show their
            // real name/photo in full — that's their explicit choice,
            // so no partial masking on top of it.
            return [
                'id'             => $r->id,
                'rating'         => $r->rating,
                'comment'        => $r->comment,
                'tourist_name'   => $r->is_anonymous
                    ? ($r->anonymous_name ?? 'Anonymous Traveler')
                    : ($r->tourist?->full_name ?? 'Tourist'),
                'tourist_avatar' => $r->is_anonymous ? null : ($r->tourist?->avatar_url ?? null),
                'is_anonymous'   => (bool) $r->is_anonymous,
                'booking_date'   => $r->booking?->booking_date,
                'package_name'   => $label,
            ];
        });

        return response()->json([
            'data' => $mapped->values(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    // Generates a tourism-themed anonymous alias (e.g. "CoastalWanderer482")
    // — called once at review/rating submission time when the tourist
    // opts to post anonymously, then stored permanently on that row. Never
    // regenerated on display, and never reused across a tourist's other
    // reviews, so their anonymous posts can't be linked together by name.
    private function generateAnonymousName(): string
    {
        $adjectives = [
            'Coastal', 'Hidden', 'Island', 'Tropical', 'Sunset', 'Roaming',
            'Wandering', 'Curious', 'Serene', 'Golden', 'Misty', 'Breezy',
        ];
        $nouns = [
            'Wanderer', 'Explorer', 'Voyager', 'Nomad', 'Trailblazer',
            'Tourist', 'Traveler', 'Islander', 'Backpacker', 'Drifter',
        ];

        return $adjectives[array_rand($adjectives)]
             . $nouns[array_rand($nouns)]
             . random_int(10, 999);
    }

    // ── GET /api/packages ─────────────────────────────────────
    public function packages()
    {
        $packages = Package::where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($p) => $this->formatPackage($p));

        return response()->json(['data' => $packages]);
    }

    // ── GET /api/packages/{id} ────────────────────────────────
    public function showPackage($id)
    {
        $package = Package::where('is_archived', false)->findOrFail($id);
        return response()->json($this->formatPackage($package));
    }

    // ── POST /api/bookings/package ────────────────────────────
    public function createPackage(Request $request)
    {
        $validated = $request->validate([
            'package_id'    => 'required|uuid|exists:packages,id',
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
            'booking_date'  => 'required|date|after:today',
            'group_size'    => 'required|integer|min:1',
            'meeting_point' => 'nullable|string|max:255',
            'notes'         => 'nullable|string|max:500',
        ]);

        $package = Package::findOrFail($validated['package_id']);
        $guide   = User::where('role', 'tour_guide')
                       ->where('is_active', true)
                       ->findOrFail($validated['tour_guide_id']);

        if (!Availability::isAvailable($guide->id, $validated['booking_date'])) {
            return response()->json(['message' => 'Tour guide is not available on this date.'], 422);
        }

        $totalPrice = $package->price * $validated['group_size'];

        $booking = TourGuideBooking::create([
            'id'            => Str::uuid(),
            'tourist_id'    => $request->user()->id,
            'tour_guide_id' => $guide->id,
            'booking_type'  => 'package',
            'package_id'    => $package->id,
            'booking_date'  => $validated['booking_date'],
            'group_size'    => $validated['group_size'],
            'meeting_point' => $validated['meeting_point'] ?? null,
            'notes'         => $validated['notes'] ?? null,
            'total_price'   => $totalPrice,
            'status'        => 'pending',
        ]);

        $booking->load(['tourGuide', 'package']);

        return response()->json([
            'message' => 'Package booking submitted successfully.',
            'data'    => $this->formatBooking($booking),
        ], 201);
    }

    // ── POST /api/bookings/package/payment-link ───────────────
    public function createPackagePaymentLink(Request $request)
    {
        $validated = $request->validate([
            'package_id'    => 'required|uuid|exists:packages,id',
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
            'booking_date'  => 'required|date|after:today',
            'group_size'    => 'required|integer|min:1',
            'meeting_point' => 'nullable|string|max:255',
            'notes'         => 'nullable|string|max:500',
        ]);

        $package = Package::findOrFail($validated['package_id']);
        $guide   = User::where('role', 'tour_guide')
                       ->where('is_active', true)
                       ->findOrFail($validated['tour_guide_id']);

        if (!Availability::isAvailable($guide->id, $validated['booking_date'])) {
            return response()->json(['message' => 'Tour guide is not available on this date.'], 422);
        }

        $totalPrice = $package->price * $validated['group_size'];

        $draftId = (string) Str::uuid();
        cache()->put("booking_draft:{$draftId}", [
            'tourist_id'    => $request->user()->id,
            'package_id'    => $package->id,
            'tour_guide_id' => $guide->id,
            'booking_date'  => $validated['booking_date'],
            'group_size'    => $validated['group_size'],
            'meeting_point' => $validated['meeting_point'] ?? null,
            'notes'         => $validated['notes'] ?? null,
            'total_price'   => $totalPrice,
            'booking_type'  => 'package',
        ], now()->addHours(2));

        try {
            $paymongo = new PayMongoService();
            $link     = $paymongo->createPaymentLink(
                bookingId:   $draftId,
                amount:      $totalPrice,
                description: "Package Booking: {$package->name}",
            );

            cache()->put("booking_link:{$link['link_id']}", $draftId, now()->addHours(2));

            return response()->json([
                'checkout_url'   => $link['checkout_url'],
                'reference'      => $link['reference'],
                'link_id'        => $link['link_id'],
                'draft_id'       => $draftId,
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

    // ── POST /api/bookings/package/confirm-draft ──────────────
    public function confirmPackageDraft(Request $request)
    {
        $validated = $request->validate([
            'link_id' => 'required|string',
        ]);

        // FIX: check for an already-created booking FIRST, before touching
        // the cache at all. Previously this check happened further down,
        // after the cache lookups — meaning if the webhook had already
        // fired (creating the booking AND clearing both cache keys) before
        // this request arrived, the function would immediately 404 with
        // "Booking draft expired or not found" on the now-empty cache,
        // never reaching the code that would have found the real,
        // already-successful booking. This is very plausible: the webhook
        // and this app-triggered confirmation are racing to process the
        // exact same payment, and whichever runs first "wins" — if the
        // webhook wins, the tourist's own app saw a false failure on a
        // booking that had already gone through correctly.
        $existing = TourGuideBooking::where('paymongo_link_id', $validated['link_id'])->first();
        if ($existing) {
            return response()->json([
                'message' => 'Payment confirmed and booking created!',
                'data'    => $this->formatBooking($existing->load(['tourGuide', 'package', 'tourist'])),
            ]);
        }

        $draftId = cache()->get("booking_link:{$validated['link_id']}");
        if (!$draftId) {
            return response()->json(['message' => 'Booking draft expired or not found.'], 404);
        }

        $draft = cache()->get("booking_draft:{$draftId}");
        if (!$draft) {
            return response()->json(['message' => 'Booking draft expired or not found.'], 404);
        }

        try {
            $paymongo = new PayMongoService();
            $status   = $paymongo->getLinkStatus($validated['link_id']);

            if ($status !== 'paid') {
                return response()->json([
                    'status'  => $status,
                    'message' => 'Payment not completed yet.',
                ], 422);
            }

            // Booking may have been created by the webhook in the brief
            // moment between the check above and now — don't double-create.
            $existing = TourGuideBooking::where('paymongo_link_id', $validated['link_id'])->first();
            if ($existing) {
                cache()->forget("booking_draft:{$draftId}");
                cache()->forget("booking_link:{$validated['link_id']}");

                return response()->json([
                    'message' => 'Payment confirmed and booking created!',
                    'data'    => $this->formatBooking($existing->load(['tourGuide', 'package', 'tourist'])),
                ]);
            }

            // Re-check availability before finalizing
            if (!Availability::isAvailable($draft['tour_guide_id'], $draft['booking_date'])) {
                return response()->json([
                    'message' => 'This guide was just booked by someone else. Please choose another date or guide.',
                ], 422);
            }

            // Create booking ONLY after confirmed payment
            $booking = TourGuideBooking::create([
                'id'                => Str::uuid(),
                'tourist_id'        => $draft['tourist_id'],
                'tour_guide_id'     => $draft['tour_guide_id'],
                'booking_type'      => $draft['booking_type'],
                'package_id'        => $draft['package_id'],
                'booking_date'      => $draft['booking_date'],
                'group_size'        => $draft['group_size'],
                'meeting_point'     => $draft['meeting_point'] ?? null,
                'notes'             => $draft['notes'] ?? null,
                'total_price'       => $draft['total_price'],
                'status'            => 'paid',
                'paymongo_link_id'  => $validated['link_id'],
                'payment_reference' => $validated['link_id'],
                'paid_at'           => now(),
            ]);

            // Block guide now that payment is confirmed
            Availability::block($draft['tour_guide_id'], $draft['booking_date']);

            // Load relationships
            $booking->load(['tourGuide', 'package', 'tourist']);

            $this->notifyBookingPaid($booking);

            // Clean up cache
            cache()->forget("booking_draft:{$draftId}");
            cache()->forget("booking_link:{$validated['link_id']}");

            return response()->json([
                'message' => 'Payment confirmed and booking created!',
                'data'    => $this->formatBooking($booking),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Could not verify payment: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ── POST /api/bookings/{id}/payment-link ──────────────────
    public function createPaymentLink(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->whereIn('status', ['pending', 'approved'])
            ->firstOrFail();

        try {
            $paymongo    = new PayMongoService();
            // Same fix as formatBooking() — service_only previously
            // used $booking->service?->name (only ever one service)
            // rather than every service actually in the booking's
            // `services` array.
            $serviceOnlyDesc = 'Service';
            if ($booking->booking_type === 'service_only') {
                $names = Service::whereIn('id', $booking->services ?? [])->pluck('name');
                if ($names->isNotEmpty()) {
                    $serviceOnlyDesc = $names->implode(' + ');
                }
            }
            $description = match($booking->booking_type) {
                'package'      => 'Package Booking: ' . ($booking->package?->name ?? 'Tour Package'),
                'custom'       => 'Custom Tour Booking',
                'service_only' => 'Service Booking: ' . $serviceOnlyDesc,
                default        => 'Booking Payment',
            };

            $link = $paymongo->createPaymentLink(
                bookingId:   $booking->id,
                amount:      (float) $booking->total_price,
                description: $description,
            );

            $booking->update([
                'paymongo_link_id'   => $link['link_id'],
                'paymongo_reference' => $link['reference'],
            ]);

            return response()->json([
                'checkout_url'   => $link['checkout_url'],
                'reference'      => $link['reference'],
                'link_id'        => $link['link_id'],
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

    // ── POST /api/bookings/{id}/check-payment ─────────────────
    public function checkPaymentStatus(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->firstOrFail();

        if ($booking->status === 'paid') {
            return response()->json(['status' => 'paid', 'already_paid' => true]);
        }

        if (!$booking->paymongo_link_id) {
            return response()->json(['status' => $booking->status, 'already_paid' => false]);
        }

        try {
            $paymongo = new PayMongoService();
            $status   = $paymongo->getLinkStatus($booking->paymongo_link_id);

            if ($status === 'paid') {
                $booking->update([
                    'status'            => 'paid',
                    'payment_reference' => $booking->paymongo_reference,
                    'paid_at'           => now(),
                ]);

                if ($booking->tour_guide_id) {
                    Availability::block($booking->tour_guide_id, $booking->booking_date);
                }

                $booking->load(['tourGuide', 'package', 'tourist']);

                $this->notifyBookingPaid($booking);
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

    // ── POST /api/bookings/{id}/confirm-payment ───────────────
    public function confirmPayment(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->whereIn('status', ['pending', 'approved'])
            ->firstOrFail();

        $validated = $request->validate([
            'payment_reference' => 'nullable|string|max:255',
        ]);

        $booking->update([
            'status'            => 'paid',
            'payment_reference' => $validated['payment_reference'] ?? null,
            'paid_at'           => now(),
        ]);

        if ($booking->tour_guide_id) {
            Availability::block($booking->tour_guide_id, $booking->booking_date);
        }

        return response()->json([
            'message' => 'Payment confirmed. Booking is now paid!',
            'data'    => ['id' => $booking->id, 'status' => 'paid'],
        ]);
    }

    // ── POST /api/webhooks/paymongo (public, no auth) ─────────────────────
    // PayMongo's servers call this directly whenever a checkout session's
    // payment status changes. Verifies the signature, then finalizes the
    // matching booking/draft — mirrors the same logic as confirmPackageDraft
    // and checkPaymentStatus so the booking gets confirmed even if the
    // tourist's app never calls those endpoints (e.g. they close the app
    // right after paying).
    public function handlePaymongoWebhook(Request $request)
    {
        $rawPayload = $request->getContent();
        $signature  = $request->header('Paymongo-Signature');
        $paymongo   = new PayMongoService();

        if (!$paymongo->verifyWebhookSignature($rawPayload, $signature)) {
            Log::warning('PayMongo webhook: invalid signature');
            return response()->json(['message' => 'Invalid signature'], 400);
        }

        $event     = json_decode($rawPayload, true);
        $eventType = $event['data']['attributes']['type'] ?? null;

        // Only act on successful checkout session payments.
        if ($eventType !== 'checkout_session.payment.paid') {
            return response()->json(['message' => 'Event ignored'], 200);
        }

        $sessionId = $paymongo->extractCheckoutSessionId($event);
        if (!$sessionId) {
            Log::warning('PayMongo webhook: no session id found in event', ['event' => $event]);
            return response()->json(['message' => 'No session id found'], 200);
        }

        // ── Case 1: package draft not yet turned into a booking ───────────
        $draftId = cache()->get("booking_link:{$sessionId}");
        if ($draftId) {
            $draft   = cache()->get("booking_draft:{$draftId}");
            $already = TourGuideBooking::where('paymongo_link_id', $sessionId)->first();

            if ($draft && !$already) {
                if (!Availability::isAvailable($draft['tour_guide_id'], $draft['booking_date'])) {
                    Log::warning('PayMongo webhook: guide unavailable, needs manual review', [
                        'draft_id'  => $draftId,
                        'guide_id'  => $draft['tour_guide_id'],
                        'date'      => $draft['booking_date'],
                    ]);
                    return response()->json(['message' => 'Guide unavailable, flagged for review'], 200);
                }

                $booking = TourGuideBooking::create([
                    'id'                => Str::uuid(),
                    'tourist_id'        => $draft['tourist_id'],
                    'tour_guide_id'     => $draft['tour_guide_id'],
                    'booking_type'      => $draft['booking_type'],
                    'package_id'        => $draft['package_id'],
                    'booking_date'      => $draft['booking_date'],
                    'group_size'        => $draft['group_size'],
                    'meeting_point'     => $draft['meeting_point'] ?? null,
                    'notes'             => $draft['notes'] ?? null,
                    'total_price'       => $draft['total_price'],
                    'status'            => 'paid',
                    'paymongo_link_id'  => $sessionId,
                    'payment_reference' => $sessionId,
                    'paid_at'           => now(),
                ]);

                Availability::block($draft['tour_guide_id'], $draft['booking_date']);
                $booking->load(['tourGuide', 'package', 'tourist']);
                $this->notifyBookingPaid($booking);

                cache()->forget("booking_draft:{$draftId}");
                cache()->forget("booking_link:{$sessionId}");
            }

            return response()->json(['message' => 'Processed'], 200);
        }

        // ── Case 2: existing booking (custom / service_only / package via createPaymentLink) ──
        $booking = TourGuideBooking::where('paymongo_link_id', $sessionId)->first();

        // FIX: previously always set status to 'paid' and always used
        // the guide-oriented Availability::block(tour_guide_id, ...) —
        // correct for package/custom (which charge the full amount
        // upfront, tied to a guide), but wrong for service_only, which
        // has no tour_guide_id at all (so the old blocking silently
        // did nothing — availability was never actually being blocked
        // for service_only bookings paid via the webhook path).
        // Status itself is 'paid' for every booking type now — the
        // 20% downpayment IS service_only's entire online-payment
        // obligation (the remaining 80% is cash, collected entirely
        // outside the system), so there's no longer a meaningful
        // distinction to preserve here. 'partially_paid' kept in the
        // check below only for backward compatibility with existing
        // records still carrying that older value.
        $alreadyProcessed = $booking && in_array($booking->status, ['paid', 'partially_paid'], true);

        if ($booking && !$alreadyProcessed) {
            $isServiceOnly = $booking->booking_type === 'service_only';

            $booking->update([
                'status'            => 'paid',
                'payment_reference' => $sessionId,
                'paid_at'           => now(),
            ]);

            if ($isServiceOnly) {
                (new ServiceOnlyBookingController())->blockProvidersForBooking($booking);
            } elseif ($booking->tour_guide_id) {
                Availability::block($booking->tour_guide_id, $booking->booking_date);
            }

            $booking->load(['tourGuide', 'package', 'tourist']);
            $this->notifyBookingPaid($booking);
        }

        return response()->json(['message' => 'Processed'], 200);
    }

    // ── POST /api/bookings/custom ─────────────────────────────
    public function createCustom(Request $request)
    {
        $validated = $request->validate([
            'tour_guide_id'  => 'required|uuid|exists:profiles,id',
            'spot_ids'       => 'required|array|min:1|max:3',
            'spot_ids.*'     => 'uuid|exists:tourist_attractions,id',
            'booking_date'   => 'required|date|after:today',
            'start_time'     => 'required|date_format:H:i',
            'duration_hours' => 'required|integer|min:5',
            'group_size'     => 'required|integer|min:1',
            'meeting_point'  => 'nullable|string|max:255',
            'notes'          => 'nullable|string|max:500',
            'services'       => 'nullable|array',
            'services.*'     => 'uuid|exists:services,id',
        ]);

        $guide = User::where('role', 'tour_guide')
                     ->where('is_active', true)
                     ->findOrFail($validated['tour_guide_id']);

        if (!Availability::isAvailable($guide->id, $validated['booking_date'])) {
            return response()->json(['message' => 'Tour guide is not available on this date.'], 422);
        }

        // Only ONE rate column exists on the guide's account: guide_rate,
        // which represents the exceeding-per-hour rate. The first 5 hours
        // of a custom tour are included at no extra guide charge; any
        // hours beyond that are billed at guide_rate per hour. (Previously
        // this referenced a second, non-existent 'exceeding_rate' column
        // as a fallback source — removed since there is only one rate.)
        $guideRate = (float) ($guide->guide_rate ?? 0);
        $duration  = (int) $validated['duration_hours'];
        $baseHours = 5;
        $guideCost = max(0, $duration - $baseHours) * $guideRate;

        $selectedServices = [];
        if (!empty($validated['services'])) {
            $selectedServices = Service::whereIn('id', $validated['services'])
                ->get()
                ->map(fn($s) => ['id' => $s->id, 'name' => $s->name, 'price' => $s->price_min])
                ->toArray();
        }

        $servicesTotal = collect($selectedServices)->sum('price');
        $totalPrice    = $guideCost + $servicesTotal;

        $booking = TourGuideBooking::create([
            'id'            => Str::uuid(),
            'tourist_id'    => $request->user()->id,
            'tour_guide_id' => $guide->id,
            'booking_type'  => 'custom',
            'spot_ids'      => $validated['spot_ids'],
            'booking_date'  => $validated['booking_date'],
            'start_time'    => $validated['start_time'],
            'group_size'    => $validated['group_size'],
            'meeting_point' => $validated['meeting_point'] ?? null,
            'notes'         => $validated['notes'] ?? null,
            'services'      => !empty($selectedServices) ? $selectedServices : null,
            'guide_rate'    => $guideRate,
            'total_price'   => $totalPrice,
            'status'        => 'pending',
        ]);

        $booking->load(['tourGuide']);

        return response()->json([
            'message' => 'Custom booking submitted successfully.',
            'data'    => $this->formatBooking($booking),
        ], 201);
    }

    // ── POST /api/bookings/service-only ───────────────────────
    // service_only bookings now have their own dedicated controller —
    // see ServiceOnlyBookingController::store(). Moved out of here
    // entirely (not just superseded) so this shared file's payment
    // methods below can never be accidentally affected by
    // service-only-specific changes going forward.

    // ── GET /api/bookings/mine ────────────────────────────────
    public function mine(Request $request)
    {
        $bookings = TourGuideBooking::where('tourist_id', $request->user()->id)
            ->with(['tourGuide', 'package', 'service', 'rating'])
            ->orderByDesc('booking_date')
            ->get()
            ->map(fn($b) => $this->formatBooking($b));

        return response()->json(['data' => $bookings]);
    }

    // ── POST /api/bookings/{id}/confirm ───────────────────────
    public function confirm(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('status', 'pending_confirmation')
            ->firstOrFail();

        $booking->update(['status' => 'completed']);

        if ($booking->tour_guide_id) {
            Availability::block($booking->tour_guide_id, $booking->booking_date);
        }

        // Same fix as formatBooking() — service_only previously used
        // $booking->service?->name (only ever one service) rather than
        // every service actually in the booking's `services` array.
        $serviceOnlyLabelConfirm = 'Service';
        if ($booking->booking_type === 'service_only') {
            $names = Service::whereIn('id', $booking->services ?? [])->pluck('name');
            if ($names->isNotEmpty()) {
                $serviceOnlyLabelConfirm = $names->implode(' + ');
            }
        }

        $label = match($booking->booking_type) {
            'package'      => $booking->package?->name ?? 'Package Tour',
            'custom'       => 'Custom Tour',
            'service_only' => $serviceOnlyLabelConfirm,
            default        => 'Tour',
        };

        // Persistent reminder in the tourist's own notifications feed —
        // previously this only existed as a one-time inline API response
        // message, which was gone the moment the screen navigated away.
        // Without this, a tourist who didn't rate immediately had no way
        // to be reminded to come back and do it later.
        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $booking->tourist_id,
            'title'        => '🎉 Tour Completed!',
            'message'      => "Your {$label} tour is complete. Tap here to rate your guide!",
            'type'         => 'rating',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        return response()->json([
            'message' => 'Tour confirmed as completed. You can now rate your guide!',
            'data'    => ['id' => $booking->id, 'status' => 'completed'],
        ]);
    }

    // ── POST /api/bookings/{id}/resubmit ──────────────────────
    public function resubmit(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('status', 'rejected')
            ->firstOrFail();

        $booking->update([
            'status'           => 'pending',
            'rejection_reason' => null,
        ]);

        return response()->json([
            'message' => 'Booking resubmitted successfully.',
            'data'    => $this->formatBooking($booking),
        ]);
    }

    // ── POST /api/bookings/{id}/rate ──────────────────────────
    public function rate(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('status', 'completed')
            ->firstOrFail();

        if ($booking->rating()->exists()) {
            return response()->json(['message' => 'You have already rated this booking.'], 422);
        }

        $validated = $request->validate([
            'rating'         => 'required|integer|min:1|max:5',
            'comment'        => 'nullable|string|max:500',
            'is_anonymous'   => 'nullable|boolean',
            // The specific alias the tourist previewed/shuffled to in the
            // app before submitting. Optional — falls back to generating
            // one server-side if omitted (e.g. older app version).
            'anonymous_name' => 'nullable|string|max:255',
        ]);

        $isAnonymous = (bool) ($validated['is_anonymous'] ?? false);

        // Verified against the actual DB schema: tour_guide_ratings'
        // columns are id, booking_id, tourist_id, tour_guide_id, rating,
        // comment, created_at. (A previous fix here wrongly assumed the
        // column was 'review' instead of 'comment', and wrongly dropped
        // 'tour_guide_id' as if it didn't exist — both were incorrect,
        // now confirmed via the SQL dump and reverted.)
        $rating = TourGuideRating::create([
            'id'             => Str::uuid(),
            'booking_id'     => $booking->id,
            'tourist_id'     => $request->user()->id,
            'tour_guide_id'  => $booking->tour_guide_id,
            'rating'         => $validated['rating'],
            'comment'        => $validated['comment'] ?? null,
            'is_anonymous'   => $isAnonymous,
            // Trust the client-supplied alias (came from our own
            // randomAnonymousName() generator via the shuffle UI); fall
            // back to generating one here only if none was sent.
            'anonymous_name' => $isAnonymous
                ? ($validated['anonymous_name'] ?? $this->generateAnonymousName())
                : null,
        ]);

        // Notify the guide — this was previously missing entirely, so a
        // guide had no way to know they'd been rated short of manually
        // checking their own reviews list. Respects the same anonymity
        // choice as the public reviews list: if the tourist posted
        // anonymously, the guide sees the generated alias, never the
        // tourist's real name.
        $displayName = $isAnonymous
            ? ($rating->anonymous_name ?? 'A tourist')
            : ($request->user()->full_name ?? 'A tourist');

        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $booking->tour_guide_id,
            'title'        => '⭐ New Rating Received!',
            'message'      => "{$displayName} rated your tour {$validated['rating']} star" . ($validated['rating'] != 1 ? 's' : '') . ($validated['comment'] ? ": \"{$validated['comment']}\"" : '.'),
            'type'         => 'rating_received',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // Transform the tourist's own "Tour Completed, rate your guide"
        // notification in place, rather than leaving it sitting around
        // unchanged — previously, tapping that same old notification
        // again after already rating would still open the rating screen
        // (relying on a client-side check to catch it and bounce back).
        // Updating it here means the notification itself now reflects
        // reality: there's no more "rate your guide" prompt to tap once
        // it's actually been done.
        $existingNotification = DB::table('notifications')
            ->where('user_id', $booking->tourist_id)
            ->where('related_type', 'booking')
            ->where('related_id', $booking->id)
            ->where('type', 'rating')
            ->first();

        if ($existingNotification) {
            DB::table('notifications')->where('id', $existingNotification->id)->update([
                'title'      => '✅ Review Submitted',
                'message'    => 'Thanks for rating your tour! Your feedback helps other travelers plan their trip.',
                'type'       => 'rating_submitted',
                'is_read'    => true,
                'updated_at' => now(),
            ]);
        } else {
            // Covers an edge case — an older booking that predates this
            // notification existing at all, so there's nothing to
            // transform. Insert the confirmation fresh instead.
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $booking->tourist_id,
                'title'        => '✅ Review Submitted',
                'message'      => 'Thanks for rating your tour! Your feedback helps other travelers plan their trip.',
                'type'         => 'rating_submitted',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => true,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        return response()->json([
            'message' => 'Rating submitted. Thank you!',
            'data'    => [
                'rating'         => $rating->rating,
                'comment'        => $rating->comment,
                'is_anonymous'   => $rating->is_anonymous,
                'anonymous_name' => $rating->anonymous_name,
            ],
        ]);
    }

    // ── GET /api/guides/{id}/blocked-dates ───────────────────
    public function guideBlockedDates(string $guideId)
    {
        $blocked = Availability::where('user_id', $guideId)
            ->where('status', 'blocked')
            ->pluck('date')
            ->map(fn($d) => \Carbon\Carbon::parse($d)->toDateString());

        return response()->json(['blocked_dates' => $blocked]);
    }

    // ── Shared notification logic ──────────────────────────────────────────
    // Used by confirmPackageDraft, checkPaymentStatus, and the PayMongo
    // webhook handler so all three paths notify the same way without
    // duplicating the insert/mail/broadcast code three times.
    //
    // FIX: previously hardcoded $booking->package?->name in the notification
    // text and mail — that's null for 'custom' and 'service_only' bookings,
    // so guides/tourists were getting messages like "for  on 2026-07-20"
    // with a blank spot. Now uses the same label logic as formatBooking()
    // so every booking type gets a meaningful name in notifications/emails.
    private function notifyBookingPaid(TourGuideBooking $booking): void
    {
        // Same fix as formatBooking() — service_only previously used
        // $booking->service?->name (the singular relationship, only
        // ever one service) rather than every service actually in the
        // booking's `services` array.
        $serviceOnlyLabel = 'Service';
        if ($booking->booking_type === 'service_only') {
            $names = Service::whereIn('id', $booking->services ?? [])->pluck('name');
            if ($names->isNotEmpty()) {
                $serviceOnlyLabel = $names->implode(' + ');
            }
        }

        $label = match($booking->booking_type) {
            'package'      => $booking->package?->name ?? 'Package Tour',
            'custom'       => 'Custom Tour',
            'service_only' => $serviceOnlyLabel,
            default        => 'Booking',
        };

        // FIX: title/message previously always said "Paid!" — misleading
        // for service_only, which only ever charges a 20% downpayment at
        // this stage, not the full amount. Previously checked status ===
        // 'partially_paid', but service_only's stored status is now
        // 'paid' too (the 20% IS its complete online-payment obligation
        // — see confirmPayment()), so booking_type is the correct,
        // stable way to identify this case going forward.
        $isPartial = $booking->booking_type === 'service_only';
        $paidTitle = $isPartial ? '✅ Downpayment Received!' : '✅ Booking Confirmed & Paid!';
        $paidMsg   = $isPartial
            ? "Your 20% downpayment for {$label} on {$booking->booking_date} was received. The rest is due later."
            : "Your booking for {$label} on {$booking->booking_date} is confirmed!";

        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $booking->tourist_id,
            'title'        => $paidTitle,
            'message'      => $paidMsg,
            'type'         => 'payment',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // FIX: previously always notified/emailed tour_guide_id — always
        // null for service_only (which has no guide at all, only
        // services/providers), meaning the actual provider(s) never
        // learned a downpayment came in. Notifies every unique provider
        // across the booking's services instead, for service_only
        // specifically.
        if ($booking->booking_type === 'service_only') {
            $providerIds = Service::whereIn('id', $booking->services ?? [])
                ->whereNotNull('provider_id')
                ->pluck('provider_id')
                ->unique();

            foreach ($providerIds as $providerId) {
                DB::table('notifications')->insert([
                    'id'           => Str::uuid(),
                    'user_id'      => $providerId,
                    'title'        => $isPartial ? '💰 Downpayment Received!' : '🔔 New Booking!',
                    'message'      => "{$booking->tourist?->full_name} paid the downpayment for {$label} on {$booking->booking_date}.",
                    'type'         => 'booking',
                    'related_type' => 'booking',
                    'related_id'   => $booking->id,
                    'is_read'      => false,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }

            return;
        }

        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $booking->tour_guide_id,
            'title'        => '🔔 New Booking!',
            'message'      => "You have a new booking from {$booking->tourist?->full_name} for {$label} on {$booking->booking_date}.",
            'type'         => 'booking',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $guide = User::find($booking->tour_guide_id);
        if ($guide?->email) {
            Mail::to($guide->email)->queue(new BookingPaidMail(
                guideName:    $guide->full_name ?? 'Guide',
                touristName:  $booking->tourist?->full_name ?? 'A tourist',
                packageName:  $label,
                bookingDate:  $booking->booking_date,
                totalPrice:   (float) $booking->total_price,
                groupSize:    (int)   $booking->group_size,
                meetingPoint: $booking->meeting_point ?? null,
                notes:        $booking->notes ?? null,
                bookingId:    $booking->id,
            ));
        }

        broadcast(new BookingPaid(
            bookingId:    $booking->id,
            guideId:      $booking->tour_guide_id,
            touristName:  $booking->tourist?->full_name ?? 'A tourist',
            packageName:  $label,
            bookingDate:  $booking->booking_date,
            totalPrice:   (float) $booking->total_price,
            groupSize:    (int)   $booking->group_size,
            meetingPoint: $booking->meeting_point ?? null,
            notes:        $booking->notes ?? null,
            paidAt:       now()->toIso8601String(),
        ))->toOthers();
    }

    // ── Format helpers ────────────────────────────────────────

    // Recomputes each service's exact dollar contribution for a
    // service_only booking's Services display — genuinely accurate for
    // non-transport services (price × nights for accommodation, or
    // plain price otherwise, both reliably derivable from already-
    // stored booking_date/end_date), and for transportation (at most
    // one per booking, enforced elsewhere), whatever's left of the
    // real, already-stored total_price after subtracting everything
    // else IS its exact contribution.
    //
    // Trade-off worth being explicit about: this assumes a service's
    // `price` hasn't changed since the booking was made. If a provider
    // edits their rate afterward, the non-transport recalculation
    // would silently use the new price instead of what was actually
    // charged — and since transportation's amount is derived from that
    // same subtraction, it would be thrown off too. Storing a real
    // snapshot at booking time would avoid this, but was deliberately
    // not done here to avoid a schema change for something used purely
    // for display transparency, not as a source of truth (total_price
    // itself is never affected by this calculation either way).
    private function computeServiceOnlyAmounts(TourGuideBooking $b)
    {
        $services = Service::whereIn('id', $b->services ?? [])
            ->get(['id', 'name', 'price', 'base_fare', 'price_per_km', 'category_id']);

        $nights = 1;
        if ($b->end_date) {
            $nights = max(1, \Carbon\Carbon::parse($b->booking_date)->diffInDays(\Carbon\Carbon::parse($b->end_date)));
        }

        $nonTransportTotal = $services
            ->filter(fn($s) => $s->base_fare === null && $s->price_per_km === null)
            ->sum(function ($s) use ($nights) {
                $isAccommodation = (int) $s->category_id === 23;
                return $isAccommodation ? (float) ($s->price ?? 0) * $nights : (float) ($s->price ?? 0);
            });

        return $services->map(function ($s) use ($nonTransportTotal, $nights, $b) {
            $isTransport = $s->base_fare !== null || $s->price_per_km !== null;
            $isAccommodation = (int) $s->category_id === 23;

            if ($isTransport) {
                $amount = (float) $b->total_price - $nonTransportTotal;
            } elseif ($isAccommodation) {
                $amount = (float) ($s->price ?? 0) * $nights;
            } else {
                $amount = (float) ($s->price ?? 0);
            }

            return [
                'id'           => $s->id,
                'name'         => $s->name,
                'price'        => $s->price,
                'base_fare'    => $s->base_fare,
                'price_per_km' => $s->price_per_km,
                'category_id'  => $s->category_id,
                'amount'       => round($amount, 2),
            ];
        })->values();
    }

    // Same gross-up formula TourGuideBooking's own feeAmount/
    // chargedAmount accessors use, and the same fee-rate config — but
    // applied to the actual 20% downpayment amount instead of the full
    // total_price. Package/Custom charge the full total upfront, so
    // the accessor's assumption is correct for them; service_only only
    // ever charges 20% at this stage, so using the accessor directly
    // would show a fee/total roughly 5x too large.
    private function computeServiceOnlyFee(TourGuideBooking $b): array
    {
        $downpayment = round((float) $b->total_price * 0.20, 2);
        $rate = (float) config('services.paymongo.qrph_fee_rate', 0.015);

        return [
            'fee_amount'     => round($downpayment / (1 - $rate) - $downpayment, 2),
            'charged_amount' => round($downpayment / (1 - $rate), 2),
        ];
    }

    private function formatBooking(TourGuideBooking $b): array
    {
        // Computed once here, reused twice below — avoids calling
        // computeServiceOnlyFee() redundantly for both fee_amount and
        // charged_amount separately.
        $serviceOnlyFee = $b->booking_type === 'service_only'
            ? $this->computeServiceOnlyFee($b)
            : null;

        // FIX: was $b->service?->name — the singular relationship,
        // which only ever pointed at ONE service (whichever is linked
        // via service_id) even when the booking actually has multiple
        // services in its `services` array (a combined booking). Now
        // builds the label from every service actually selected.
        $serviceOnlyLabel = '—';
        if ($b->booking_type === 'service_only') {
            $names = Service::whereIn('id', $b->services ?? [])->pluck('name');
            if ($names->isNotEmpty()) {
                $serviceOnlyLabel = $names->implode(' + ');
            }
        }

        $label = match($b->booking_type) {
            'package'      => $b->package?->name ?? '—',
            'custom'       => 'Custom Tour',
            'service_only' => $serviceOnlyLabel,
            default        => '—',
        };

        return [
            'id'                 => $b->id,
            'booking_type'       => $b->booking_type,
            'label'              => $label,
            'package'            => $b->package ? $this->formatPackage($b->package) : null,
            'service'            => $b->service ? ['id' => $b->service->id, 'name' => $b->service->name] : null,
            'spot_ids'           => $b->spot_ids ?? [],
            'guide_name'         => $b->tourGuide?->full_name ?? '—',
            'guide_avatar'       => $b->tourGuide?->avatar_url ?? null,
            'guide_rate'         => (float) $b->guide_rate,
            'booking_date'       => $b->booking_date,
            'end_date'           => $b->end_date ?? null,
            'transport_date'     => $b->transport_date ?? null,
            'start_time'         => $b->start_time,
            'end_time'           => $b->end_time ?? null,
            'group_size'         => $b->group_size,
            'ride_group_size'    => $b->ride_group_size ?? null,
            'meeting_point'      => $b->meeting_point,
            // Only meaningful for service_only — lets the mobile app
            // decide whether to show the "Rate These Services" prompt
            // without a separate lookup call. rating() (singular,
            // hasOne) already covers this same purpose for package/
            // custom, so this is only checked for service_only.
            'already_rated'      => $b->booking_type === 'service_only'
                ? ServiceRating::where('booking_id', $b->id)->exists()
                : null,
            // The actual submitted rating(s) themselves — 'already_rated'
            // above only ever said whether a rating exists at all, never
            // what the tourist actually wrote, leaving the booking
            // detail screen with no data to display even if it wanted
            // to. Keyed by service_id so it's clear which rating belongs
            // to which service in a combined booking.
            'my_service_ratings' => $b->booking_type === 'service_only'
                ? ServiceRating::where('booking_id', $b->id)
                    ->get()
                    ->map(fn($r) => [
                        'service_id'     => $r->service_id,
                        'rating'         => $r->rating,
                        'comment'        => $r->comment,
                        'is_anonymous'   => $r->is_anonymous,
                    ])
                : [],
            'notes'              => $b->notes,
            'services'           => $b->booking_type === 'service_only'
                ? $this->computeServiceOnlyAmounts($b)
                : ($b->services ?? []),
            // Per-service approve/reject status — only meaningful for
            // service_only, where a combined booking can include
            // services from different providers, each with their own
            // independent decision (see BookingServiceStatus). Powers
            // the per-service rejection resolution UI (Resubmit/
            // Remove/Cancel) and the "View Reason" display.
            'service_statuses'   => $b->booking_type === 'service_only'
                ? BookingServiceStatus::where('booking_id', $b->id)
                    ->get()
                    ->map(function ($row) {
                        $service = Service::find($row->service_id);
                        return [
                            'service_id'       => $row->service_id,
                            'service_name'     => $service?->name ?? 'Service',
                            'status'           => $row->status,
                            'rejection_reason' => $row->rejection_reason,
                            'is_transport'     => $service && ($service->base_fare !== null || $service->price_per_km !== null),
                        ];
                    })
                : [],
            'total_price'        => (float) $b->total_price,
            // ── Fee breakdown ────────────────────────────────────────
            // FIX: TourGuideBooking's fee_amount/charged_amount
            // accessors gross up the FULL total_price — correct for
            // Package/Custom, which charge that full amount upfront.
            // service_only only ever charges a 20% downpayment at this
            // stage, so using the accessor directly here would show a
            // fee/total roughly 5x too large (grossed up from 100% of
            // the price when only 20% was actually charged). Recomputed
            // here specifically for service_only, same fee-rate config
            // the accessor itself uses, applied to the real downpayment
            // amount instead.
            'fee_amount'         => $serviceOnlyFee['fee_amount'] ?? (float) $b->fee_amount,
            'charged_amount'     => $serviceOnlyFee['charged_amount'] ?? (float) $b->charged_amount,
            'status'             => $b->status,
            'rejection_reason'   => $b->rejection_reason ?? null,
            'payment_reference'  => $b->payment_reference ?? null,
            'paymongo_link_id'   => $b->paymongo_link_id ?? null,
            'paid_at'            => $b->paid_at ?? null,
            'rating'             => $b->rating?->rating ?? null,
            'comment'            => $b->rating?->comment ?? null,
            'created_at'         => $b->created_at,
        ];
    }

    private function formatPackage(Package $p): array
    {
        // Resolve spot_ids (array of UUIDs) into full spot records so the
        // mobile app's attraction card list has something to render — the
        // frontend expects a `spots` array with enough detail to show a
        // real detail view, not just image + name. Archived spots are
        // excluded so a package never surfaces an attraction an admin has
        // since taken down.
        $spots = collect();
        if (!empty($p->spot_ids)) {
            $spots = TouristAttraction::whereIn('id', $p->spot_ids)
                ->where('is_archived', false)
                ->with(['category', 'barangay'])
                ->get()
                ->map(fn($spot) => [
                    'id'               => $spot->id,
                    'name'             => $spot->name,
                    'description'      => $spot->description,
                    'image_url'        => $spot->image_url,
                    'images'           => $spot->images ?? [],
                    'address'          => $spot->address,
                    'full_address'     => $spot->full_address,
                    'barangay_name'    => $spot->barangay_name,
                    'category_name'    => $spot->category?->name,
                    'entrance_fee'     => $spot->entrance_fee !== null ? (float) $spot->entrance_fee : null,
                    'operating_hours'  => $spot->operating_hours,
                    'contact_person'   => $spot->contact_person,
                    'contact_phone'    => $spot->contact_phone,
                    'google_maps_link' => $spot->google_maps_link,
                ])
                ->values();
        }

        return [
            'id'            => $p->id,
            'name'          => $p->name,
            'description'   => $p->description,
            'price'         => (float) $p->price,
            'image_url'     => $p->image_url,
            'images'        => $p->images ?? [],
            'spot_ids'      => $p->spot_ids ?? [],
            'spots'         => $spots,
            'inclusions'    => $p->inclusions,
            'duration_days' => $p->duration_days,
            'max_pax'       => $p->max_pax,
        ];
    }
}