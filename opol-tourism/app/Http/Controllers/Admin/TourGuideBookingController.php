<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\BookingServiceStatus;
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
    // ── Shared count helper for the stat/type/status filter chips ────
    // Lets each row of chips be scoped by whichever OTHER filter is active:
    // status-chip counts respect the current $type, and type-chip counts
    // respect the current $status. Without this, e.g. filtering to
    // "Custom" would still show status counts for ALL booking types.
    //
    // Pass either $type (to scope by the active type tab, used for the
    // status row) or $bookingType (a fixed type, used for the type row —
    // scoped instead by whatever $status is currently active).
    private function scopedCount(?string $type, ?string $status, ?string $bookingType = null): int
    {
        $query = TourGuideBooking::query();

        if ($bookingType) {
            $query->where('booking_type', $bookingType);
        } elseif ($type && $type !== 'all') {
            $query->where('booking_type', $type);
        }

        if ($status === 'archived') {
            $query->where('is_archived', true);
        } else {
            $query->where('is_archived', false);
            if ($status === 'all' || $status === null) {
                // "All" excludes reassignment-flagged bookings and
                // cancelled ones, same as the main index query.
                $query->whereNotIn('status', ['rejected', 'cancelled']);
            } else {
                $query->where('status', $status);
            }
        }

        return $query->count();
    }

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
            // "All" excludes archived, reassignment-flagged, and
            // cancelled bookings — those only ever show up under their
            // own dedicated filters.
            $query->where('is_archived', false)
                  ->whereNotIn('status', ['rejected', 'cancelled']);
        } else {
            // Every other specific-status view (pending, paid, accepted, completed, rejected, cancelled)
            $query->where('is_archived', false)
                  ->where('status', $status);
        }

        if ($type !== 'all') {
            $query->where('booking_type', $type);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('tourist', fn($q) => $q->where('full_name', 'like', "%{$search}%"))
                  ->orWhereHas('tourGuide', fn($q) => $q->where('full_name', 'like', "%{$search}%"))
                  // Payment transaction reference (human-readable, when set)
                  ->orWhere('payment_reference', 'like', "%{$search}%")
                  // PayMongo's own link id — fallback payment ref when
                  // payment_reference isn't populated
                  ->orWhere('paymongo_link_id', 'like', "%{$search}%")
                  // Booking's own id ("Booking Ref #") — always exists,
                  // even before any payment has been made, so admin can
                  // search by it independent of payment status.
                  ->orWhere('id', 'like', "%{$search}%");
            });
        }

        $bookings = $query->paginate(20)->withQueryString();

        $counts = [
            'all'       => $this->scopedCount($type, 'all'),
            'pending'   => $this->scopedCount($type, 'pending'),
            'paid'      => $this->scopedCount($type, 'paid'),
            'accepted'  => $this->scopedCount($type, 'accepted'),
            // service_only's own equivalent of 'accepted' — powers the
            // dedicated "Approved" tab shown when filtering to that type.
            'approved'  => $this->scopedCount($type, 'approved'),
            'completed' => $this->scopedCount($type, 'completed'),
            // 'rejected' drives the dedicated Reassign tab — separate from "All"
            'rejected'  => $this->scopedCount($type, 'rejected'),
            // 'cancelled' is a real, distinct status (confirmed from
            // ServiceOnlyBookingController::cancel()) — separate from
            // 'rejected' since that's a provider's own decision, while
            // this is the booking simply being given up on (by the
            // tourist, or automatically after 12h with no provider
            // response).
            'cancelled' => $this->scopedCount($type, 'cancelled'),
            'archived'  => $this->scopedCount($type, 'archived'),
        ];

        $typeCounts = [
            'package'      => $this->scopedCount(null, $status, 'package'),
            'custom'       => $this->scopedCount(null, $status, 'custom'),
            'service_only' => $this->scopedCount(null, $status, 'service_only'),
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
        // FIX: previously only accepted 'accepted'/'completed' — 'approved'
        // (service_only's own real status string, submitted by the admin
        // panel's own JS for that booking type) was rejected outright by
        // this validation rule before anything could update at all. This
        // is exactly why clicking Approve on a service_only booking looked
        // like it did nothing: the request never got past validation.
        $validated = $request->validate([
            'status' => 'required|in:accepted,completed,approved',
        ]);

        $booking = TourGuideBooking::with(['tourist', 'package', 'service'])->findOrFail($id);

        if ($booking->booking_type === 'service_only' && $validated['status'] === 'approved') {
            // FIX: service_only doesn't trust its own booking.status column
            // as the source of truth at all — every other part of this app
            // (the provider's own approval flow, the tourist's own booking
            // detail screen) reads from booking_service_statuses instead,
            // one row per service. Writing 'approved' directly to the
            // booking here, the way this method already did for
            // package/custom, would create a real inconsistency: the
            // booking says approved while every individual service
            // underneath still says pending. An admin approving the whole
            // booking approves every service in it, then the booking's own
            // status is derived from those rows — same rule
            // ServiceOnlyBookingController::recomputeOverallStatus() uses
            // everywhere else, so this stays consistent with it rather than
            // introducing a second, divergent way to reach the same state.
            BookingServiceStatus::where('booking_id', $booking->id)
                ->update(['status' => 'approved', 'rejection_reason' => null]);

            $statuses = BookingServiceStatus::where('booking_id', $booking->id)->pluck('status');
            $overall = $statuses->isNotEmpty() && $statuses->every(fn($s) => $s === 'approved')
                ? 'approved'
                : $booking->status;
            $booking->update(['status' => $overall]);
        } else {
            $booking->update([
                'status' => $validated['status'],
            ]);
        }

        // FIX: previously hardcoded $booking->package?->name, which is null
        // for 'custom' and 'service_only' bookings — those notifications
        // rendered with a blank spot. Same fix as notifyBookingPaid() in
        // TouristBookingApiController: use a type-aware label instead.
        $label = match($booking->booking_type) {
            'package'      => $booking->package?->name ?? 'Package Tour',
            'custom'       => 'Custom Tour',
            'service_only' => $booking->service?->name ?? 'Service',
            default        => 'Booking',
        };

        // FIX: this was one shared 'type' => 'booking' for BOTH 'accepted'
        // and 'completed' notifications. A booking can be marked completed
        // from THREE different places in this app — the tourist confirming
        // it themselves, the guide marking it directly, or an admin marking
        // it here — and only the first two had been updated to use
        // 'rating' as their notification type (which the tourist app's
        // Home screen checks for to show the "Rate your guide" action
        // button). This admin path was the one still missing that update,
        // which is exactly why a booking completed by an admin never
        // showed the rating button — the notification existed and looked
        // right, but its type didn't match what the button check expects.
        // 'accepted' correctly stays as 'booking' — there's nothing to
        // rate yet at that stage.
        $messages = [
            'accepted'  => ['✅ Booking Approved!', "Your booking for {$label} on {$booking->booking_date} has been approved!", 'booking'],
            'approved'  => ['✅ Booking Approved!', "Your booking for {$label} on {$booking->booking_date} has been approved!", 'booking'],
            'completed' => ['🎉 Tour Completed!',   "Your {$label} tour is complete. Tap here to rate your guide!", 'rating'],
        ];

        if (isset($messages[$validated['status']])) {
            [$title, $body, $notifType] = $messages[$validated['status']];
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $booking->tourist_id,
                'title'        => $title,
                // FIX: the notifications table has a 'message' column, not
                // 'body'. An earlier change assumed 'body' matched the admin
                // panel/notifications screen, but that assumption was wrong —
                // this caused a "column not found" crash on every insert.
                'message'      => $body,
                'type'         => $notifType,
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        $statusLabel = ucfirst($validated['status']);
        return back()->with('success', "Booking {$statusLabel} successfully.");
    }

    // ── GET /admin/tour-guide-bookings/blocked-guides ─────────
    // Used by the reassign modal to gray out/disable guides who are already
    // blocked on the booking's specific tour date, instead of letting admin
    // submit blind and only finding out via the "not available" error after
    // the fact. Mirrors TouristBookingApiController::guidesBlockedOnDate.
    public function blockedGuidesForDate(Request $request)
    {
        $date = $request->query('date');
        if (!$date) {
            return response()->json(['blocked_guide_ids' => []]);
        }

        $blockedIds = Availability::where('date', $date)
            ->where('status', 'blocked')
            ->pluck('user_id');

        return response()->json(['blocked_guide_ids' => $blockedIds]);
    }

    // ── POST /admin/tour-guide-bookings/{id}/reassign ─────────
    // Unchanged: guide-side reject (status=rejected) still routes here for admin reassignment.
    public function reassign(Request $request, $id)
    {
        $validated = $request->validate([
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
        ]);

        $booking = TourGuideBooking::with(['tourist', 'package', 'tourGuide', 'service'])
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

        $booking->load(['tourist', 'package', 'tourGuide', 'service']);

        // Same type-aware label used in updateStatus() — avoids the blank
        // spot bug for custom/service_only bookings in these notifications too.
        $label = match($booking->booking_type) {
            'package'      => $booking->package?->name ?? 'Package Tour',
            'custom'       => 'Custom Tour',
            'service_only' => $booking->service?->name ?? 'Service',
            default        => 'Booking',
        };

        // Notify new guide (bell)
        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $newGuide->id,
            'title'        => '🔔 New Booking Assigned!',
            'message'      => "You have been assigned a booking from {$booking->tourist?->full_name} for {$label} on {$booking->booking_date}.",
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
            'message'      => "Your tour guide has been updated to {$newGuide->full_name}. Your booking for {$label} on {$booking->booking_date} is still confirmed!",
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
                packageName:  $label,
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
            packageName:  $label,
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