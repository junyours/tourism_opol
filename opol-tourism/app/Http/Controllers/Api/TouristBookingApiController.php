<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\Package;
use App\Models\Service;
use App\Models\User;
use App\Models\Availability;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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

        // Check guide availability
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

    // ── POST /api/bookings/{id}/confirm-payment ───────────────
    // Package:      pending → paid (mock, skips guide approval for now)
    // Custom:       approved → paid (after guide + providers approve)
    // Service Only: approved → paid (after provider approves)
    //
    // When PayMongo is ready:
    //   1. Create booking (status: pending)
    //   2. Guide/provider approves (status: approved)
    //   3. Tourist pays via PayMongo
    //   4. On webhook/redirect → call this endpoint
    //   5. Status → paid
    // ─────────────────────────────────────────────────────────
    public function confirmPayment(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->whereIn('status', ['pending', 'approved']) // pending = package mock, approved = custom/service after approval
            ->firstOrFail();

        $validated = $request->validate([
            'payment_reference' => 'nullable|string|max:255', // PayMongo reference (future)
        ]);

        $booking->update([
            'status' => 'paid',
            // Uncomment when migration adds these columns:
            // 'payment_reference' => $validated['payment_reference'] ?? null,
            // 'paid_at'           => now(),
        ]);

        return response()->json([
            'message' => 'Payment confirmed. Booking is now paid!',
            'data'    => [
                'id'     => $booking->id,
                'status' => 'paid',
            ],
        ]);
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
                ->map(fn($s) => [
                    'id'    => $s->id,
                    'name'  => $s->name,
                    'price' => $s->price_min,
                ])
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

        $totalPrice = $service->price_min;

        $booking = TourGuideBooking::create([
            'id'           => Str::uuid(),
            'tourist_id'   => $request->user()->id,
            'booking_type' => 'service_only',
            'service_id'   => $service->id,
            'booking_date' => $validated['booking_date'],
            'start_time'   => $validated['start_time'],
            'group_size'   => $validated['group_size'],
            'notes'        => $validated['notes'] ?? null,
            'total_price'  => $totalPrice,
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
            'id'               => $b->id,
            'booking_type'     => $b->booking_type,
            'label'            => $label,
            'package'          => $b->package ? $this->formatPackage($b->package) : null,
            'service'          => $b->service ? [
                'id'   => $b->service->id,
                'name' => $b->service->name,
            ] : null,
            'spot_ids'         => $b->spot_ids ?? [],
            'guide_name'       => $b->tourGuide?->full_name ?? '—',
            'guide_avatar'     => $b->tourGuide?->avatar_url ?? null,
            'guide_rate'       => (float) $b->guide_rate,
            'booking_date'     => $b->booking_date,
            'end_date'         => $b->end_date ?? null,
            'start_time'       => $b->start_time,
            'end_time'         => $b->end_time ?? null,
            'group_size'       => $b->group_size,
            'meeting_point'    => $b->meeting_point,
            'notes'            => $b->notes,
            'services'         => $b->services ?? [],
            'total_price'      => (float) $b->total_price,
            'status'           => $b->status,
            'rejection_reason' => $b->rejection_reason ?? null,
            'rating'           => $b->rating?->rating ?? null,
            'comment'          => $b->rating?->comment ?? null,
            'created_at'       => $b->created_at,
        ];
    }

    private function formatPackage(Package $p): array
    {
        return [
            'id'            => $p->id,
            'name'          => $p->name,
            'description'   => $p->description,
            'price'         => (float) $p->price,
            'image_url'     => $p->image_url,
            'images'        => $p->images ?? [],
            'spot_ids'      => $p->spot_ids ?? [],
            'inclusions'    => $p->inclusions,
            'duration_days' => $p->duration_days,
            'max_pax'       => $p->max_pax,
        ];
    }
}