<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourPackage;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TouristBookingApiController extends Controller
{
    // ── GET /api/packages ────────────────────────────────────────
    public function packages()
    {
        $packages = TourPackage::where('is_active', true)
            ->where('is_archived', false)
            ->with('tourGuide:id,full_name,avatar_url')
            ->orderBy('name')
            ->get()
            ->map(fn($p) => [
                'id'             => $p->id,
                'name'           => $p->name,
                'description'    => $p->description,
                'price'          => (float) $p->price,
                'duration_hours' => $p->duration_hours,
                'max_group_size' => $p->max_group_size,
                'meeting_point'  => $p->meeting_point,
                'spots_included' => $p->spots_included ?? [],
                'tour_guide_id'  => $p->tour_guide_id,
                'guide'          => $p->tourGuide ? [
                    'id'        => $p->tourGuide->id,
                    'full_name' => $p->tourGuide->full_name,
                ] : null,
            ]);

        return response()->json(['data' => $packages]);
    }

    // ── GET /api/packages/{id}/guides ────────────────────────────
    public function packageGuides(string $id)
    {
        $package = TourPackage::where('is_active', true)
            ->where('is_archived', false)
            ->findOrFail($id);

        if ($package->tour_guide_id) {
            $guides = User::where('id', $package->tour_guide_id)
                ->where('role', 'tour_guide')
                ->where('is_active', true)
                ->get();
        } else {
            $guides = User::where('role', 'tour_guide')
                ->where('is_active', true)
                ->where('is_archived', false)
                ->get();
        }

        $data = $guides->map(function ($g) {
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
                'avg_rating'  => $avgRating ? round($avgRating, 1) : null,
                'total_tours' => $totalTours,
            ];
        });

        return response()->json(['data' => $data]);
    }

    // ── POST /api/bookings ───────────────────────────────────────
    public function create(Request $request)
    {
        $validated = $request->validate([
            'package_id'    => 'required|uuid|exists:tour_packages,id',
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
            'booking_date'  => 'required|date|after:today',
            'group_size'    => 'required|integer|min:1',
            'notes'         => 'nullable|string|max:500',
            'meeting_point' => 'nullable|string|max:255',
        ]);

        $package = TourPackage::where('is_active', true)
            ->where('is_archived', false)
            ->findOrFail($validated['package_id']);

        if ($package->tour_guide_id && $package->tour_guide_id !== $validated['tour_guide_id']) {
            return response()->json([
                'message' => 'This guide is not assigned to the selected package.',
            ], 422);
        }

        if ($validated['group_size'] > $package->max_group_size) {
            return response()->json([
                'message' => "Group size exceeds the maximum of {$package->max_group_size} for this package.",
            ], 422);
        }

        $booking = TourGuideBooking::create([
            'id'            => Str::uuid(),
            'tourist_id'    => $request->user()->id,
            'tour_guide_id' => $validated['tour_guide_id'],
            'package_id'    => $validated['package_id'],
            'booking_date'  => $validated['booking_date'],
            'group_size'    => $validated['group_size'],
            'notes'         => $validated['notes'] ?? null,
            'meeting_point' => $validated['meeting_point'] ?? $package->meeting_point,
            'total_price'   => $package->price,
            'status'        => 'pending',
        ]);

        $booking->load(['package', 'tourGuide']);

        return response()->json([
            'message' => 'Booking submitted successfully.',
            'data'    => [
                'id'            => $booking->id,
                'package_name'  => $booking->package?->name,
                'guide_name'    => $booking->tourGuide?->full_name,
                'booking_date'  => $booking->booking_date,
                'group_size'    => $booking->group_size,
                'total_price'   => (float) $booking->total_price,
                'status'        => $booking->status,
                'meeting_point' => $booking->meeting_point,
            ],
        ], 201);
    }

    // ── GET /api/bookings/mine ───────────────────────────────────
    public function mine(Request $request)
    {
        $bookings = TourGuideBooking::where('tourist_id', $request->user()->id)
            ->with(['package', 'tourGuide', 'rating'])
            ->orderByDesc('booking_date')
            ->get()
            ->map(fn($b) => [
                'id'               => $b->id,
                'package_name'     => $b->package?->name ?? 'Package',
                'guide_name'       => $b->tourGuide?->full_name ?? 'Guide',
                'guide_avatar'     => $b->tourGuide?->avatar_url ?? null,
                'booking_date'     => $b->booking_date,
                'group_size'       => $b->group_size,
                'total_price'      => (float) $b->total_price,
                'status'           => $b->status,
                'meeting_point'    => $b->meeting_point,
                'rejection_reason' => $b->rejection_reason ?? null,
                'rating'           => $b->rating?->rating,
                'review'           => $b->rating?->review, // ← fixed: was ->comment
            ]);

        return response()->json(['data' => $bookings]);
    }

    // ── POST /api/bookings/{id}/confirm ─────────────────────────
    // Tourist confirms tour is done → status: completed → rating unlocked
    public function confirm(Request $request, string $id)
    {
        $booking = TourGuideBooking::where('id', $id)
            ->where('tourist_id', $request->user()->id)
            ->where('status', 'pending_confirmation')
            ->firstOrFail();

        $booking->update(['status' => 'completed']);

        return response()->json([
            'message' => 'Tour confirmed as completed. You can now rate your guide!',
            'data'    => ['id' => $booking->id, 'status' => 'completed'],
        ]);
    }

    // ── POST /api/bookings/{id}/rate ─────────────────────────────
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
            'id'         => Str::uuid(),
            'booking_id' => $booking->id,
            'tourist_id' => $request->user()->id,
            'rating'     => $validated['rating'],
            'review'     => $validated['comment'] ?? null, // ← fixed: column is "review" not "comment"
        ]);

        return response()->json([
            'message' => 'Rating submitted. Thank you!',
            'data'    => ['rating' => $rating->rating, 'review' => $rating->review],
        ]);
    }
}
