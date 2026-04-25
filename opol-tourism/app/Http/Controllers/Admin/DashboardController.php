<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TouristAttraction;
use App\Models\Product;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function adminDashboard()
    {
        // ── Core Stats ────────────────────────────────────────
        $stats = [
            'total_spots'    => TouristAttraction::where('is_archived', false)->count(),
            'total_products' => Product::where('is_archived', false)->count(),
            'total_users'    => User::where('is_archived', false)->count(),
            'total_visits'   => DB::table('visit_history')->count(),
        ];

        // ── User Role Breakdown (for pie chart) ───────────────
        $userRoles = User::where('is_archived', false)
            ->selectRaw('role, COUNT(*) as count')
            ->groupBy('role')
            ->pluck('count', 'role')
            ->toArray();

        // ── Visits Per Month (last 6 months) ──────────────────
        $visitsPerMonth = DB::table('visit_history')
            ->selectRaw("DATE_FORMAT(visited_at, '%b') as month, MONTH(visited_at) as month_num, COUNT(*) as count")
            ->whereRaw("visited_at >= NOW() - INTERVAL 6 MONTH")
            ->groupByRaw("MONTH(visited_at), DATE_FORMAT(visited_at, '%b')")
            ->orderByRaw("MONTH(visited_at)")
            ->get();

        // ── New Users Per Month (last 6 months) ───────────────
        $newUsersPerMonth = User::where('is_archived', false)
            ->selectRaw("DATE_FORMAT(created_at, '%b') as month, MONTH(created_at) as month_num, COUNT(*) as count")
            ->whereRaw("created_at >= NOW() - INTERVAL 6 MONTH")
            ->groupByRaw("MONTH(created_at), DATE_FORMAT(created_at, '%b')")
            ->orderByRaw("MONTH(created_at)")
            ->get();

        // ── Top Visited Spots ─────────────────────────────────
        $topSpots = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->selectRaw('ta.name, COUNT(*) as visit_count')
            ->where('ta.is_archived', false)
            ->groupBy('ta.name')
            ->orderByDesc('visit_count')
            ->limit(5)
            ->get();

        // ── Visitor Demographics: Sex breakdown ───────────────
        $visitorSex = DB::table('visit_history')
            ->selectRaw('sex, COUNT(*) as count')
            ->whereNotNull('sex')
            ->groupBy('sex')
            ->pluck('count', 'sex')
            ->toArray();

        // ── Visitor Demographics: Origin breakdown ────────────
        $visitorOrigin = DB::table('visit_history')
            ->selectRaw('origin, COUNT(*) as count')
            ->whereNotNull('origin')
            ->groupBy('origin')
            ->orderByDesc('count')
            ->limit(6)
            ->get();

        // ── Tour Guide Bookings Per Month (last 6 months) ─────
        $bookingsPerMonth = TourGuideBooking::selectRaw("DATE_FORMAT(booking_date, '%b') as month, MONTH(booking_date) as month_num, COUNT(*) as count")
            ->whereRaw("booking_date >= NOW() - INTERVAL 6 MONTH")
            ->groupByRaw("MONTH(booking_date), DATE_FORMAT(booking_date, '%b')")
            ->orderByRaw("MONTH(booking_date)")
            ->get();

        // ── Booking Status Breakdown ──────────────────────────
        $bookingStatuses = TourGuideBooking::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        // ── Recent Visits (last 10) ───────────────────────────
        $recentVisits = DB::table('visit_history as vh')
            ->join('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->select('p.full_name', 'ta.name as spot_name', 'vh.visited_at', 'vh.origin', 'vh.sex')
            ->orderByDesc('vh.visited_at')
            ->limit(10)
            ->get();

        // ── This Month Stats ──────────────────────────────────
        $thisMonth = [
            'visits'   => DB::table('visit_history')->whereMonth('visited_at', now()->month)->whereYear('visited_at', now()->year)->count(),
            'users'    => User::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
            'bookings' => TourGuideBooking::whereMonth('booking_date', now()->month)->whereYear('booking_date', now()->year)->count(),
            'earnings' => TourGuideBooking::where('status', 'completed')->whereMonth('booking_date', now()->month)->whereYear('booking_date', now()->year)->sum('total_price'),
        ];

        // ── Average Guide Rating ──────────────────────────────
        $avgGuideRating = TourGuideRating::avg('rating') ?? 0;

        return view('admin.dashboard', compact(
            'stats',
            'userRoles',
            'visitsPerMonth',
            'newUsersPerMonth',
            'topSpots',
            'visitorSex',
            'visitorOrigin',
            'bookingsPerMonth',
            'bookingStatuses',
            'recentVisits',
            'thisMonth',
            'avgGuideRating'
        ));
    }

    public function settings()
    {
        return view('admin.settings');
    }

    public function updateSettings(Request $request)
    {
        // Add your settings update logic here
        return back()->with('success', 'Settings updated successfully');
    }

    public function activityLogs()
    {
        $logs = DB::table('activity_logs')
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        return view('admin.logs', compact('logs'));
    }

    public function analytics()
    {
        return view('admin.analytics');
    }
}