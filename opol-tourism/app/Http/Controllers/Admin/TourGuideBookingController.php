<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\User;
use App\Models\Availability;
use App\Events\BookingPaid;
use App\Mail\BookingPaidMail;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class TourGuideBookingController extends Controller
{
    // ── GET /admin/tour-guide-bookings ────────────────────────
    public function index(Request $request)
    {
        $status = $request->input('status', 'all');
        $type   = $request->input('type', 'all');
        $search = $request->input('search');

        $query = TourGuideBooking::with(['tourist', 'tourGuide', 'package', 'service'])
            ->orderByDesc('created_at');

        if ($status === 'archived') {
            // Archived tab: show archived bookings regardless of status
            $query->where('is_archived', true);
        } elseif ($status === 'all') {
            // "All" excludes archived AND excludes reassignment-flagged bookings —
            // those only ever show up under the dedicated Reassign filter.
            $query->where('is_archived', false)
                  ->where('status', '!=', 'rejected');
        } else {
            // Every other specific-status view (paid, accepted, completed, rejected)
            $query->where('is_archived', false)
                  ->where('status', $status);
        }

        if ($type !== 'all') {
            $query->where('booking_type', $type);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('tourist', fn($q) => $q->where('full_name', 'like', "%{$search}%"))
                  ->orWhereHas('tourGuide', fn($q) => $q->where('full_name', 'like', "%{$search}%"));
            });
        }

        $bookings = $query->paginate(20)->withQueryString();

        $counts = [
            'all'       => TourGuideBooking::where('is_archived', false)->where('status', '!=', 'rejected')->count(),
            'paid'      => TourGuideBooking::where('is_archived', false)->where('status', 'paid')->count(),
            'accepted'  => TourGuideBooking::where('is_archived', false)->where('status', 'accepted')->count(),
            'completed' => TourGuideBooking::where('is_archived', false)->where('status', 'completed')->count(),
            // 'rejected' drives the dedicated Reassign tab — separate from "All"
            'rejected'  => TourGuideBooking::where('is_archived', false)->where('status', 'rejected')->count(),
            'archived'  => TourGuideBooking::where('is_archived', true)->count(),
        ];

        $typeCounts = [
            'package'      => TourGuideBooking::where('is_archived', false)->where('booking_type', 'package')->count(),
            'custom'       => TourGuideBooking::where('is_archived', false)->where('booking_type', 'custom')->count(),
            'service_only' => TourGuideBooking::where('is_archived', false)->where('booking_type', 'service_only')->count(),
        ];

        $guides = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->where('is_archived', false)
            ->get(['id', 'full_name', 'email']);

        return view('admin.tourguides.index', compact(
            'bookings', 'counts', 'typeCounts', 'guides', 'status', 'type', 'search'
        ));
    }

    // ── POST /admin/tour-guide-bookings/{id}/status ───────────
    // Admin-side transitions only: accepted (custom/service types) or completed (any type,
    // works directly from paid — package bookings are considered pre-approved once paid).
    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:accepted,completed',
        ]);

        $booking = TourGuideBooking::with(['tourist', 'package'])->findOrFail($id);

        $booking->update([
            'status' => $validated['status'],
        ]);

        $messages = [
            'accepted'  => ['✅ Booking Approved!', "Your booking for {$booking->package?->name} on {$booking->booking_date} has been approved!"],
            'completed' => ['🏆 Tour Completed!',    "Your tour for {$booking->package?->name} has been marked as completed. Please rate your guide!"],
        ];

        if (isset($messages[$validated['status']])) {
            [$title, $body] = $messages[$validated['status']];
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $booking->tourist_id,
                'title'        => $title,
                'body'         => $body,
                'type'         => 'booking',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        $label = ucfirst($validated['status']);
        return back()->with('success', "Booking {$label} successfully.");
    }

    // ── POST /admin/tour-guide-bookings/{id}/reassign ─────────
    // Unchanged: guide-side reject (status=rejected) still routes here for admin reassignment.
    public function reassign(Request $request, $id)
    {
        $validated = $request->validate([
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
        ]);

        $booking = TourGuideBooking::with(['tourist', 'package', 'tourGuide'])
            ->findOrFail($id);

        if (!in_array($booking->status, ['rejected', 'paid'])) {
            return back()->with('error', 'Only declined or paid bookings can be reassigned.');
        }

        $newGuide = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->findOrFail($validated['tour_guide_id']);

        if (!Availability::isAvailable($newGuide->id, $booking->booking_date)) {
            return back()->with('error', "{$newGuide->full_name} is not available on {$booking->booking_date}.");
        }

        // Unblock old guide
        if ($booking->tour_guide_id) {
            Availability::where('user_id', $booking->tour_guide_id)
                ->where('date', $booking->booking_date)
                ->where('status', 'blocked')
                ->delete();
        }

        // Update booking
        $booking->update([
            'tour_guide_id'    => $newGuide->id,
            'status'           => 'paid',
            'rejection_reason' => null,
        ]);

        // Block new guide
        Availability::block($newGuide->id, $booking->booking_date);

        $booking->load(['tourist', 'package', 'tourGuide']);

        // Notify new guide (bell)
        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $newGuide->id,
            'title'        => '🔔 New Booking Assigned!',
            'body'         => "You have been assigned a booking from {$booking->tourist?->full_name} for {$booking->package?->name} on {$booking->booking_date}.",
            'type'         => 'booking',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // Notify tourist (bell)
        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $booking->tourist_id,
            'title'        => '🔄 Your Guide Has Been Changed',
            'body'         => "Your tour guide has been updated to {$newGuide->full_name}. Your booking for {$booking->package?->name} on {$booking->booking_date} is still confirmed!",
            'type'         => 'booking',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // Email new guide
        if ($newGuide->email) {
            Mail::to($newGuide->email)->queue(new BookingPaidMail(
                guideName:    $newGuide->full_name ?? 'Guide',
                touristName:  $booking->tourist?->full_name ?? 'A tourist',
                packageName:  $booking->package?->name ?? 'Package',
                bookingDate:  $booking->booking_date,
                totalPrice:   (float) $booking->total_price,
                groupSize:    (int)   $booking->group_size,
                meetingPoint: $booking->meeting_point ?? null,
                notes:        $booking->notes ?? null,
                bookingId:    $booking->id,
            ));
        }

        // Broadcast real-time to new guide mobile
        broadcast(new BookingPaid(
            bookingId:    $booking->id,
            guideId:      $newGuide->id,
            touristName:  $booking->tourist?->full_name ?? 'A tourist',
            packageName:  $booking->package?->name ?? 'Package',
            bookingDate:  $booking->booking_date,
            totalPrice:   (float) $booking->total_price,
            groupSize:    (int)   $booking->group_size,
            meetingPoint: $booking->meeting_point ?? null,
            notes:        $booking->notes ?? null,
            paidAt:       now()->toIso8601String(),
        ));

        return back()->with('success', "Booking reassigned to {$newGuide->full_name} successfully!");
    }

    // ── POST /admin/tour-guide-bookings/{id}/archive ──────────
    // Soft-hide: does not delete data, just removes it from the active list.
    public function archive($id)
    {
        $booking = TourGuideBooking::findOrFail($id);

        $booking->update([
            'is_archived' => true,
            'archived_at' => now(),
        ]);

        return back()->with('success', 'Booking archived.');
    }

    // ── POST /admin/tour-guide-bookings/{id}/unarchive ────────
    public function unarchive($id)
    {
        $booking = TourGuideBooking::findOrFail($id);

        $booking->update([
            'is_archived' => false,
            'archived_at' => null,
        ]);

        return back()->with('success', 'Booking restored.');
    }
}