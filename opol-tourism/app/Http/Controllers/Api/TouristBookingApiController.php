<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TouristBookingApiController extends Controller
{
    // ── GET /api/guides ──────────────────────────────────────────
    // List all available tour guides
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

    // ── POST /api/bookings ───────────────────────────────────────
    // Create a new booking: guide + spot + optional services
    public function create(Request $request)
    {
        $validated = $request->validate([
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
            'spot_id'       => 'required|uuid|exists:tourist_attractions,id',
            'booking_date'  => 'required|date|after:today',
            'start_time'    => 'nullable|date_format:H:i',
            'end_time'      => 'nullable|date_format:H:i',
            'group_size'    => 'required|integer|min:1',
            'meeting_point' => 'nullable|string|max:255',
            'notes'         => 'nullable|string|max:500',
            'services'      => 'nullable|array',
            'services.*.id'               => 'required|uuid',
            'services.*.name'             => 'required|string',
            'services.*.price_at_booking' => 'required|numeric|min:0',
        ]);

        // Get guide's rate
        $guide = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->findOrFail($validated['tour_guide_id']);

        $guideRate   = (float) ($guide->guide_rate ?? 0);
        $services    = $validated['services'] ?? [];
        $servicesSum = collect($services)->sum('price_at_booking');
        $totalPrice  = ($guideRate * $validated['group_size']) + $servicesSum;

        $booking = TourGuideBooking::create([
            'id'            => Str::uuid(),
            'tourist_id'    => $request->user()->id,
            'tour_guide_id' => $validated['tour_guide_id'],
            'spot_id'       => $validated['spot_id'],
            'booking_date'  => $validated['booking_date'],
            'start_time'    => $validated['start_time'] ?? null,
            'end_time'      => $validated['end_time'] ?? null,
            'group_size'    => $validated['group_size'],
            'meeting_point' => $validated['meeting_point'] ?? null,
            'notes'         => $validated['notes'] ?? null,
            'services'      => !empty($services) ? $services : null,
            'guide_rate'    => $guideRate,
            'total_price'   => $totalPrice,
            'status'        => 'pending',
        ]);

        $booking->load(['tourGuide', 'spot']);

        return response()->json([
            'message' => 'Booking submitted successfully.',
            'data'    => $this->formatBooking($booking),
        ], 201);
    }

    // ── GET /api/bookings/mine ───────────────────────────────────
    public function mine(Request $request)
    {
        $bookings = TourGuideBooking::where('tourist_id', $request->user()->id)
            ->with(['tourGuide', 'spot', 'rating'])
            ->orderByDesc('booking_date')
            ->get()
            ->map(fn($b) => $this->formatBooking($b));

        return response()->json(['data' => $bookings]);
    }

    // ── POST /api/bookings/{id}/confirm ─────────────────────────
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
            'review'     => $validated['comment'] ?? null,
        ]);

        return response()->json([
            'message' => 'Rating submitted. Thank you!',
            'data'    => ['rating' => $rating->rating, 'review' => $rating->review],
        ]);
    }

    // ── Format helper ─────────────────────────────────────────────
    private function formatBooking(TourGuideBooking $b): array
    {
        return [
            'id'               => $b->id,
            'spot_name'        => $b->spot?->name ?? '—',
            'spot_image'       => $b->spot?->image_url ?? null,
            'guide_name'       => $b->tourGuide?->full_name ?? '—',
            'guide_avatar'     => $b->tourGuide?->avatar_url ?? null,
            'guide_rate'       => (float) $b->guide_rate,
            'booking_date'     => $b->booking_date,
            'start_time'       => $b->start_time,
            'end_time'         => $b->end_time,
            'group_size'       => $b->group_size,
            'meeting_point'    => $b->meeting_point,
            'notes'            => $b->notes,
            'services'         => $b->services ?? [],
            'total_price'      => (float) $b->total_price,
            'status'           => $b->status,
            'rejection_reason' => $b->rejection_reason ?? null,
            'rating'           => $b->rating?->rating ?? null,
            'review'           => $b->rating?->review ?? null,
        ];
    }
}