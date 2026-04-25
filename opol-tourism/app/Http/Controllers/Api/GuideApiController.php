<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class GuideApiController extends Controller
{
    public function profile()
    {
        $user = Auth::user()->load('barangay');
        return response()->json([
            'id'          => $user->id,
            'full_name'   => $user->full_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'bio'         => $user->bio,
            'avatar_url'  => $user->avatar_url,
            'barangay'    => $user->barangay?->name,
            'barangay_id' => $user->barangay_id,
            'role'        => $user->role,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();
        $request->validate([
            'full_name' => 'required|string|max:255',
            'phone'     => 'nullable|string|max:20',
            'bio'       => 'nullable|string',
        ]);

        $user->update([
            'full_name' => $request->full_name,
            'phone'     => $request->phone,
            'bio'       => $request->bio,
        ]);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user'    => $user,
        ]);
    }

    public function bookings(Request $request)
    {
        $guideId  = Auth::id();
        $status   = $request->get('status');
        $upcoming = $request->get('upcoming');

        $query = DB::table('tour_guide_bookings as b')
            ->join('profiles as t', 'b.tourist_id', '=', 't.id')
            ->join('tour_packages as p', 'b.package_id', '=', 'p.id')
            ->where('b.tour_guide_id', $guideId)
            ->select(
                'b.id',
                'b.booking_date',
                'b.start_time',
                'b.end_time',
                'b.meeting_point',
                'b.group_size',
                'b.notes',
                'b.status',
                'b.total_price',
                'b.rejection_reason',
                'b.created_at',
                't.full_name as tourist_name',
                't.avatar_url as tourist_avatar',
                'p.name as package_name',
                'p.price as package_price',
                'p.duration_hours'
            )
            ->orderBy('b.booking_date', 'desc');

        if ($status) {
            $query->where('b.status', $status);
        }

        if ($upcoming) {
            $query->where('b.booking_date', '>=', now())
                  ->where('b.status', 'accepted')
                  ->orderBy('b.booking_date', 'asc')
                  ->limit(5);
        }

        return response()->json($query->get());
    }

    public function updateBookingStatus(Request $request, $id)
    {
        $request->validate([
            // ✅ Guide can set accepted, rejected, or pending_confirmation (mark as done)
            // Guide CANNOT set completed — only tourist can confirm completion
            'status'           => 'required|in:accepted,rejected,pending_confirmation',
            'rejection_reason' => 'nullable|string|required_if:status,rejected',
        ]);

        $booking = DB::table('tour_guide_bookings')
            ->where('id', $id)
            ->where('tour_guide_id', Auth::id())
            ->first();

        if (!$booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        // Extra guard — prevent guide from directly completing
        if ($request->status === 'completed') {
            return response()->json(['message' => 'Only the tourist can confirm tour completion.'], 403);
        }

        $updateData = [
            'status'     => $request->status,
            'updated_at' => now(),
        ];

        if ($request->status === 'rejected') {
            $updateData['rejection_reason'] = $request->rejection_reason;
        }

        DB::table('tour_guide_bookings')
            ->where('id', $id)
            ->update($updateData);

        return response()->json(['message' => 'Booking status updated successfully.']);
    }

    public function earningsSummary()
    {
        $guideId = Auth::id();
        $month   = now()->month;
        $year    = now()->year;

        $completed = DB::table('tour_guide_bookings as b')
            ->join('tour_packages as p', 'b.package_id', '=', 'p.id')
            ->where('b.tour_guide_id', $guideId)
            ->where('b.status', 'completed')
            ->whereMonth('b.booking_date', $month)
            ->whereYear('b.booking_date', $year)
            ->select(
                DB::raw('COUNT(*) as total_packages'),
                DB::raw('SUM(b.total_price) as total_earnings')
            )
            ->first();

        $salaryItem = DB::table('salary_request_items as si')
            ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
            ->where('si.tour_guide_id', $guideId)
            ->where('sr.month', $month)
            ->where('sr.year', $year)
            ->select('si.is_paid', 'si.paid_at', 'sr.status as request_status')
            ->first();

        return response()->json([
            'month'          => $month,
            'year'           => $year,
            'total_packages' => $completed->total_packages ?? 0,
            'total_earnings' => $completed->total_earnings ?? 0,
            'payment_status' => $salaryItem?->is_paid ? 'paid' : 'pending',
            'paid_at'        => $salaryItem?->paid_at,
        ]);
    }

    public function earningsHistory()
    {
        $guideId = Auth::id();

        $history = DB::table('tour_guide_bookings as b')
            ->join('tour_packages as p', 'b.package_id', '=', 'p.id')
            ->where('b.tour_guide_id', $guideId)
            ->where('b.status', 'completed')
            ->select(
                DB::raw('EXTRACT(MONTH FROM b.booking_date) as month'),
                DB::raw('EXTRACT(YEAR FROM b.booking_date) as year'),
                DB::raw('COUNT(*) as total_packages'),
                DB::raw('SUM(b.total_price) as total_earnings')
            )
            ->groupBy(
                DB::raw('EXTRACT(YEAR FROM b.booking_date)'),
                DB::raw('EXTRACT(MONTH FROM b.booking_date)')
            )
            ->orderBy(DB::raw('EXTRACT(YEAR FROM b.booking_date)'), 'desc')
            ->orderBy(DB::raw('EXTRACT(MONTH FROM b.booking_date)'), 'desc')
            ->get();

        $result = $history->map(function ($item) use ($guideId) {
            $salaryItem = DB::table('salary_request_items as si')
                ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
                ->where('si.tour_guide_id', $guideId)
                ->where('sr.month', $item->month)
                ->where('sr.year', $item->year)
                ->select('si.is_paid', 'si.paid_at')
                ->first();

            return [
                'month'          => (int) $item->month,
                'year'           => (int) $item->year,
                'total_packages' => $item->total_packages,
                'total_earnings' => $item->total_earnings,
                'is_paid'        => $salaryItem?->is_paid ?? false,
                'paid_at'        => $salaryItem?->paid_at,
            ];
        });

        return response()->json($result);
    }

    // ── GET /api/guide/ratings ───────────────────────────────
    // Guide sees their own ratings & reviews
    public function ratings()
    {
        $guideId = Auth::id();

        $ratings = DB::table('tour_guide_ratings as r')
            ->join('tour_guide_bookings as b', 'r.booking_id', '=', 'b.id')
            ->join('profiles as t', 'r.tourist_id', '=', 't.id')
            ->join('tour_packages as p', 'b.package_id', '=', 'p.id')
            ->where('b.tour_guide_id', $guideId)
            ->select(
                'r.id',
                'r.rating',
                'r.comment',
                'r.created_at',
                't.full_name as tourist_name',
                't.avatar_url as tourist_avatar',
                'p.name as package_name'
            )
            ->orderByDesc('r.created_at')
            ->get();

        $avg   = $ratings->count() > 0 ? round($ratings->avg('rating'), 1) : 0;
        $total = $ratings->count();

        $breakdown = [];
        for ($i = 5; $i >= 1; $i--) {
            $breakdown[$i] = $ratings->where('rating', $i)->count();
        }

        return response()->json([
            'avg_rating' => $avg,
            'total'      => $total,
            'breakdown'  => $breakdown,
            'reviews'    => $ratings->values(),
        ]);
    }
}
