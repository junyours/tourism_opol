<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TourGuideBooking;
use App\Models\BookingServiceStatus;
use App\Models\User;
use App\Models\Availability;
use App\Models\Setting;
use App\Models\PendingPayment;
use Illuminate\Support\Facades\Log;
use App\Events\BookingPaid;
use App\Mail\BookingPaidMail;
use Illuminate\Http\Request;
use App\Support\Notify;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class TourGuideBookingController extends Controller
{
    // ── Count helpers for the stat / type chips ──────────────────────
    // Each row of chips is scoped by whichever OTHER filter is active:
    // status-chip counts respect the current $type, and type-chip counts
    // respect the current $status. Previously this was 12 separate COUNT
    // queries on every page load; it is now 2 (same definitions, same numbers).
    private function statusCounts(?string $type): array
    {
        $q = TourGuideBooking::query();
        if ($type && $type !== 'all') {
            $q->where('booking_type', $type);
        }

        $r = $q->selectRaw("
            SUM(is_archived = 0 AND status NOT IN ('rejected','cancelled'))  as c_all,
            SUM(is_archived = 0 AND status = 'pending')                      as c_pending,
            SUM(is_archived = 0 AND status = 'paid')                         as c_paid,
            SUM(is_archived = 0 AND status = 'accepted')                     as c_accepted,
            SUM(is_archived = 0 AND status = 'approved')                     as c_approved,
            SUM(is_archived = 0 AND status = 'completed')                    as c_completed,
            SUM(is_archived = 0 AND status = 'rejected')                     as c_rejected,
            SUM(is_archived = 0 AND status = 'cancelled')                    as c_cancelled,
            SUM(is_archived = 0 AND booking_type = 'custom' AND status = 'paid'
                AND (guide_status IS NULL OR guide_status != 'completed'))   as c_reassigning,
            SUM(is_archived = 1)                                             as c_archived
        ")->first();

        return [
            'all'         => (int) $r->c_all,
            'pending'     => (int) $r->c_pending,
            'paid'        => (int) $r->c_paid,
            'accepted'    => (int) $r->c_accepted,
            // service_only's own equivalent of 'accepted' (the "Approved" tab).
            'approved'    => (int) $r->c_approved,
            'completed'   => (int) $r->c_completed,
            // 'rejected' drives the dedicated Reassign tab — separate from "All"
            'rejected'    => (int) $r->c_rejected,
            // Custom tours: paid tours that can still be reassigned
            'reassigning' => (int) $r->c_reassigning,
            // 'cancelled' is distinct from 'rejected' (a provider's own decision):
            // the booking was given up on by the tourist, or auto-cancelled after
            // 12h with no provider response.
            'cancelled'   => (int) $r->c_cancelled,
            'archived'    => (int) $r->c_archived,
        ];
    }

    private function typeCounts(?string $status): array
    {
        $q = TourGuideBooking::query()->whereIn('booking_type', ['package', 'custom', 'service_only']);

        if ($status === 'archived') {
            $q->where('is_archived', true);
        } elseif ($status === 'reassigning') {
            $this->applyReassignable($q);
        } else {
            $q->where('is_archived', false);
            if ($status === 'all' || $status === null) {
                $q->whereNotIn('status', ['rejected', 'cancelled']);
            } else {
                $q->where('status', $status);
            }
        }

        $rows = $q->selectRaw('booking_type, COUNT(*) as c')->groupBy('booking_type')->pluck('c', 'booking_type');

        return [
            'package'      => (int) ($rows['package'] ?? 0),
            'custom'       => (int) ($rows['custom'] ?? 0),
            'service_only' => (int) ($rows['service_only'] ?? 0),
        ];
    }

    // The "Reassigning" view for CUSTOM tours: paid tours that can still be handed
    // to another guide — the exact rule that decides whether "Change guide" is
    // offered (paid, guide's part not yet completed). Used by both the list and
    // the pill's count, so the pill, its number and the button can never disagree.
    // Before payment nothing is reassigned — the tourist changes the guide.
    private function applyReassignable($query)
    {
        return $query->where('is_archived', false)
            ->where('booking_type', 'custom')
            ->where('status', 'paid')
            ->where(function ($q) {
                $q->whereNull('guide_status')->orWhere('guide_status', '!=', 'completed');
            });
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
        } elseif ($status === 'reassigning') {
            // Custom tours only — see applyReassignable()
            $this->applyReassignable($query);
        } else {
            // Every other specific-status view (pending, paid, accepted, completed, rejected, cancelled)
            $query->where('is_archived', false)
                  ->where('status', $status);
        }

        if ($type === 'payment_issues') {
            // The Payment Issues pill shows its own list instead of bookings.
            $query->whereRaw('1 = 0');
        } elseif ($type !== 'all') {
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

        $counts     = $this->statusCounts($type);
        $typeCounts = $this->typeCounts($status);

        $guides = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->where('is_archived', false)
            ->get(['id', 'full_name', 'email']);

        $customTourRate = (float) Setting::get('custom_tour_daily_rate', 500);

        // Package payments that were paid but could not become a booking
        // (the guide was taken in the meantime). The red number on the
        // "Payment Issues" pill is this count; it drops as they are handled.
        $issueCount = PendingPayment::where('status', 'needs_review')->count();
        $issues     = $type === 'payment_issues' ? $this->loadPaymentIssues() : collect();

        // The table rows used to look up their services / service statuses /
        // itinerary spot names one booking at a time (up to ~4 queries per row,
        // so ~80 on a full page). Load them for the whole page in 3 queries and
        // let the view just look them up.
        $items  = $bookings->getCollection();
        $toList = function ($v) {
            if (is_string($v)) $v = json_decode($v, true);
            return is_array($v) ? $v : [];
        };

        $svcIds = $items->flatMap(fn ($b) => $toList($b->services))->filter()->unique()->values()->all();
        $serviceMap = $svcIds ? \App\Models\Service::whereIn('id', $svcIds)->get()->keyBy('id') : collect();

        $statusIds = $items->whereIn('booking_type', ['service_only', 'custom'])->pluck('id')->all();
        $statusMap = $statusIds
            ? BookingServiceStatus::whereIn('booking_id', $statusIds)->get()->groupBy('booking_id')
            : collect();

        $spotIds = $items->where('booking_type', 'custom')
            ->flatMap(fn ($b) => collect($toList($b->itinerary))
                ->flatMap(fn ($d) => is_array($d) ? $toList($d['spot_ids'] ?? []) : []))
            ->filter()->unique()->values()->all();
        $spotNames = $spotIds ? \App\Models\TouristAttraction::whereIn('id', $spotIds)->pluck('name', 'id') : collect();

        return view('admin.tourguides.index', compact(
            'bookings', 'counts', 'typeCounts', 'guides', 'status', 'type', 'search', 'customTourRate',
            'issues', 'issueCount', 'serviceMap', 'statusMap', 'spotNames'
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
            'status'           => 'required|in:accepted,completed,approved,rejected',
            'rejection_reason' => 'nullable|string|max:500|required_if:status,rejected',
        ]);

        $booking = TourGuideBooking::with(['tourist', 'package', 'service'])->findOrFail($id);

        // A CUSTOM tour has its own lifecycle (pending -> accepted by the
        // guide -> paid -> completed), so the admin acting on the guide's
        // part follows the same rules the guide does. Rejecting only
        // exists for custom tours here.
        if ($booking->booking_type === 'custom') {
            if ($guard = $this->customStatusGuard($booking, $validated['status'])) {
                return back()->with('error', $guard);
            }
        } elseif ($validated['status'] === 'rejected') {
            return back()->with('error', 'Only a custom tour can be rejected from here.');
        }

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
        } elseif ($booking->booking_type === 'custom' && in_array($validated['status'], ['accepted', 'rejected', 'completed'], true)) {
            // For a custom tour, accepting / rejecting is the decision on the
            // GUIDE's part only. The tour's overall status is worked out from
            // all its parts: it becomes Rejected only when the guide AND every
            // service are rejected, and otherwise stays Pending.
            $custom = new \App\Http\Controllers\Api\CustomBookingController();
            $custom->setGuideStatus($booking, $validated['status'], $validated['rejection_reason'] ?? null);
            $custom->syncCustomStatus($booking);

            if ($validated['status'] === 'completed') {
                // This completes the GUIDE's part. The tour itself becomes Completed
                // (and the tourist is told, and can rate) only once every service is
                // completed too — syncCustomStatus already did that if they were.
                return back()->with('success', $booking->status === 'completed'
                    ? 'Tour completed.'
                    : 'Guide part marked completed — the tour completes once every service is done too.');
            }
        } else {
            // A reason only belongs to a rejection. Accepting / completing
            // clears any old one, otherwise a tour that was once rejected
            // (say, auto-rejected) keeps showing that reason after it is
            // approved.
            $booking->update([
                'status'           => $validated['status'],
                'rejection_reason' => $validated['status'] === 'rejected'
                    ? $validated['rejection_reason']
                    : null,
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
            'rejected'  => ['❌ Guide declined',    "Your tour guide was declined for your {$label}: " . ($validated['rejection_reason'] ?? 'no reason given') . '. Open your booking to choose another guide.', 'booking'],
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

    // What the admin may do for a custom tour's GUIDE part, given where it
    // is in its lifecycle. Returns an error message, or null if allowed.
    private function customStatusGuard(TourGuideBooking $booking, string $status): ?string
    {
        if ($booking->is_archived) return 'This booking is archived.';

        switch ($status) {
            case 'accepted':
                if ($booking->status !== 'pending' || ($booking->guide_status ?? 'pending') !== 'pending') {
                    return 'The guide has already answered this tour.';
                }
                // Same rule the guide's own accept enforces: the guide must
                // be free on every day. (Nothing is blocked on accept — the
                // calendar is only blocked once the tourist has paid.)
                $conflicts = [];
                $cursor = \Carbon\Carbon::parse($booking->booking_date)->startOfDay();
                $end    = \Carbon\Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay();
                while ($cursor->lte($end)) {
                    if (!Availability::isAvailable($booking->tour_guide_id, $cursor->toDateString())) {
                        $conflicts[] = $cursor->toDateString();
                    }
                    $cursor->addDay();
                }
                return empty($conflicts)
                    ? null
                    : 'The guide is already booked or unavailable on: ' . implode(', ', $conflicts) . '.';

            case 'rejected':
                // Rejecting rejects the GUIDE's part only — see the note in updateStatus().
                return (in_array($booking->status, ['pending', 'accepted'])
                        && in_array($booking->guide_status ?? 'pending', ['pending', 'accepted']))
                    ? null
                    : 'The guide part of this tour can no longer be rejected.';

            case 'completed':
                if ($booking->status !== 'paid') {
                    return 'A custom tour can only be completed after the downpayment is paid.';
                }
                if (($booking->guide_status ?? '') === 'completed') {
                    return 'The guide part of this tour is already completed.';
                }
                return null;
        }

        return 'That action is not valid for a custom tour.';
    }

    // ── POST /admin/tour-guide-bookings/{id}/service-status ───
    // Approve or reject ONE add-on service of a custom tour on its
    // provider's behalf. Only that service's own row changes — the
    // booking's status belongs to the guide's part and is never rolled up
    // from the services. The tourist can pay once the guide has accepted
    // AND every service is approved.
    public function updateServiceStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'service_id' => 'required|string',
            'status'     => 'required|in:approved,rejected,completed',
            'reason'     => 'nullable|string|max:500|required_if:status,rejected',
        ]);

        $booking = TourGuideBooking::where('booking_type', 'custom')->findOrFail($id);

        // Approve/reject happen while the tour is still being decided;
        // completing a service only makes sense once the tour is paid.
        $completing = $validated['status'] === 'completed';
        if ($completing) {
            if ($booking->is_archived || !in_array($booking->status, ['paid', 'completed'])) {
                return back()->with('error', 'A service can only be marked completed after the tour has been paid.');
            }
        } elseif ($booking->is_archived || !in_array($booking->status, ['pending', 'accepted'])) {
            return back()->with('error', 'Services can only be approved or rejected while the tour is pending or accepted.');
        }

        $rowQuery = BookingServiceStatus::where('booking_id', $booking->id)
            ->where('service_id', $validated['service_id']);
        $existingRow = (clone $rowQuery)->first();
        if (!$existingRow) {
            return back()->with('error', 'That service is not part of this booking.');
        }

        if ($completing) {
            if ($existingRow->status !== 'approved') {
                return back()->with('error', 'Only an approved service can be marked completed.');
            }
            $rowQuery->update(['status' => 'completed', 'rejection_reason' => null, 'was_resubmitted' => false]);
            $doneName = \App\Models\Service::find($validated['service_id'])?->name ?? 'Service';

            // If this was the last open part (the guide already completed theirs),
            // the whole tour becomes Completed now.
            (new \App\Http\Controllers\Api\CustomBookingController())->syncCustomStatus($booking);
            return back()->with('success', $booking->status === 'completed'
                ? "{$doneName} marked completed — the whole tour is now complete."
                : "{$doneName} marked completed.");
        }

        $approved = $validated['status'] === 'approved';
        $rowQuery->update([
            'status'           => $validated['status'],
            'rejection_reason' => $approved ? null : $validated['reason'],
            'was_resubmitted'  => false,
        ]);

        // Rejecting the last part still standing makes the whole tour Rejected.
        (new \App\Http\Controllers\Api\CustomBookingController())->syncCustomStatus($booking);

        $service = \App\Models\Service::find($validated['service_id']);
        $name    = $service?->name ?? 'A service';

        $notify = function (?string $userId, string $title, string $message) use ($booking) {
            if (!$userId) return;
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $userId,
                'title'        => $title,
                'message'      => $message,
                'type'         => 'booking',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        };

        $notify(
            $booking->tourist_id,
            $approved ? '✅ Service approved' : '❌ Service declined',
            $approved
                ? "{$name} was approved."
                : "{$name} was declined: {$validated['reason']}. Open your booking to edit and resubmit it, or remove it."
        );

        if ($approved && $booking->status === 'accepted'
            && !BookingServiceStatus::where('booking_id', $booking->id)->where('status', '!=', 'approved')->exists()) {
            $notify($booking->tourist_id, '💳 Ready to pay', 'Your guide and every provider have approved your custom tour. You can now pay the 20% downpayment.');
        }

        // The provider hears about it too, so their request doesn't just vanish from Needs Action.
        $notify(
            $service?->provider_id,
            $approved ? '✅ Approved by admin' : '❌ Declined by admin',
            $approved ? "An admin approved the request for {$name}." : "An admin declined the request for {$name}: {$validated['reason']}."
        );

        return back()->with('success', $approved ? "{$name} approved." : "{$name} rejected.");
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

        // Reassigning is for PAID bookings. An unpaid custom tour whose guide
        // said no is not reassigned by the admin — the tourist picks another
        // guide themselves, and the tour stays Pending while other parts are
        // still pending or approved.
        if ($booking->booking_type === 'custom' && $booking->status !== 'paid') {
            return back()->with('error', 'Only a paid custom tour can be reassigned. Before payment, the tourist chooses another guide themselves.');
        }

        $newGuide = User::where('role', 'tour_guide')
            ->where('is_active', true)
            ->findOrFail($validated['tour_guide_id']);

        // Written for PACKAGES (paid up front, single date). A custom tour
        // reaches here only once it is PAID, and it spans several days, so its
        // whole date range is checked and the guide's blocked days move from
        // the old guide to the new one.
        $isCustom   = $booking->booking_type === 'custom';
        $wasPaid    = $booking->status === 'paid';
        $newStatus  = ($isCustom && !$wasPaid) ? 'pending' : 'paid';
        $rangeStart = \Carbon\Carbon::parse($booking->booking_date)->startOfDay();
        $rangeEnd   = $isCustom
            ? \Carbon\Carbon::parse($booking->end_date ?? $booking->booking_date)->startOfDay()
            : $rangeStart->copy();

        if ($isCustom && $newGuide->id === $booking->tour_guide_id) {
            return back()->with('error', 'That guide is already assigned to this tour.');
        }

        $taken = [];
        for ($d = $rangeStart->copy(); $d->lte($rangeEnd); $d->addDay()) {
            if (!Availability::isAvailable($newGuide->id, $d->toDateString())) {
                $taken[] = $d->toDateString();
            }
        }
        if (!empty($taken)) {
            return back()->with('error', "{$newGuide->full_name} is not available on: " . implode(', ', $taken) . '.');
        }

        // Unblock the old guide — only if their days were actually blocked:
        // packages, and custom tours that were already paid. A custom tour
        // rejected before payment never blocked anything.
        if ($booking->tour_guide_id && (!$isCustom || $wasPaid)) {
            Availability::where('user_id', $booking->tour_guide_id)
                ->whereBetween('date', [$rangeStart->toDateString(), $rangeEnd->toDateString()])
                ->where('status', 'blocked')
                ->delete();
        }

        // Update booking
        $update = [
            'tour_guide_id'    => $newGuide->id,
            'status'           => $newStatus,
            'rejection_reason' => null,
        ];
        if ($isCustom) {
            $update['guide_rate'] = $newGuide->guide_rate ?? 0;
        }
        $booking->update($update);

        // Block the new guide — only for a booking that is actually paid.
        if ($newStatus === 'paid') {
            for ($d = $rangeStart->copy(); $d->lte($rangeEnd); $d->addDay()) {
                Availability::block($newGuide->id, $d->toDateString());
            }
        }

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
        // Wrapped in try/catch: the payment itself is already confirmed and saved
        // by this point — a broadcasting failure (Reverb not running, or the host
        // blocking long-lived background services) must never turn a SUCCESSFUL
        // payment into an error response. Without this, the exact same bug hit
        // check-in: the real work was done, but an unguarded broadcast() call
        // crashed the whole request afterward.
        try {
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
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('BookingPaid broadcast failed (reassignment itself still succeeded): ' . $e->getMessage());
        }

        return back()->with('success', "Booking reassigned to {$newGuide->full_name} successfully!");
    }

    // ── Payment Issues ────────────────────────────────────────
    // A package is only booked AFTER it is paid. If two tourists pay for the
    // same guide and date at nearly the same time, the second payment is real
    // but cannot become a booking (that would double-book the guide). Those
    // payments are kept as pending_payments rows with status 'needs_review'
    // and listed here for the admin to handle.
    private function loadPaymentIssues()
    {
        $rows = PendingPayment::where('status', 'needs_review')->orderBy('updated_at')->get();

        $tourists = User::whereIn('id', $rows->pluck('payload.tourist_id')->filter()->unique()->all())
            ->get(['id', 'full_name', 'email'])->keyBy('id');
        $guideRows = User::whereIn('id', $rows->pluck('payload.tour_guide_id')->filter()->unique()->all())
            ->get(['id', 'full_name'])->keyBy('id');
        $packages = \App\Models\Package::whereIn('id', $rows->pluck('payload.package_id')->filter()->unique()->all())
            ->pluck('name', 'id');

        return $rows->map(function ($r) use ($tourists, $guideRows, $packages) {
            $p = $r->payload ?? [];
            return (object) [
                'id'           => $r->id,
                'tourist_name' => $tourists[$p['tourist_id'] ?? null]->full_name ?? 'Unknown tourist',
                'tourist_email'=> $tourists[$p['tourist_id'] ?? null]->email ?? '',
                'package_name' => $packages[$p['package_id'] ?? null] ?? 'Package Tour',
                'guide_id'     => $p['tour_guide_id'] ?? '',
                'guide_name'   => $guideRows[$p['tour_guide_id'] ?? null]->full_name ?? 'Unknown guide',
                'booking_date' => substr((string) ($p['booking_date'] ?? ''), 0, 10),
                'group_size'   => $p['group_size'] ?? 1,
                'amount'       => (float) $r->amount,
                'reason'       => $r->failure_reason,
                'link_id'      => $r->paymongo_link_id,
                'since'        => $r->updated_at,
            ];
        });
    }

    // ── POST /admin/tour-guide-bookings/payment-issues/{id}/reassign ──
    // Gives a paid-but-unbooked payment to a different, free guide. Creates
    // the booking exactly the way a normal payment does, from the saved draft.
    public function reassignPaymentIssue(Request $request, $id)
    {
        $validated = $request->validate([
            'tour_guide_id' => 'required|uuid|exists:profiles,id',
        ]);

        $result = DB::transaction(function () use ($id, $validated) {
            // Lock the row so two admins (or a double click) cannot book it twice.
            $row = PendingPayment::lockForUpdate()->find($id);
            if (!$row || $row->status !== 'needs_review') {
                return ['error' => 'This payment was already handled.'];
            }

            $draft = $row->payload;

            $newGuide = User::where('role', 'tour_guide')
                ->where('is_active', true)
                ->where('is_archived', false)
                ->find($validated['tour_guide_id']);
            if (!$newGuide) {
                return ['error' => 'That guide is not available to be assigned.'];
            }

            if (!Availability::isAvailable($newGuide->id, $draft['booking_date'])) {
                return ['error' => "{$newGuide->full_name} is not available on " . substr($draft['booking_date'], 0, 10) . '.'];
            }

            if (TourGuideBooking::where('paymongo_link_id', $row->paymongo_link_id)->exists()) {
                return ['error' => 'A booking already exists for this payment.'];
            }

            $booking = TourGuideBooking::create([
                'id'                => Str::uuid(),
                'tourist_id'        => $draft['tourist_id'],
                'tour_guide_id'     => $newGuide->id,
                'booking_type'      => $draft['booking_type'] ?? 'package',
                'package_id'        => $draft['package_id'],
                'booking_date'      => $draft['booking_date'],
                'group_size'        => $draft['group_size'],
                'meeting_point'     => $draft['meeting_point'] ?? null,
                'notes'             => $draft['notes'] ?? null,
                'total_price'       => $draft['total_price'],
                'status'            => 'paid',
                'paymongo_link_id'  => $row->paymongo_link_id,
                'payment_reference' => $row->paymongo_link_id,
                'paid_at'           => now(),
            ]);

            Availability::block($newGuide->id, $draft['booking_date']);

            $row->update([
                'status'          => 'confirmed',
                'booking_id'      => $booking->id,
                'resolved_at'     => now(),
                'resolution_note' => "Reassigned to {$newGuide->full_name} by admin",
            ]);

            return ['booking' => $booking, 'guide' => $newGuide];
        });

        if (isset($result['error'])) {
            return back()->with('error', $result['error']);
        }

        $booking  = $result['booking']->load(['tourGuide', 'package', 'tourist']);
        $newGuide = $result['guide'];
        $label    = $booking->package?->name ?? 'Package Tour';

        // Same "payment received" notifications, guide email and live alert a
        // normal paid booking sends. The booking is already saved, so a failure
        // here must never undo or hide the reassignment.
        try {
            app(\App\Http\Controllers\Api\TouristBookingApiController::class)->notifyBookingPaid($booking);
        } catch (\Throwable $e) {
            Log::warning('Payment issue reassigned, but notifying failed: ' . $e->getMessage());
        }

        // Tell the tourist plainly why their guide is not the one they picked.
        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $booking->tourist_id,
            'title'        => '🔄 A different guide was assigned',
            'message'      => "Your first guide was no longer available for {$label} on " . substr((string) $booking->booking_date, 0, 10) . ". {$newGuide->full_name} will be your guide. Your payment is confirmed.",
            'type'         => 'booking',
            'related_type' => 'booking',
            'related_id'   => $booking->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        return back()->with('success', "Booked with {$newGuide->full_name}. The tourist has been notified.");
    }

    // ── POST /admin/tour-guide-bookings/payment-issues/{id}/resolve ──
    // For payments the admin dealt with outside the system (for example a
    // refund made directly in PayMongo). Leaves a note and clears it from the list.
    public function resolvePaymentIssue(Request $request, $id)
    {
        $validated = $request->validate([
            'resolution_note' => 'required|string|max:500',
        ]);

        $row = PendingPayment::where('status', 'needs_review')->find($id);
        if (!$row) {
            return back()->with('error', 'This payment was already handled.');
        }

        $row->update([
            'status'          => 'resolved',
            'resolved_at'     => now(),
            'resolution_note' => $validated['resolution_note'],
        ]);

        // Tell the tourist the admin has looked at it (fixed message — the admin's
        // private note is not sent).
        Notify::to(
            $row->tourist_id,
            '✅ Payment issue reviewed',
            'The admin has reviewed your payment issue and marked it resolved. If you still have questions, please contact the Opol tourism office.',
            (string) $row->id,
            'payment_issue'
        );

        return back()->with('success', 'Marked as resolved.');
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

    // -- GET /admin/tourguides/custom-tour-rate --------------------
    // Powers the "Set Daily Rate" button/modal at the top of this
    // same Tour Guide bookings list - the admin-configurable rate
    // charged per day for a custom tour's itinerary (guide's time +
    // attraction-visiting service, as one flat daily charge; see
    // CustomBookingController's own pricing for why guide_rate/hr
    // itself is no longer used for this).
    public function getCustomTourRate()
    {
        return response()->json([
            'rate' => (float) Setting::get('custom_tour_daily_rate', 500),
        ]);
    }

    // -- POST /admin/tourguides/custom-tour-rate -------------------
    public function updateCustomTourRate(Request $request)
    {
        $validated = $request->validate([
            'rate' => 'required|numeric|min:0',
        ]);

        Setting::set('custom_tour_daily_rate', $validated['rate']);

        return back()->with('success', 'Custom tour daily rate updated.');
    }
}