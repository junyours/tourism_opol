<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Product;
use App\Models\TouristAttraction;
use App\Models\Barangay;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user     = Auth::user();
        $profile  = DB::table('profiles')->where('id', $user->id)->first();
        $barangay = $profile ? Barangay::find($profile->barangay_id) : null;

        if (!$barangay) {
            return view('barangay-staff.dashboard', $this->emptyDashboardData());
        }

        $barangayId          = $barangay->id;
        $barangayName        = $barangay->name;
        $barangayDisplayName = $barangay->name;

        // ── Single aggregate per model ─────────────────────────
        $spotStats = DB::table('tourist_attractions')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive
            ')->first();

        $serviceStats = DB::table('services')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive
            ')->first();

        $productStats = DB::table('products')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive
            ')->first();

        // ── Visit stats via join ───────────────────────────────
        $visitStats = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN MONTH(vh.visited_at) = ? AND YEAR(vh.visited_at) = ? THEN 1 ELSE 0 END) as this_month
            ', [now()->month, now()->year])
            ->first();

        $activeTotal   = $spotStats->active + $serviceStats->active + $productStats->active;
        $inactiveTotal = $spotStats->inactive + $serviceStats->inactive + $productStats->inactive;

        $stats = [
            'total_spots'    => $spotStats->total,
            'total_services' => $serviceStats->total,
            'total_products' => $productStats->total,
            'total_visits'   => $visitStats->total ?? 0,
            'active_services'=> $activeTotal,
        ];

        $listingTypes    = ['spots' => $spotStats->total, 'services' => $serviceStats->total, 'products' => $productStats->total];
        $listingStatuses = ['active' => $activeTotal, 'inactive' => $inactiveTotal];

        // ── This month new listings ────────────────────────────
        $thisMonthCounts = DB::table(function ($q) use ($barangayId) {
            $q->selectRaw("'spot' as type, created_at")->from('tourist_attractions')
                ->where('barangay_id', $barangayId)->where('is_archived', false)
                ->unionAll(DB::table('services')->selectRaw("'service' as type, created_at")
                    ->where('barangay_id', $barangayId)->where('is_archived', false))
                ->unionAll(DB::table('products')->selectRaw("'product' as type, created_at")
                    ->where('barangay_id', $barangayId)->where('is_archived', false));
        }, 'all_listings')
            ->whereRaw('MONTH(created_at) = ? AND YEAR(created_at) = ?', [now()->month, now()->year])
            ->selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->pluck('count', 'type');

        $thisMonth = [
            'visits'       => $visitStats->this_month ?? 0,
            'new_spots'    => $thisMonthCounts['spot']    ?? 0,
            'new_services' => $thisMonthCounts['service'] ?? 0,
            'new_products' => $thisMonthCounts['product'] ?? 0,
        ];

        // ── Visits Per Month ───────────────────────────────────
        $visitsPerMonth = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereRaw("vh.visited_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)")
            ->selectRaw("DATE_FORMAT(vh.visited_at, '%b') as month, MONTH(vh.visited_at) as month_num, COUNT(*) as count")
            ->groupByRaw("MONTH(vh.visited_at), DATE_FORMAT(vh.visited_at, '%b')")
            ->orderByRaw("MONTH(vh.visited_at)")
            ->get();
        $visitsPerMonth = $this->fillMissingMonths($visitsPerMonth, 'count');

        // ── New Listings Per Month ─────────────────────────────
        $newListingsPerMonth = DB::table(function ($q) use ($barangayId) {
            $q->selectRaw("created_at")->from('tourist_attractions')
                ->where('barangay_id', $barangayId)->where('is_archived', false)
                ->unionAll(DB::table('services')->selectRaw("created_at")
                    ->where('barangay_id', $barangayId)->where('is_archived', false))
                ->unionAll(DB::table('products')->selectRaw("created_at")
                    ->where('barangay_id', $barangayId)->where('is_archived', false));
        }, 'all_listings')
            ->selectRaw("DATE_FORMAT(created_at, '%b') as month, MONTH(created_at) as month_num, COUNT(*) as count")
            ->whereRaw("created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)")
            ->groupByRaw("MONTH(created_at), DATE_FORMAT(created_at, '%b')")
            ->orderByRaw("MONTH(created_at)")
            ->get();
        $newListingsPerMonth = $this->fillMissingMonths($newListingsPerMonth, 'count');

        // ── Top Visited Spots ──────────────────────────────────
        $topSpots = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->where('ta.is_archived', false)
            ->selectRaw('ta.id, ta.name, COUNT(*) as visit_count')
            ->groupBy('ta.id', 'ta.name')
            ->orderByDesc('visit_count')
            ->limit(5)->get();

        // ── Visitor Sex ────────────────────────────────────────
        $visitorSex = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNotNull('vh.sex')
            ->selectRaw('vh.sex, COUNT(*) as count')
            ->groupBy('vh.sex')
            ->pluck('count', 'sex')
            ->toArray();

        // ── Visitor Origin ─────────────────────────────────────
        $visitorOrigin = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNotNull('vh.origin')
            ->selectRaw('vh.origin, COUNT(*) as count')
            ->groupBy('vh.origin')
            ->orderByDesc('count')
            ->limit(6)->get();

        // ── Recent Activity ────────────────────────────────────
        $recentActivities = DB::table(function ($q) use ($barangayId) {
            $q->select('ta.id', 'ta.name as item_name', 'ta.created_at as activity_date', DB::raw("'spot' as type"))
                ->from('tourist_attractions as ta')
                ->where('ta.barangay_id', $barangayId)->where('ta.is_archived', false)
                ->unionAll(DB::table('services as s')
                    ->select('s.id', 's.name as item_name', 's.created_at as activity_date', DB::raw("'service' as type"))
                    ->where('s.barangay_id', $barangayId)->where('s.is_archived', false))
                ->unionAll(DB::table('products as p')
                    ->select('p.id', 'p.name as item_name', 'p.created_at as activity_date', DB::raw("'product' as type"))
                    ->where('p.barangay_id', $barangayId)->where('p.is_archived', false));
        }, 'activities')
            ->orderByDesc('activity_date')
            ->limit(10)->get();

        // ── Recent Visits ──────────────────────────────────────
        $recentVisits = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->leftJoin('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->where('ta.barangay_id', $barangayId)
            ->select('p.full_name', 'ta.name as spot_name', 'vh.visited_at', 'vh.origin', 'vh.sex')
            ->orderByDesc('vh.visited_at')
            ->limit(10)->get();

        return view('barangay-staff.dashboard', compact(
            'barangayName', 'barangayDisplayName', 'stats', 'listingTypes',
            'visitsPerMonth', 'newListingsPerMonth', 'topSpots',
            'visitorSex', 'visitorOrigin', 'recentActivities',
            'recentVisits', 'thisMonth', 'listingStatuses'
        ));
    }

    private function emptyDashboardData(): array
    {
        return [
            'barangayName'        => 'No Barangay Assigned',
            'barangayDisplayName' => 'No Barangay Assigned',
            'error'               => 'You are not assigned to any barangay. Please contact the administrator.',
            'stats'               => ['total_spots' => 0, 'total_services' => 0, 'total_products' => 0, 'total_visits' => 0, 'active_services' => 0],
            'listingTypes'        => ['spots' => 0, 'services' => 0, 'products' => 0],
            'visitsPerMonth'      => collect([]),
            'newListingsPerMonth' => collect([]),
            'topSpots'            => collect([]),
            'visitorSex'          => [],
            'visitorOrigin'       => collect([]),
            'recentActivities'    => collect([]),
            'recentVisits'        => collect([]),
            'thisMonth'           => ['visits' => 0, 'new_spots' => 0, 'new_services' => 0, 'new_products' => 0],
            'listingStatuses'     => ['active' => 0, 'inactive' => 0],
        ];
    }

    private function fillMissingMonths($data, $valueKey = 'count')
    {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $date      = now()->subMonths($i);
            $monthName = $date->format('M');
            $existing  = $data->firstWhere('month', $monthName);
            $months[]  = $existing ?? (object)[
                'month'     => $monthName,
                'month_num' => $date->month,
                $valueKey   => 0,
            ];
        }
        return collect($months);
    }
}