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
use App\Models\PendingPayment;
use App\Support\AttractionRules;
use App\Support\BookingBlockers;
use App\Support\PaymentWindow;
use App\Events\BookingPaid;
use App\Mail\BookingPaidMail;
use App\Services\PayMongoService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class TouristBookingApiController extends Controller
{
    // How long a package booking draft (and its PayMongo link lookup) is kept
    // while the tourist pays. Covers leaving the app to pay in GCash/Maya
    // and coming back later. The slot is only re-checked at confirmation.
    private const PAYMENT_DRAFT_TTL_HOURS = 24;

    // ── GET /api/guides ───────────────────────────────────────
    public function guides()
    {
        $guideRows = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->where('is_archived', false)
            ->get();

        $ids = $guideRows->pluck('id');

        // Two grouped queries for ALL guides, instead of two queries per
        // guide (N+1). Same numbers as before: average of the ratings left
        // on each guide's bookings, and their count of completed tours.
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
            ->with(['tourist', 'booking.package:id,name'])
            ->orderByDesc('created_at')
            ->paginate(10);

        // One lookup for every service name used by this page's
        // service-only reviews (was one query per review).
        $serviceIds = collect($paginated->items())
            ->filter(fn($r) => $r->booking?->booking_type === 'service_only')
            ->flatMap(fn($r) => (array) ($r->booking?->services ?? []))
            ->unique()->values();
        $serviceNames = $serviceIds->isEmpty()
            ? collect()
            : Service::whereIn('id', $serviceIds)->orderBy('id')->pluck('name', 'id');

        $mapped = collect($paginated->items())->map(function ($r) use ($serviceNames) {
            $serviceOnlyLabelReview = 'Service';
            if ($r->booking?->booking_type === 'service_only') {
                $names = $serviceNames->only((array) ($r->booking?->services ?? []))->values();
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
        $rows = Package::where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();

        // Load every package's attractions in ONE query (was one per package).
        $pool = $this->spotPoolFor($rows);

        $packages = $rows->map(fn($p) => $this->formatPackage($p, $pool))->values();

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
        if ($msg = \App\Support\BookingLimit::exceeded($request->user()->id, 'package')) {
            return response()->json(['message' => $msg], 422);
        }

        $validated = $request->validate([
            'package_id'    => 'required|uuid|exists:packages,id',
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
            'booking_date'  => 'required|date|after_or_equal:' . now()->addDays(3)->toDateString(),
            'group_size'    => 'required|integer|min:1',
            'meeting_point' => 'nullable|string|max:255',
            'notes'         => 'nullable|string|max:500',
        ]);

        $package = Package::findOrFail($validated['package_id']);

        // The package itself must be bookable: not archived, switched on,
        // has attractions, and EVERY attraction in it is open (approved,
        // active, not archived). The app greys these out, but this is the
        // real gate — a stale screen or a direct request must still fail.
        if ($reason = $this->packageUnavailableReason($package)) {
            return response()->json(['message' => $reason], 422);
        }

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

        $totalPrice = round($package->price * $validated['group_size'], 2);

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

    // ── GET /api/bookings/payment-history ──────────────────────
    // Every booking this tourist has actually PAID for (package/custom/
    // service_only alike), newest first — the source for the Payment
    // History list and its receipt detail view. A booking only ever
    // appears here once it has a paid_at timestamp; a pending or rejected
    // booking was never charged, so it has nothing to show here.
    public function paymentHistory(Request $request)
    {
        $userId = $request->user()->id;

        $query = TourGuideBooking::where('tourist_id', $userId)
            ->whereNotNull('paid_at')
            ->with(['tourGuide', 'package']);

        // ── Date: the day the payment was MADE. Any combination works — a whole
        // year, one month, one day of every month, or an exact date.
        $year  = (int) $request->query('year', 0);
        $month = (int) $request->query('month', 0);
        $day   = (int) $request->query('day', 0);
        if ($year  >= 2000 && $year  <= 2100) $query->whereYear('paid_at', $year);
        if ($month >= 1    && $month <= 12)   $query->whereMonth('paid_at', $month);
        if ($day   >= 1    && $day   <= 31)   $query->whereDay('paid_at', $day);

        // ── Search: looked up across EVERY page, not just the one on screen.
        $term = trim((string) $request->query('search', ''));
        if ($term !== '') {
            $this->applyPaymentSearch($query, $term);
        }

        // 10 a page. The id is a tie-breaker so two payments made in the same second
        // can never swap places (or repeat) between page 1 and page 2.
        $page = $query->orderByDesc('paid_at')->orderByDesc('id')->paginate(10);

        // Only the years this tourist actually paid in — what the date picker offers.
        $years = TourGuideBooking::where('tourist_id', $userId)
            ->whereNotNull('paid_at')
            ->selectRaw('YEAR(paid_at) as y')
            ->distinct()
            ->orderByDesc('y')
            ->pluck('y')
            ->map(fn($y) => (int) $y)
            ->values();

        return response()->json([
            'data'    => collect($page->items())->map(fn($b) => $this->formatPaymentHistoryRow($b))->values(),
            'meta'    => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'total'        => $page->total(),
                'from'         => $page->firstItem(),
                'to'           => $page->lastItem(),
            ],
            'filters' => ['years' => $years],
        ]);
    }

    // What a tourist can type into the search bar. It matches what they SEE on the
    // card and receipt — package name, guide, reference, booking ID ("#1A2B3C4D"),
    // the payment method and booking type as worded on screen — not just raw codes.
    private function applyPaymentSearch($query, string $term): void
    {
        // A search for "50%" or "a_b" must mean exactly that, not a wildcard.
        $esc    = fn(string $s) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
        $like   = '%' . $esc($term) . '%';
        $idLike = '%' . $esc(ltrim($term, '#')) . '%';
        $lower  = mb_strtolower($term);

        $methods = ['gcash' => 'GCash', 'card' => 'Card', 'paymaya' => 'Maya', 'qrph' => 'QR Ph'];
        $types   = ['package' => 'package tour', 'custom' => 'custom booking', 'service_only' => 'service booking'];

        $query->where(function ($q) use ($like, $idLike, $lower, $methods, $types) {
            $q->where('payment_reference', 'like', $like)
              ->orWhere('id', 'like', $idLike)
              ->orWhereHas('package',   fn($p) => $p->where('name', 'like', $like))
              ->orWhereHas('tourGuide', fn($g) => $g->where('full_name', 'like', $like));

            if (mb_strlen($lower) >= 2) {
                foreach ($methods as $code => $label) {
                    if (str_contains(mb_strtolower($label), $lower) || str_contains($code, $lower)) {
                        $q->orWhere('payment_method', $code);
                    }
                }
            }
            if (mb_strlen($lower) >= 3) {
                foreach ($types as $type => $label) {
                    if (str_contains($label, $lower)) $q->orWhere('booking_type', $type);
                }
            }
        });
    }

    // Shared by the list row and the receipt detail — same numbers, same
    // labels, so the two views can never disagree with each other.
    private function formatPaymentHistoryRow(TourGuideBooking $b): array
    {
        $typeLabel = match ($b->booking_type) {
            'package'      => 'Package Tour',
            'custom'       => 'Custom Booking',
            'service_only' => 'Service Booking',
            default        => ucfirst($b->booking_type),
        };

        $title = match ($b->booking_type) {
            'package'      => $b->package?->name ?? 'Package Tour',
            'custom'       => 'Custom Tour',
            'service_only' => 'Service Booking',
            default        => 'Booking',
        };

        // What was actually charged through the app: full price for a
        // package, the 20% downpayment for custom/service_only.
        $amountCharged = $b->booking_type === 'package'
            ? (float) $b->total_price
            : round((float) $b->total_price * 0.20, 2);

        return [
            'id'              => $b->id,
            'booking_type'    => $b->booking_type,
            'type_label'      => $typeLabel,
            'title'           => $title,
            'amount'          => $amountCharged,
            'total_price'     => (float) $b->total_price,
            'status'          => $b->status,
            'payment_method'  => $b->payment_method,
            'payment_reference' => $b->payment_reference,
            'paid_at'         => $b->paid_at,
            'booking_date'    => $b->booking_date,
            'end_date'        => $b->end_date,
            'group_size'      => $b->group_size,
            'meeting_point'   => $b->meeting_point,
            'guide_name'      => $b->tourGuide?->full_name,
            'guide_rating'    => $b->tourGuide?->average_rating ?? null,
        ];
    }

    // ── POST /api/bookings/package/payment-link ───────────────
    public function createPackagePaymentLink(Request $request)
    {
        if ($msg = \App\Support\BookingLimit::exceeded($request->user()->id, 'package')) {
            return response()->json(['message' => $msg], 422);
        }

        $validated = $request->validate([
            'package_id'    => 'required|uuid|exists:packages,id',
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
            'booking_date'  => 'required|date|after_or_equal:' . now()->addDays(3)->toDateString(),
            'group_size'    => 'required|integer|min:1',
            'meeting_point' => 'nullable|string|max:255',
            'notes'         => 'nullable|string|max:500',
        ]);

        $package = Package::findOrFail($validated['package_id']);

        // The package itself must be bookable: not archived, switched on,
        // has attractions, and EVERY attraction in it is open (approved,
        // active, not archived). The app greys these out, but this is the
        // real gate — a stale screen or a direct request must still fail.
        if ($reason = $this->packageUnavailableReason($package)) {
            return response()->json(['message' => $reason], 422);
        }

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

        $totalPrice = round($package->price * $validated['group_size'], 2);

        // Saved in the database BEFORE the payment link exists, so a paid
        // payment can always be matched to what was booked, even if the app
        // reloads, the server restarts or the cache is cleared.
        $pending = PendingPayment::create([
            'id'         => (string) Str::uuid(),
            'tourist_id' => $request->user()->id,
            'kind'       => 'package',
            'payload'    => [
                'tourist_id'    => $request->user()->id,
                'package_id'    => $package->id,
                'tour_guide_id' => $guide->id,
                'booking_date'  => $validated['booking_date'],
                'group_size'    => $validated['group_size'],
                'meeting_point' => $validated['meeting_point'] ?? null,
                'notes'         => $validated['notes'] ?? null,
                'total_price'   => $totalPrice,
                'booking_type'  => 'package',
            ],
            'amount'     => $totalPrice,
            'status'     => 'pending',
            'expires_at' => now()->addHours(self::PAYMENT_DRAFT_TTL_HOURS),
        ]);

        try {
            $paymongo = new PayMongoService();
            $link     = $paymongo->createPaymentLink(
                bookingId:   $pending->id,
                amount:      $totalPrice,
                description: "Package Booking: {$package->name}",
            );

            $pending->update(['paymongo_link_id' => $link['link_id']]);

            return response()->json([
                'checkout_url'   => $link['checkout_url'],
                'reference'      => $link['reference'],
                'link_id'        => $link['link_id'],
                'draft_id'       => $pending->id,
                'net_amount'     => $link['net_amount'],
                'charged_amount' => $link['charged_amount'],
                'fee_amount'     => $link['fee_amount'],
            ]);

        } catch (\Exception $e) {
            // No link was created, so nothing can be paid against this row.
            $pending->update(['status' => 'cancelled', 'failure_reason' => 'link creation failed', 'resolved_at' => now()]);
            return response()->json([
                'message' => 'Failed to create payment link: ' . $e->getMessage(),
            ], 500);
        }
    }

    // ── POST /api/bookings/package/confirm-draft ──────────────
    // The app's own confirm call, the webhook, the recovery check and the
    // cleanup job can all try to turn the same paid payment into a booking at
    // once. The lock makes them take turns, so one payment never makes two bookings.
    public function confirmPackageDraft(Request $request)
    {
        $linkId = (string) $request->input('link_id');
        if ($linkId === '') {
            return $this->doConfirmPackageDraft($request);
        }
        try {
            return cache()->lock("confirm_link:{$linkId}", 30)->block(10, fn () => $this->doConfirmPackageDraft($request));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            return response()->json(['message' => 'Payment is still being confirmed. Please check your bookings in a moment.'], 409);
        }
    }

    // ── GET /api/bookings/package/recover-pending ─────────────
    // Called by the app on launch and whenever it returns to the foreground.
    // If the app was closed or reloaded while the tourist paid, the booking is
    // created here instead of being lost.
    public function recoverPendingPackagePayments(Request $request)
    {
        $rows = PendingPayment::where('tourist_id', $request->user()->id)
            ->where('kind', 'package')
            ->where('status', 'pending')
            ->whereNotNull('paymongo_link_id')
            ->where('created_at', '>=', now()->subHours(self::PAYMENT_DRAFT_TTL_HOURS))
            ->latest()->limit(5)->get();

        $recovered = [];
        $stillPending = 0;

        foreach ($rows as $row) {
            $res  = $this->confirmPackageDraft(Request::create('/', 'POST', ['link_id' => $row->paymongo_link_id]));
            $code = $res->getStatusCode();
            $body = json_decode($res->getContent(), true) ?: [];

            if ($code === 200) {
                $recovered[] = $body['data'] ?? null;
            } elseif ($code === 422 && ($body['status'] ?? '') !== 'expired' && isset($body['status'])) {
                $stillPending++;
            } elseif ($code >= 500 || $code === 409) {
                $stillPending++;
            }
        }

        return response()->json([
            'recovered' => array_values(array_filter($recovered)),
            'pending'   => $stillPending,
        ]);
    }

    private function doConfirmPackageDraft(Request $request)
    {
        $validated = $request->validate([
            'link_id' => 'required|string',
        ]);
        $linkId = $validated['link_id'];

        $row = PendingPayment::where('paymongo_link_id', $linkId)->first();

        $existing = TourGuideBooking::where('paymongo_link_id', $linkId)->first();
        if ($existing) {
            if ($row && $row->status !== 'confirmed') {
                $row->update(['status' => 'confirmed', 'booking_id' => $existing->id, 'resolved_at' => now()]);
            }
            return response()->json([
                'message' => 'Payment confirmed and booking created!',
                'data'    => $this->formatBooking($existing->load(['tourGuide', 'package', 'tourist'])),
            ]);
        }

        if (!$row) {
            return response()->json(['message' => 'Booking draft expired or not found.'], 404);
        }

        try {
            $paymongo = new PayMongoService();
            $details  = $paymongo->getLinkDetails($linkId);
            $status   = $details['status'];

            // PayMongo is the source of truth. Even if our own row was already
            // marked expired, a payment that actually went through still gets its booking.
            if ($status !== 'paid') {
                if ($status === 'expired') {
                    if ($row->status === 'pending') {
                        $row->update(['status' => 'expired', 'resolved_at' => now()]);
                    }
                    return response()->json([
                        'status'  => 'expired',
                        'message' => 'Your payment session has expired. You have not been charged.',
                    ], 422);
                }
                return response()->json([
                    'status'  => $status,
                    'message' => 'Payment not completed yet.',
                ], 422);
            }

            $draft = $row->payload;

            if (!Availability::isAvailable($draft['tour_guide_id'], $draft['booking_date'])) {
                // Paid, but the slot was taken meanwhile: keep the record for an admin.
                $row->update([
                    'status'         => 'needs_review',
                    'failure_reason' => 'Paid, but the guide is no longer available on ' . $draft['booking_date'],
                ]);
                Log::warning('Paid package payment needs review', ['pending_payment' => $row->id, 'link_id' => $linkId]);
                return response()->json([
                    'message' => 'This guide was just booked by someone else. Your payment has been recorded and an admin will assign you another guide.',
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
                'paymongo_link_id'  => $linkId,
                'payment_reference' => $linkId,
                'payment_method'    => $details['method'] ?? null,
                'paid_at'           => now(),
            ]);

            Availability::block($draft['tour_guide_id'], $draft['booking_date']);

            $row->update(['status' => 'confirmed', 'booking_id' => $booking->id, 'resolved_at' => now()]);

            $booking->load(['tourGuide', 'package', 'tourist']);
            $this->notifyBookingPaid($booking);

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
            $details  = $paymongo->getLinkDetails($booking->paymongo_link_id);
            $status   = $details['status'];

            if ($status === 'paid') {
                $booking->update([
                    'status'            => 'paid',
                    'payment_reference' => $booking->paymongo_reference,
                    'payment_method'    => $details['method'] ?? null,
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

        // Leaves a trace of EVERY call, so it is clear whether PayMongo reaches the server at all.
        Log::info('PayMongo webhook: received', [
            'has_signature' => (bool) $signature,
            'bytes'         => strlen($rawPayload),
        ]);

        if (!$paymongo->verifyWebhookSignature($rawPayload, $signature)) {
            Log::warning('PayMongo webhook: invalid signature');
            return response()->json(['message' => 'Invalid signature'], 400);
        }

        $event     = json_decode($rawPayload, true);
        $eventType = $event['data']['attributes']['type'] ?? null;

        Log::info('PayMongo webhook: event', ['type' => $eventType]);

        if ($eventType !== 'checkout_session.payment.paid') {
            return response()->json(['message' => 'Event ignored'], 200);
        }

        $sessionId = $paymongo->extractCheckoutSessionId($event);
        if (!$sessionId) {
            Log::warning('PayMongo webhook: no session id found in event', ['event' => $event]);
            return response()->json(['message' => 'No session id found'], 200);
        }

        // Package payments: matched through the saved pending payment.
        if (PendingPayment::where('paymongo_link_id', $sessionId)->exists()) {
            $res  = $this->confirmPackageDraft(Request::create('/', 'POST', ['link_id' => $sessionId]));
            $code = $res->getStatusCode();
            // A temporary failure answers with an error so PayMongo retries the webhook.
            if ($code >= 500 || $code === 409) {
                return response()->json(['message' => 'Temporary problem, please retry'], 500);
            }
            return response()->json(['message' => 'Processed'], 200);
        }

        $booking = TourGuideBooking::where('paymongo_link_id', $sessionId)->first();

        $alreadyProcessed = $booking && in_array($booking->status, ['paid', 'partially_paid'], true);

        if ($booking && !$alreadyProcessed) {
            $isServiceOnly = $booking->booking_type === 'service_only';
            $isCustom      = $booking->booking_type === 'custom';

            $booking->update([
                'status'            => 'paid',
                'payment_reference' => $sessionId,
                'paid_at'           => now(),
            ]);

            if ($isServiceOnly) {
                (new ServiceOnlyBookingController())->blockProvidersForBooking($booking);
            } elseif ($isCustom) {
                // FIX: previously fell through to the generic
                // 'elseif ($booking->tour_guide_id)' branch below, which
                // only ever blocks the guide's own SINGLE booking_date —
                // wrong for a multi-day custom trip (the guide's whole
                // range is blocked separately, once payment is confirmed,
                // by CustomBookingController::lockInGuideForBooking()), and it
                // never touches any service attached to the trip at
                // all. This is the same gap CustomBookingController's
                // own checkPaymentStatus() already fixes for the
                // app-polling path; this covers the OTHER path — when
                // PayMongo's servers call this webhook directly instead.
                (new CustomBookingController())->blockServicesForBooking($booking);
                (new CustomBookingController())->lockInGuideForBooking($booking);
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
        if ($msg = \App\Support\BookingLimit::exceeded($request->user()->id, 'custom')) {
            return response()->json(['message' => $msg], 422);
        }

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

        // Every chosen attraction must be open: approved, active, not
        // archived, and not blocked on the booking date.
        $problems = AttractionRules::problemsFor($validated['spot_ids']);
        if ($problems) {
            return response()->json(['message' => AttractionRules::summary($problems)], 422);
        }
        $bookingDay = Carbon::parse($validated['booking_date']);
        foreach (TouristAttraction::whereIn('id', $validated['spot_ids'])->get() as $spot) {
            if ($block = $spot->isBlockedOn($bookingDay)) {
                return response()->json([
                    'message' => "{$spot->name} is closed on {$bookingDay->toDateString()}: {$block['reason']}. Please pick a different attraction.",
                ], 422);
            }
        }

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
        $totalPrice    = round($guideCost + $servicesTotal, 2);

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
            ->orderByDesc('created_at')   // newest booking first (it used to sort by trip date)
            ->orderByDesc('booking_date')
            ->get();

        // Everything formatBooking() would otherwise look up one booking at
        // a time (services, per-service statuses, ratings, attraction
        // names, package attractions) is fetched once for the whole list.
        $ctx = $this->bookingContext($bookings);

        return response()->json([
            'data' => $bookings->map(fn($b) => $this->formatBooking($b, $ctx))->values(),
        ]);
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

        // Custom tour: the guide is asked again, so their 12-hour window
        // restarts (and the pending services' too — providers couldn't see
        // the tour while it was rejected) and the guide is told.
        if ($booking->booking_type === 'custom') {
            $custom = new CustomBookingController();
            // Sending the whole tour again: every rejected service goes back to its provider too.
            DB::table('booking_service_statuses')
                ->where('booking_id', $booking->id)
                ->where('status', 'rejected')
                ->update(['status' => 'pending', 'rejection_reason' => null, 'was_resubmitted' => true, 'updated_at' => now()]);
            $custom->restartApprovalClocks($booking);   // guide part back to pending + clocks + tells the guide
            $custom->syncCustomStatus($booking);
        }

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

    // public: the admin "Payment Issues" page calls this after reassigning a paid payment to a new guide.
    public function notifyBookingPaid(TourGuideBooking $booking): void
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
        $whenTxt   = \App\Support\Notify::when($booking);
        $paidTitle = $isPartial ? '✅ Downpayment Received!' : '✅ Booking Confirmed & Paid!';
        $paidMsg   = $isPartial
            ? "Your 20% downpayment for {$label} on {$whenTxt} was received. The rest is due later."
            : "Your booking for {$label} on {$whenTxt} is confirmed!";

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
                    'message'      => "{$booking->tourist?->full_name} paid the downpayment for {$label} on {$whenTxt}.",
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
            'message'      => "You have a new booking from {$booking->tourist?->full_name} for {$label} on {$whenTxt}.",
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

        // Wrapped in try/catch: the payment itself is already confirmed and saved
        // by this point — a broadcasting failure (Reverb not running, or the host
        // blocking long-lived background services) must never turn a SUCCESSFUL
        // payment into an error response. Without this, the exact same bug hit
        // check-in: the real work was done, but an unguarded broadcast() call
        // crashed the whole request afterward.
        try {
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
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('BookingPaid broadcast failed (payment itself still succeeded): ' . $e->getMessage());
        }
    }

    // ── Format helpers ────────────────────────────────────────

    // ── Batch prefetch for the My Bookings list ────────────────
    private function bookingContext($bookings): array
    {
        $ids = $bookings->pluck('id');

        $statuses = $ids->isEmpty() ? collect()
            : BookingServiceStatus::whereIn('booking_id', $ids)->get()->groupBy('booking_id');
        $ratings = $ids->isEmpty() ? collect()
            : ServiceRating::whereIn('booking_id', $ids)->get()->groupBy('booking_id');

        $serviceIds = $bookings
            ->filter(fn($b) => in_array($b->booking_type, ['service_only', 'custom'], true))
            ->flatMap(fn($b) => (array) ($b->services ?? []))
            ->merge($statuses->flatten(1)->pluck('service_id'))
            ->filter()->unique()->values();
        $services = $serviceIds->isEmpty() ? collect()
            : Service::whereIn('id', $serviceIds)->get()->keyBy('id');

        $spotIds = collect();
        foreach ($bookings as $b) {
            if ($b->booking_type !== 'custom') continue;
            $raw = $b->itinerary;
            if (is_string($raw)) $raw = json_decode($raw, true);
            if (!empty($raw)) {
                $spotIds = $spotIds->merge(collect($raw)->pluck('spot_ids')->flatten());
            } elseif (!empty($b->spot_ids)) {
                $spotIds = $spotIds->merge((array) $b->spot_ids);
            }
        }
        $spotIds   = $spotIds->filter()->unique()->values();
        $spotNames = $spotIds->isEmpty() ? collect()
            : TouristAttraction::whereIn('id', $spotIds)->pluck('name', 'id');

        return [
            'statuses'  => $statuses,
            'ratings'   => $ratings,
            'services'  => $services,
            'spotNames' => $spotNames,
            'spotPool'  => $this->spotPoolFor($bookings->pluck('package')->filter()),
        ];
    }

    // The services attached to a booking (prefetched when $ctx is given).
    private function servicesOf(TourGuideBooking $b, ?array $ctx)
    {
        if ($ctx) {
            return $ctx['services']->only((array) ($b->services ?? []))->values();
        }
        return Service::whereIn('id', $b->services ?? [])->get();
    }

    private function statusRowsOf(TourGuideBooking $b, ?array $ctx)
    {
        return $ctx
            ? $ctx['statuses']->get($b->id, collect())
            : BookingServiceStatus::where('booking_id', $b->id)->get();
    }

    private function serviceRatingsOf(TourGuideBooking $b, ?array $ctx)
    {
        return $ctx
            ? $ctx['ratings']->get($b->id, collect())
            : ServiceRating::where('booking_id', $b->id)->get();
    }

    private function computeServiceOnlyAmounts(TourGuideBooking $b, ?array $ctx = null)
    {
        $services = $this->servicesOf($b, $ctx);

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

    // Full per-service details for a CUSTOM booking's add-on services.
    // The booking's own `services` column only holds bare ids, and each
    // service's schedule (date/time, or check-in/check-out for a stay),
    // route and approval status live on its BookingServiceStatus row —
    // so without this the tourist's screen had nothing real to show
    // (blank names, ₱0 rows). Amounts use the same formulas
    // CustomBookingController::store() charged with: price x nights for
    // accommodation, base fare + per-km x the picked route's distance
    // for transport, plain price otherwise.
    private function computeCustomServiceDetails(TourGuideBooking $b, ?array $ctx = null): array
    {
        if (empty($b->services)) return [];

        $rows     = $this->statusRowsOf($b, $ctx);
        $services = $this->servicesOf($b, $ctx)->keyBy('id');
        $toDate   = fn($v) => $v ? \Carbon\Carbon::parse($v)->toDateString() : null;

        return $rows->map(function ($row) use ($services, $toDate) {
            $s = $services->get($row->service_id);
            if (!$s) return null;

            $isTransport     = $s->base_fare !== null || $s->price_per_km !== null;
            $isAccommodation = (int) $s->category_id === 23;

            $checkIn  = $toDate($row->service_check_in);
            $checkOut = $toDate($row->service_check_out);
            $nights   = ($isAccommodation && $checkIn && $checkOut)
                ? max(1, \Carbon\Carbon::parse($checkIn)->diffInDays(\Carbon\Carbon::parse($checkOut)))
                : null;

            $route = null;
            if ($row->service_meeting_point) {
                $decoded = json_decode($row->service_meeting_point, true);
                if (is_array($decoded)) $route = $decoded;
            }
            $distanceKm = $row->service_distance_km !== null
                ? (float) $row->service_distance_km
                : (float) ($route['distance_km'] ?? 0);

            if ($isTransport) {
                $amount = $s->computeTransportFare($distanceKm) ?? 0;
            } elseif ($isAccommodation) {
                $amount = (float) ($s->price ?? 0) * ($nights ?? 1);
            } else {
                $amount = (float) ($s->price ?? 0);
            }

            return [
                'id'               => $s->id,
                'name'             => $s->name,
                'price'            => $s->price,
                'base_fare'        => $s->base_fare,
                'price_per_km'     => $s->price_per_km,
                'category_id'      => $s->category_id,
                'is_transport'     => $isTransport,
                'is_accommodation' => $isAccommodation,
                'status'           => $row->status,
                'rejection_reason' => $row->rejection_reason,
                'date'             => $toDate($row->service_date),
                'time'             => $row->service_time ? substr($row->service_time, 0, 5) : null,
                'check_in'         => $checkIn,
                'check_out'        => $checkOut,
                'nights'           => $nights,
                'distance_km'      => $isTransport ? round($distanceKm, 2) : null,
                'duration_min'     => $route['duration_min'] ?? null,
                // The saved pickup/destination points, so the tourist's
                // edit-and-resubmit sheet can open the map already
                // showing the route they originally picked.
                'pickup'           => $route['pickup'] ?? null,
                'destination'      => $route['destination'] ?? null,
                'amount'           => round((float) $amount, 2),
                // When this provider's 12-hour window ends (pending only)
                'respond_by'       => $row->status === 'pending'
                    ? \Carbon\Carbon::parse($row->updated_at)->addHours(12)->toIso8601String()
                    : null,
            ];
        })->filter()->values()->all();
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

    private function formatBooking(TourGuideBooking $b, ?array $ctx = null): array
    {
        // service_only always shows the computed estimate. A custom
        // booking pays the same 20% downpayment + QR Ph fee, so it gets
        // the same estimate until a real fee has actually been recorded.
        $serviceOnlyFee = $b->booking_type === 'service_only'
            ? $this->computeServiceOnlyFee($b)
            : (($b->booking_type === 'custom' && (float) $b->fee_amount <= 0)
                ? $this->computeServiceOnlyFee($b)
                : null);

        // Custom only: each add-on service's real details, and the price
        // split into its parts. The itinerary charge is derived by
        // subtraction from the stored total so the lines always add up
        // to the total the tourist is actually charged, even if the
        // admin later changes the daily rate.
        $customServiceDetails = $b->booking_type === 'custom'
            ? $this->computeCustomServiceDetails($b, $ctx)
            : [];
        $customPricing = null;
        if ($b->booking_type === 'custom') {
            $servicesTotal  = round((float) collect($customServiceDetails)->sum('amount'), 2);
            $itineraryDays  = max(1, \Carbon\Carbon::parse($b->booking_date)->diffInDays(\Carbon\Carbon::parse($b->end_date ?? $b->booking_date)) + 1);
            $itineraryTotal = max(0, round((float) $b->total_price - $servicesTotal, 2));
            $customPricing  = [
                'days'                   => $itineraryDays,
                'itinerary_total'        => $itineraryTotal,
                'itinerary_rate_per_day' => round($itineraryTotal / $itineraryDays, 2),
                'services_total'         => $servicesTotal,
                'downpayment'            => round((float) $b->total_price * 0.20, 2),
            ];
        }

        $serviceOnlyLabel = '—';
        if ($b->booking_type === 'service_only') {
            $names = $this->servicesOf($b, $ctx)->pluck('name');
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

        // ── New: resolves each itinerary day's spot_ids into actual
        // attraction names for the tourist's own view — same logic
        // already built for GuideApiController::formatBooking(), since
        // the raw 'itinerary' column only ever stores UUIDs.
        $itinerary = null;
        // Decoded here in case the model doesn't cast 'itinerary' to an
        // array (then it arrives as a raw JSON string).
        $rawItinerary = $b->itinerary;
        if (is_string($rawItinerary)) $rawItinerary = json_decode($rawItinerary, true);
        if ($b->booking_type === 'custom' && !empty($rawItinerary)) {
            $allSpotIds = collect($rawItinerary)->pluck('spot_ids')->flatten()->unique()->values()->all();
            $spotNames  = $ctx
                ? $ctx['spotNames']
                : TouristAttraction::whereIn('id', $allSpotIds)->pluck('name', 'id');

            $itinerary = collect($rawItinerary)->map(function ($day) use ($spotNames) {
                return [
                    'date' => $day['date'] ?? null,
                    'spots' => collect($day['spot_ids'] ?? [])
                        ->map(fn($id) => ['id' => $id, 'name' => $spotNames->get($id, 'Unknown Spot')])
                        ->values(),
                ];
            })->values();
        }

        $flatSpots = null;
        if ($b->booking_type === 'custom' && empty($itinerary) && !empty($b->spot_ids)) {
            $names = $ctx
                ? $ctx['spotNames']
                : TouristAttraction::whereIn('id', $b->spot_ids)->pluck('name', 'id');
            $flatSpots = collect($b->spot_ids)
                ->map(fn($id) => ['id' => $id, 'name' => $names->get($id, 'Unknown Spot')])
                ->values();
        }

        return [
            'id'                 => $b->id,
            'booking_type'       => $b->booking_type,
            'label'              => $label,
            'package'            => $b->package ? $this->formatPackage($b->package, $ctx['spotPool'] ?? null) : null,
            'service'            => $b->service ? ['id' => $b->service->id, 'name' => $b->service->name] : null,
            'spot_ids'           => $b->spot_ids ?? [],
            'itinerary'          => $itinerary,
            'spots'              => $flatSpots,
            'tour_guide_id'      => $b->tour_guide_id,
            // Custom tour: the GUIDE's own part (pending / accepted / rejected),
            // separate from the tour's overall status
            'guide_status'       => $b->booking_type === 'custom' ? ($b->guide_status ?? 'pending') : null,
            // Custom tour: when the guide's 12-hour window ends (still waiting only)
            'guide_respond_by'   => ($b->booking_type === 'custom' && $b->status === 'pending' && ($b->guide_status ?? 'pending') === 'pending')
                ? \Carbon\Carbon::parse($b->guide_requested_at ?? $b->created_at)->addHours(12)->toIso8601String()
                : null,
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
                ? $this->serviceRatingsOf($b, $ctx)->isNotEmpty()
                : null,
            'my_service_ratings' => in_array($b->booking_type, ['service_only', 'custom'], true)
                ? $this->serviceRatingsOf($b, $ctx)
                    ->map(fn($r) => [
                        'service_id'     => $r->service_id,
                        'rating'         => $r->rating,
                        'comment'        => $r->comment,
                        'is_anonymous'   => $r->is_anonymous,
                    ])
                : [],
            'notes'              => $b->notes,
            'services'           => $b->booking_type === 'service_only'
                ? $this->computeServiceOnlyAmounts($b, $ctx)
                : ($b->booking_type === 'custom' ? $customServiceDetails : ($b->services ?? [])),
            'custom_pricing'     => $customPricing,
            'service_statuses'   => in_array($b->booking_type, ['service_only', 'custom'], true)
                ? $this->statusRowsOf($b, $ctx)
                    ->map(function ($row) use ($ctx) {
                        $service = $ctx ? $ctx['services']->get($row->service_id) : Service::find($row->service_id);
                        return [
                            'service_id'       => $row->service_id,
                            'service_name'     => $service?->name ?? 'Service',
                            'status'           => $row->status,
                            'rejection_reason' => $row->rejection_reason,
                            'is_transport'     => $service && ($service->base_fare !== null || $service->price_per_km !== null),
                        ];
                    })
                : [],
            // Parts of an unpaid booking that can no longer be honoured (archived /
            // switched-off / blocked service, or a guide taken by someone else).
            // When an approved booking must be paid by, or it is cancelled automatically.
            'payment_due_at'     => (function () use ($b) {
                try {
                    return PaymentWindow::sync($b)?->toIso8601String();
                } catch (\Throwable $e) {
                    Log::warning('PaymentWindow failed for booking ' . $b->id . ': ' . $e->getMessage());
                    return null;
                }
            })(),
            'unavailable'        => (function () use ($b) {
                // Never let this warning break the whole bookings list.
                try {
                    return BookingBlockers::forBooking($b);
                } catch (\Throwable $e) {
                    Log::warning('BookingBlockers failed for booking ' . $b->id . ': ' . $e->getMessage());
                    return [];
                }
            })(),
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
            // Needed by the app's "New" (recently created OR updated) and its
            // latest-updated-first ordering — it was never being sent.
            'updated_at'         => $b->updated_at,
        ];
    }

    // Why a package cannot be booked right now, or null when it can.
    // Date-specific attraction closures are handled separately by
    // Package::isAvailableOnDate(); this covers the "blanket" reasons.
    private function packageUnavailableReason(Package $p): ?string
    {
        if ($p->is_archived) return 'This package is no longer offered.';
        if (!$p->is_active)  return 'This package is currently unavailable.';

        $ids = $p->spot_ids;
        if (is_string($ids)) $ids = json_decode($ids, true);
        $ids = is_array($ids) ? $ids : [];

        if (empty($ids)) return 'This package has no attractions yet, so it cannot be booked.';

        $problems = AttractionRules::problemsFor($ids);
        return $problems
            ? 'This package is unavailable. ' . AttractionRules::summary($problems)
            : null;
    }

    // All non-archived attractions used by the given packages, keyed by id,
    // loaded in a single query.
    private function spotPoolFor($packages)
    {
        $ids = collect($packages)
            ->flatMap(function ($p) {
                $x = $p->spot_ids;
                if (is_string($x)) $x = json_decode($x, true);
                return is_array($x) ? $x : [];
            })
            ->unique()->values();

        if ($ids->isEmpty()) return collect();

        return TouristAttraction::whereIn('id', $ids)
            ->where('is_archived', false)
            ->with(['category', 'barangay'])
            ->get()
            ->keyBy('id');
    }

    private function formatPackage(Package $p, $spotPool = null): array
    {
        $spots = collect();
        if (!empty($p->spot_ids)) {
            $pool = $spotPool ?? $this->spotPoolFor([$p]);
            $spots = $pool->only((array) $p->spot_ids)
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

        // The model's own check is kept, but archived / un-approved
        // attractions and an empty package are caught here too, with the
        // same rule the booking endpoints enforce.
        if ($ownReason = $this->packageUnavailableReason($p)) {
            $availability = ['available' => false, 'reason' => $ownReason];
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