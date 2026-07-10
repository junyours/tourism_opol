<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Product;
use App\Models\TouristAttraction;
use App\Models\Barangay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class DashboardController extends Controller
{
    // ─────────────────────────────────────────────────────────────
    //  Helpers
    // ─────────────────────────────────────────────────────────────

    /**
     * Apply period-based date filter to a query.
     * Supports: overall (no filter), monthly, weekly.
     */
    private function applyDateFilter($query, Request $request, string $column): void
    {
        $period = $request->input('period', 'overall');

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            $query->whereMonth($column, $month)->whereYear($column, $year);
            return;
        }

        if ($period === 'weekly') {
            [$monday, $sunday] = $this->parseWeekRange($request);
            $query->whereBetween($column, [$monday, $sunday]);
        }
        // 'overall' → no additional filter
    }

    private function parseWeekRange(Request $request): array
    {
        $weekStr = $request->input('week', now()->format('Y-\WW'));
        try {
            [$yearPart, $weekPart] = explode('-W', $weekStr);
            $monday = Carbon::now()->setISODate((int) $yearPart, (int) $weekPart)->startOfDay();
            $sunday = $monday->copy()->addDays(6)->endOfDay();
        } catch (\Throwable $e) {
            $monday = now()->startOfWeek()->startOfDay();
            $sunday = now()->endOfWeek()->endOfDay();
        }
        return [$monday, $sunday];
    }

    private function buildLabel(Request $request): string
    {
        $period = $request->input('period', 'overall');

        switch ($period) {
            case 'monthly':
                $month = (int) $request->input('month', now()->month);
                $year  = (int) $request->input('year',  now()->year);
                return Carbon::create($year, $month)->format('F Y');
            case 'weekly':
                [$monday, $sunday] = $this->parseWeekRange($request);
                return 'Week of ' . $monday->format('M d') . '–' . $sunday->format('M d, Y');
            default:
                return 'Overall';
        }
    }

    private function buildTrendLabel(Request $request): string
    {
        return match ($request->input('period', 'overall')) {
            'monthly' => 'Daily breakdown',
            'weekly'  => 'Day-by-day',
            default   => 'Last 6 months',
        };
    }

    // ─────────────────────────────────────────────────────────────
    //  Period-aware chart builders (scoped to barangay)
    // ─────────────────────────────────────────────────────────────

    private function buildVisitsChart(Request $request, int $barangayId): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');

        $base = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId);

        if ($period === 'overall') {
            return (clone $base)
                ->selectRaw("DATE_FORMAT(vh.visited_at, '%b') as month, MONTH(vh.visited_at) as month_num, COUNT(*) as count")
                ->whereRaw("vh.visited_at >= NOW() - INTERVAL 6 MONTH")
                ->groupByRaw("MONTH(vh.visited_at), DATE_FORMAT(vh.visited_at, '%b')")
                ->orderByRaw("MONTH(vh.visited_at)")
                ->get();
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return (clone $base)
                ->selectRaw("DATE_FORMAT(vh.visited_at, '%e %b') as month, DAY(vh.visited_at) as month_num, COUNT(*) as count")
                ->whereMonth('vh.visited_at', $month)
                ->whereYear('vh.visited_at', $year)
                ->groupByRaw("DAY(vh.visited_at), DATE_FORMAT(vh.visited_at, '%e %b')")
                ->orderByRaw("DAY(vh.visited_at)")
                ->get();
        }

        // weekly
        [$monday, $sunday] = $this->parseWeekRange($request);
        return (clone $base)
            ->selectRaw("DATE_FORMAT(vh.visited_at, '%a') as month, DAYOFWEEK(vh.visited_at) as month_num, COUNT(*) as count")
            ->whereBetween('vh.visited_at', [$monday, $sunday])
            ->groupByRaw("DAYOFWEEK(vh.visited_at), DATE_FORMAT(vh.visited_at, '%a')")
            ->orderByRaw("DAYOFWEEK(vh.visited_at)")
            ->get();
    }

    private function buildNewListingsChart(Request $request, int $barangayId): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');

        $unionQuery = DB::table('tourist_attractions')
            ->selectRaw("created_at")
            ->where('barangay_id', $barangayId)->where('is_archived', false)
            ->unionAll(
                DB::table('services')->selectRaw("created_at")
                    ->where('barangay_id', $barangayId)->where('is_archived', false)
            )
            ->unionAll(
                DB::table('products')->selectRaw("created_at")
                    ->where('barangay_id', $barangayId)->where('is_archived', false)
            );

        $base = DB::table(DB::raw("({$unionQuery->toSql()}) as all_listings"))
            ->mergeBindings($unionQuery);

        if ($period === 'overall') {
            return (clone $base)
                ->selectRaw("DATE_FORMAT(created_at, '%b') as month, MONTH(created_at) as month_num, COUNT(*) as count")
                ->whereRaw("created_at >= NOW() - INTERVAL 6 MONTH")
                ->groupByRaw("MONTH(created_at), DATE_FORMAT(created_at, '%b')")
                ->orderByRaw("MONTH(created_at)")
                ->get();
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return (clone $base)
                ->selectRaw("DATE_FORMAT(created_at, '%e %b') as month, DAY(created_at) as month_num, COUNT(*) as count")
                ->whereMonth('created_at', $month)
                ->whereYear('created_at', $year)
                ->groupByRaw("DAY(created_at), DATE_FORMAT(created_at, '%e %b')")
                ->orderByRaw("DAY(created_at)")
                ->get();
        }

        [$monday, $sunday] = $this->parseWeekRange($request);
        return (clone $base)
            ->selectRaw("DATE_FORMAT(created_at, '%a') as month, DAYOFWEEK(created_at) as month_num, COUNT(*) as count")
            ->whereBetween('created_at', [$monday, $sunday])
            ->groupByRaw("DAYOFWEEK(created_at), DATE_FORMAT(created_at, '%a')")
            ->orderByRaw("DAYOFWEEK(created_at)")
            ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Period-aware stat builders (scoped to barangay)
    // ─────────────────────────────────────────────────────────────

    private function buildVisitCount(Request $request, int $barangayId): int
    {
        $q = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId);
        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q->count();
    }

    private function buildGenderData(Request $request, int $barangayId): array
    {
        $q = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNotNull('vh.sex');
        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q->selectRaw('vh.sex, COUNT(*) as count')
                 ->groupBy('vh.sex')
                 ->pluck('count', 'sex')
                 ->toArray();
    }

    private function buildOriginData(Request $request, int $barangayId): \Illuminate\Support\Collection
    {
        $q = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNotNull('vh.origin');
        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q->selectRaw('vh.origin, COUNT(*) as count')
                 ->groupBy('vh.origin')
                 ->orderByDesc('count')
                 ->get();
    }

    private function buildTopSpots(Request $request, int $barangayId, int $limit = 3): \Illuminate\Support\Collection
    {
        $q = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->where('ta.is_archived', false)
            ->selectRaw('ta.id, ta.name, ta.image_url, ta.images, COUNT(*) as visit_count');
        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q->groupBy('ta.id', 'ta.name', 'ta.image_url', 'ta.images')
                 ->orderByDesc('visit_count')
                 ->limit($limit)
                 ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Top rated spots — scoped to barangay
    //  Condition: 10+ visits (all-time) + at least 1 visible review.
    // ─────────────────────────────────────────────────────────────

    private function buildTopRatedSpots(int $barangayId): \Illuminate\Support\Collection
    {
        // All-time visit totals per spot in this barangay
        $visitCounts = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta_vc', 'vh.tourist_spot_id', '=', 'ta_vc.id')
            ->where('ta_vc.barangay_id', $barangayId)
            ->selectRaw('vh.tourist_spot_id, COUNT(*) as total_visits')
            ->groupBy('vh.tourist_spot_id');

        // Review stats (visible, non-archived)
        $reviewStats = DB::table('reviews')
            ->where('is_archived', false)
            ->where('is_visible', true)
            ->selectRaw('tourist_spot_id, ROUND(AVG(rating),1) as avg_rating, COUNT(*) as rating_count')
            ->groupBy('tourist_spot_id');

        return DB::table('tourist_attractions as ta')
            ->joinSub($visitCounts, 'vc', 'ta.id', '=', 'vc.tourist_spot_id')
            ->joinSub($reviewStats, 'rs', 'ta.id', '=', 'rs.tourist_spot_id')
            ->where('ta.barangay_id', $barangayId)
            ->where('ta.is_archived', false)
            ->where('vc.total_visits', '>=', 10)
            ->selectRaw('
                ta.id,
                ta.name,
                ta.image_url,
                ta.images,
                vc.total_visits  AS visit_count,
                rs.avg_rating,
                rs.rating_count
            ')
            ->orderByDesc('rs.avg_rating')
            ->orderByDesc('vc.total_visits')
            ->limit(3)
            ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Enrich spots with img URL + review stats (if not present)
    // ─────────────────────────────────────────────────────────────

    private function enrichSpots(\Illuminate\Support\Collection $spots): \Illuminate\Support\Collection
    {
        return $spots->map(function ($spot) {
            $images    = json_decode($spot->images ?? '[]', true);
            $raw       = $spot->image_url ?? ($images[0] ?? null);
            $spot->img = $raw ? (str_starts_with($raw, 'http') ? $raw : asset('storage/' . $raw)) : null;

            if (!isset($spot->avg_rating)) {
                $rq = DB::table('reviews')
                    ->where('tourist_spot_id', $spot->id)
                    ->where('is_archived', false)
                    ->where('is_visible', true);
                $avg = $rq->avg('rating');
                $spot->avg_rating   = $avg ? round((float) $avg, 1) : null;
                $spot->rating_count = $rq->count();
            }

            return $spot;
        });
    }

    // ─────────────────────────────────────────────────────────────
    //  Helper: build grouped Recent Visits (main visits + others-only,
    //  each with companions attached), newest first. Scoped to this
    //  barangay only.
    // ─────────────────────────────────────────────────────────────

    private function buildRecentVisits(int $barangayId, int $limit = 10): \Illuminate\Support\Collection
    {
        $mainVisits = DB::table('visit_history as vh')
            ->join('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNull('vh.companion_name')
            ->select(
                'vh.id', 'p.full_name', 'ta.name as spot_name', 'ta.id as spot_id',
                'vh.visited_at', 'vh.origin', 'vh.sex', 'vh.visit_type', 'vh.tourist_id'
            )
            ->orderByDesc('vh.visited_at')
            ->limit($limit)
            ->get()
            ->map(function ($visit) {
                $visit->companions = DB::table('visit_history')
                    ->where('scanned_by', $visit->tourist_id)
                    ->where('tourist_spot_id', $visit->spot_id)
                    ->where('visited_at', $visit->visited_at)
                    ->whereNotNull('companion_name')
                    ->get(['companion_name', 'sex', 'origin']);
                return $visit;
            });

        $othersOnlyVisits = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->join('profiles as p', 'vh.scanned_by', '=', 'p.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNull('vh.tourist_id')
            ->whereNotNull('vh.companion_name')
            ->select(
                DB::raw('MIN(vh.id) as id'),
                DB::raw("CONCAT(p.full_name, ' (scanner)') as full_name"),
                'ta.name as spot_name', 'ta.id as spot_id', 'vh.visited_at',
                DB::raw("'others_only' as visit_type"), 'vh.scanned_by'
            )
            ->groupBy('vh.visited_at', 'ta.name', 'ta.id', 'p.full_name', 'vh.scanned_by')
            ->orderByDesc('vh.visited_at')
            ->limit($limit)
            ->get()
            ->map(function ($batch) {
                $batch->companions = DB::table('visit_history')
                    ->where('scanned_by', $batch->scanned_by)
                    ->where('tourist_spot_id', $batch->spot_id)
                    ->where('visited_at', $batch->visited_at)
                    ->whereNotNull('companion_name')
                    ->get(['companion_name', 'sex', 'origin']);
                $batch->origin = null;
                $batch->sex = null;
                return $batch;
            });

        return $mainVisits->concat($othersOnlyVisits)
            ->sortByDesc('visited_at')
            ->values()
            ->take($limit);
    }

    // ─────────────────────────────────────────────────────────────
    //  Main Dashboard (GET)
    // ─────────────────────────────────────────────────────────────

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

        // ── Aggregate counts ──────────────────────────────────────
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

        // ── Visit stats ───────────────────────────────────────────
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
            'total_spots'     => $spotStats->total,
            'total_services'  => $serviceStats->total,
            'total_products'  => $productStats->total,
            'total_visits'    => $visitStats->total ?? 0,
            'active_services' => $activeTotal,
        ];

        $listingTypes    = ['spots' => $spotStats->total, 'services' => $serviceStats->total, 'products' => $productStats->total];
        $listingStatuses = ['active' => $activeTotal, 'inactive' => $inactiveTotal];

        // ── This month new listings ───────────────────────────────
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

        // ── Charts (initial = overall / last 6 months) ────────────
        $visitsPerMonth = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereRaw("vh.visited_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)")
            ->selectRaw("DATE_FORMAT(vh.visited_at, '%b') as month, MONTH(vh.visited_at) as month_num, COUNT(*) as count")
            ->groupByRaw("MONTH(vh.visited_at), DATE_FORMAT(vh.visited_at, '%b')")
            ->orderByRaw("MONTH(vh.visited_at)")
            ->get();
        $visitsPerMonth = $this->fillMissingMonths($visitsPerMonth, 'count');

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

        // ── Top Visited Spots (all-time, enriched with ratings) ───
        $topSpots = $this->enrichSpots(
            DB::table('visit_history as vh')
                ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
                ->where('ta.barangay_id', $barangayId)
                ->where('ta.is_archived', false)
                ->selectRaw('ta.id, ta.name, ta.image_url, ta.images, COUNT(*) as visit_count')
                ->groupBy('ta.id', 'ta.name', 'ta.image_url', 'ta.images')
                ->orderByDesc('visit_count')
                ->limit(3)->get()
        );

        // ── Top Rated Spots (barangay-scoped, 10+ visits) ─────────
        $topRatedSpots = $this->enrichSpots($this->buildTopRatedSpots($barangayId));

        // ── Visitor demographics (all-time) ───────────────────────
        $visitorSex = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNotNull('vh.sex')
            ->selectRaw('vh.sex, COUNT(*) as count')
            ->groupBy('vh.sex')
            ->pluck('count', 'sex')
            ->toArray();

        $visitorOrigin = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.barangay_id', $barangayId)
            ->whereNotNull('vh.origin')
            ->selectRaw('vh.origin, COUNT(*) as count')
            ->groupBy('vh.origin')
            ->orderByDesc('count')
            ->get();

        // ── Recent visits — grouped with companions attached ──────
        $recentVisits = $this->buildRecentVisits($barangayId, 10);

        // ── Recent activity (kept for potential future use) ───────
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

        return view('barangay-staff.dashboard', compact(
            'barangayName', 'barangayDisplayName', 'stats', 'listingTypes',
            'visitsPerMonth', 'newListingsPerMonth', 'topSpots', 'topRatedSpots',
            'visitorSex', 'visitorOrigin', 'recentActivities',
            'recentVisits', 'thisMonth', 'listingStatuses'
        ));
    }

    // ─────────────────────────────────────────────────────────────
    //  AJAX filter endpoint  →  GET /barangay/dashboard/filter
    // ─────────────────────────────────────────────────────────────

    public function filterData(Request $request)
    {
        $user     = Auth::user();
        $profile  = DB::table('profiles')->where('id', $user->id)->first();
        $barangay = $profile ? Barangay::find($profile->barangay_id) : null;

        if (!$barangay) {
            return response()->json(['error' => 'No barangay assigned'], 403);
        }

        $barangayId = $barangay->id;

        $topSpots = $this->enrichSpots($this->buildTopSpots($request, $barangayId, 3));

        return response()->json([
            'stats' => [
                'total_visits' => $this->buildVisitCount($request, $barangayId),
            ],
            'visitsPerMonth'      => $this->buildVisitsChart($request, $barangayId),
            'newListingsPerMonth' => $this->buildNewListingsChart($request, $barangayId),
            'topSpots'            => $topSpots,
            'genderData'          => $this->buildGenderData($request, $barangayId),
            'originData'          => $this->buildOriginData($request, $barangayId),
            'label'               => $this->buildLabel($request),
            'trendLabel'          => $this->buildTrendLabel($request),
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    //  Utilities
    // ─────────────────────────────────────────────────────────────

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
            'topRatedSpots'       => collect([]),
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