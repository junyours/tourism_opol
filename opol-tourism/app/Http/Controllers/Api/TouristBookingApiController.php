<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\Package;
use App\Models\Service;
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

    // ── GET /api/guides/{id}/reviews ──────────────────────────
    // Public review history for one guide, shown to tourists browsing
    // before they book. Mirrors GuideApiController::ratings() but scoped
    // by the route param instead of the authenticated guide, and trimmed
    // to fields that are safe to show a stranger (no tourist_avatar, and
    // the tourist's name is masked to "First L.").
    public function guideReviews(string $guideId)
    {
        $ratings = TourGuideRating::whereHas('booking', fn($q) =>
                $q->where('tour_guide_id', $guideId)
            )
            ->with(['tourist', 'booking.package', 'booking.service'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(function ($r) {
                $label = match ($r->booking?->booking_type) {
                    'package'      => $r->booking?->package?->name ?? 'Package Tour',
                    'custom'       => 'Custom Tour',
                    'service_only' => $r->booking?->service?->name ?? 'Service',
                    default        => 'Tour',
                };

                return [
                    'id'           => $r->id,
                    'rating'       => $r->rating,
                    'comment'      => $r->comment,
                    'tourist_name' => $this->maskTouristName($r->tourist?->full_name),
                    'booking_date' => $r->booking?->booking_date,
                    'package_name' => $label,
                ];
            });

        return response()->json(['data' => $ratings->values()]);
    }

    // "Juan Dela Cruz" → "Juan D." — public list, so no full surnames.
    private function maskTouristName(?string $fullName): string
    {
        if (!$fullName) {
            return 'Tourist';
        }

        $parts = preg_split('/\s+/', trim($fullName));
        $first = $parts[0];
        $lastInitial = isset($parts[1]) ? strtoupper($parts[1][0]) . '.' : '';

        return trim("{$first} {$lastInitial}");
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

            // Booking may already have been created by the webhook — don't double-create.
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
            $description = match($booking->booking_type) {
                'package'      => 'Package Booking: ' . ($booking->package?->name ?? 'Tour Package'),
                'custom'       => 'Custom Tour Booking',
                'service_only' => 'Service Booking: ' . ($booking->service?->name ?? 'Service'),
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

        if ($booking && $booking->status !== 'paid') {
            $booking->update([
                'status'            => 'paid',
                'payment_reference' => $sessionId,
                'paid_at'           => now(),
            ]);

            if ($booking->tour_guide_id) {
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

        $guideRate     = (float) ($guide->guide_rate ?? 0);
        $duration      = (int) $validated['duration_hours'];
        $baseHours     = 5;
        $exceedingRate = (float) ($guide->exceeding_rate ?? $guideRate);
        $guideCost     = ($guideRate * $baseHours) + (max(0, $duration - $baseHours) * $exceedingRate);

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
    public function createServiceOnly(Request $request)
    {
        $validated = $request->validate([
            'service_id'   => 'required|uuid|exists:services,id',
            'booking_date' => 'required|date|after:today',
            'start_time'   => 'required|date_format:H:i',
            'group_size'   => 'required|integer|min:1',
            'notes'        => 'nullable|string|max:500',
        ]);

        $service = Service::where('is_active', true)
                          ->where('is_archived', false)
                          ->findOrFail($validated['service_id']);

        $booking = TourGuideBooking::create([
            'id'           => Str::uuid(),
            'tourist_id'   => $request->user()->id,
            'booking_type' => 'service_only',
            'service_id'   => $service->id,
            'booking_date' => $validated['booking_date'],
            'start_time'   => $validated['start_time'],
            'group_size'   => $validated['group_size'],
            'notes'        => $validated['notes'] ?? null,
            'total_price'  => $service->price_min,
            'status'       => 'pending',
        ]);

        $booking->load(['service']);

        return response()->json([
            'message' => 'Service booking submitted successfully.',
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
            'rating'  => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:500',
        ]);

        $rating = TourGuideRating::create([
            'id'            => Str::uuid(),
            'booking_id'    => $booking->id,
            'tourist_id'    => $request->user()->id,
            'tour_guide_id' => $booking->tour_guide_id,
            'rating'        => $validated['rating'],
            'comment'       => $validated['comment'] ?? null,
        ]);

        return response()->json([
            'message' => 'Rating submitted. Thank you!',
            'data'    => ['rating' => $rating->rating, 'comment' => $rating->comment],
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
        $label = match($booking->booking_type) {
            'package'      => $booking->package?->name ?? 'Package Tour',
            'custom'       => 'Custom Tour',
            'service_only' => $booking->service?->name ?? 'Service',
            default        => 'Booking',
        };

        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $booking->tourist_id,
            'title'        => '✅ Booking Confirmed & Paid!',
            'message'      => "Your booking for {$label} on {$booking->booking_date} is confirmed!",
            'type'         => 'payment',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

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
    private function formatBooking(TourGuideBooking $b): array
    {
        $label = match($b->booking_type) {
            'package'      => $b->package?->name ?? '—',
            'custom'       => 'Custom Tour',
            'service_only' => $b->service?->name ?? '—',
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
            'start_time'         => $b->start_time,
            'end_time'           => $b->end_time ?? null,
            'group_size'         => $b->group_size,
            'meeting_point'      => $b->meeting_point,
            'notes'              => $b->notes,
            'services'           => $b->services ?? [],
            'total_price'        => (float) $b->total_price,
            // ── Fee breakdown (calculated via model accessors) ─────────
            'fee_amount'         => (float) $b->fee_amount,
            'charged_amount'     => (float) $b->charged_amount,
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