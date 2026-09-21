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
use Carbon\Carbon;
use CarbonPeriod;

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
    public function guideReviews(Request $request, string $guideId)
    {
        $paginated = TourGuideRating::whereHas('booking', fn($q) =>
                $q->where('tour_guide_id', $guideId)
            )
            ->with(['tourist', 'booking.package', 'booking.service'])
            ->orderByDesc('created_at')
            ->paginate(10);

        $mapped = collect($paginated->items())->map(function ($r) {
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
    // Deliberately does NOT filter out is_active = false packages —
    // those still need to be visible to tourists (per Package::
    // isAvailable()'s own contract), just marked unavailable with a
    // reason, so the mobile app can show them greyed out rather than
    // making them disappear entirely. Only is_archived actually removes
    // a package from this list, since that's a genuine admin deletion,
    // not a temporary unavailability.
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

    // ── GET /api/packages/{id}/blocked-dates-in-range ─────────
    // Mirrors guidesBlockedInRange() above in spirit — one request for
    // the whole visible date range instead of one per date — but checks
    // this ONE package's own attractions for date-specific blocks
    // (Package::isAvailableOnDate()) rather than guide bookings. Powers
    // graying out individual dates on PackageBookingScreen's calendar
    // when one of the package's included spots is closed that day, even
    // while the package itself and its guide are both otherwise fine.
    public function packageBlockedDatesInRange(Request $request, string $id)
    {
        $start = $request->query('start');
        $end   = $request->query('end');
        if (!$start || !$end) {
            return response()->json(['blocked_dates' => []]);
        }

        $package = Package::where('is_archived', false)->findOrFail($id);

        $blocked = [];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $result = $package->isAvailableOnDate($date);
            if (!$result['available']) {
                $blocked[$date->toDateString()] = $result['reason'];
            }
        }

        return response()->json(['blocked_dates' => $blocked]);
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

        // Server-side enforcement of the package's own availability —
        // the mobile date picker already greys these out, but that's a
        // UX convenience only; a request that bypasses the picker
        // entirely (or races a block being added moments earlier) must
        // still be rejected here, not just visually discouraged.
        $availability = $package->isAvailableOnDate(Carbon::parse($validated['booking_date']));
        if (!$availability['available']) {
            return response()->json(['message' => $availability['reason']], 422);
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

        // Same server-side enforcement as createPackage() above — the
        // payment-link flow is the one actually used by the app today
        // (see PackageBookingScreen's handleSubmit), so this is the
        // real gate that matters in practice.
        $availability = $package->isAvailableOnDate(Carbon::parse($validated['booking_date']));
        if (!$availability['available']) {
            return response()->json(['message' => $availability['reason']], 422);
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

            $existing = TourGuideBooking::where('paymongo_link_id', $validated['link_id'])->first();
            if ($existing) {
                cache()->forget("booking_draft:{$draftId}");
                cache()->forget("booking_link:{$validated['link_id']}");

                return response()->json([
                    'message' => 'Payment confirmed and booking created!',
                    'data'    => $this->formatBooking($existing->load(['tourGuide', 'package', 'tourist'])),
                ]);
            }

            if (!Availability::isAvailable($draft['tour_guide_id'], $draft['booking_date'])) {
                return response()->json([
                    'message' => 'This guide was just booked by someone else. Please choose another date or guide.',
                ], 422);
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
                'paymongo_link_id'  => $validated['link_id'],
                'payment_reference' => $validated['link_id'],
                'paid_at'           => now(),
            ]);

            Availability::block($draft['tour_guide_id'], $draft['booking_date']);

            $booking->load(['tourGuide', 'package', 'tourist']);

            $this->notifyBookingPaid($booking);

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

        if ($eventType !== 'checkout_session.payment.paid') {
            return response()->json(['message' => 'Event ignored'], 200);
        }

        $sessionId = $paymongo->extractCheckoutSessionId($event);
        if (!$sessionId) {
            Log::warning('PayMongo webhook: no session id found in event', ['event' => $event]);
            return response()->json(['message' => 'No session id found'], 200);
        }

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

        $booking = TourGuideBooking::where('paymongo_link_id', $sessionId)->first();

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
            'anonymous_name' => 'nullable|string|max:255',
        ]);

        $isAnonymous = (bool) ($validated['is_anonymous'] ?? false);

        $rating = TourGuideRating::create([
            'id'             => Str::uuid(),
            'booking_id'     => $booking->id,
            'tourist_id'     => $request->user()->id,
            'tour_guide_id'  => $booking->tour_guide_id,
            'rating'         => $validated['rating'],
            'comment'        => $validated['comment'] ?? null,
            'is_anonymous'   => $isAnonymous,
            'anonymous_name' => $isAnonymous
                ? ($validated['anonymous_name'] ?? $this->generateAnonymousName())
                : null,
        ]);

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

    private function notifyBookingPaid(TourGuideBooking $booking): void
    {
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
        $serviceOnlyFee = $b->booking_type === 'service_only'
            ? $this->computeServiceOnlyFee($b)
            : null;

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
            'already_rated'      => $b->booking_type === 'service_only'
                ? ServiceRating::where('booking_id', $b->id)->exists()
                : null,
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

        // Blanket availability (no date in context yet) — whether the
        // package's own toggle is off, or one of its spots is entirely
        // inactive. Deliberately does NOT check date-specific attraction
        // blocks here (see Package::isAvailable() itself), since those
        // only matter once a booking date is actually selected — this is
        // what a package list/browse screen shows before that point.
        $availability = $p->isAvailable();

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
            // Still shown even when unavailable — a package the admin has
            // switched off, or whose attraction is currently inactive,
            // stays visible to browse but isn't bookable. The mobile app
            // uses these two fields to grey out "Select"/"Book Now" and
            // show why, rather than hiding the package outright.
            'is_available'       => $availability['available'],
            'unavailable_reason' => $availability['reason'],
        ];
    }
}