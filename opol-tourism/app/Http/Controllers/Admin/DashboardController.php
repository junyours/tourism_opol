<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TouristAttraction;
use App\Models\Product;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    // ─────────────────────────────────────────────────────────────
    //  Helpers
    // ─────────────────────────────────────────────────────────────

    private function visitQuery(Request $request)
    {
        $q = DB::table('visit_history as vh');

        $barangay = $request->input('barangay');
        if ($barangay) {
            $q->join('tourist_attractions as ta_f', 'vh.tourist_spot_id', '=', 'ta_f.id')
              ->join('barangays as b_f', 'ta_f.barangay_id', '=', 'b_f.id')
              ->where('b_f.name', $barangay);
        }

        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q;
    }

    private function bookingQuery(Request $request)
    {
        $q = TourGuideBooking::query();
        $this->applyDateFilter($q, $request, 'booking_date');
        return $q;
    }

    private function userQuery(Request $request)
    {
        $q = User::where('is_archived', false);
        $this->applyDateFilter($q, $request, 'created_at');
        return $q;
    }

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
        $period   = $request->input('period', 'overall');
        $barangay = $request->input('barangay');
        $suffix   = $barangay ? " · {$barangay}" : '';

        switch ($period) {
            case 'monthly':
                $month = (int) $request->input('month', now()->month);
                $year  = (int) $request->input('year',  now()->year);
                return Carbon::create($year, $month)->format('F Y') . $suffix;
            case 'weekly':
                [$monday, $sunday] = $this->parseWeekRange($request);
                return 'Week of ' . $monday->format('M d') . '–' . $sunday->format('M d, Y') . $suffix;
            default:
                return 'Overall' . $suffix;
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
    //  Gender
    // ─────────────────────────────────────────────────────────────

    private function buildGenderData(Request $request): array
    {
        $q = DB::table('visit_history as vh')->whereNotNull('vh.sex');

        $barangay = $request->input('barangay');
        if ($barangay) {
            $q->join('tourist_attractions as ta_g', 'vh.tourist_spot_id', '=', 'ta_g.id')
              ->join('barangays as b_g', 'ta_g.barangay_id', '=', 'b_g.id')
              ->where('b_g.name', $barangay);
        }

        $this->applyDateFilter($q, $request, 'vh.visited_at');

        return $q->selectRaw('vh.sex, COUNT(*) as count')
                 ->groupBy('vh.sex')
                 ->pluck('count', 'sex')
                 ->toArray();
    }

    // ─────────────────────────────────────────────────────────────
    //  Origins — ALL, no limit
    // ─────────────────────────────────────────────────────────────

    private function buildOriginData(Request $request): \Illuminate\Support\Collection
    {
        $q = DB::table('visit_history as vh')->whereNotNull('vh.origin');

        $barangay = $request->input('barangay');
        if ($barangay) {
            $q->join('tourist_attractions as ta_o', 'vh.tourist_spot_id', '=', 'ta_o.id')
              ->join('barangays as b_o', 'ta_o.barangay_id', '=', 'b_o.id')
              ->where('b_o.name', $barangay);
        }

        $this->applyDateFilter($q, $request, 'vh.visited_at');

        return $q->selectRaw('vh.origin, COUNT(*) as count')
                 ->groupBy('vh.origin')
                 ->orderByDesc('count')
                 ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Top spots (period + barangay filtered)
    // ─────────────────────────────────────────────────────────────

    private function buildTopSpots(Request $request, int $limit = 3): \Illuminate\Support\Collection
    {
        $barangay = $request->input('barangay');

        $q = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('ta.is_archived', false)
            ->selectRaw('ta.id, ta.name, ta.image_url, ta.images, ta.barangay_id, COUNT(*) as visit_count');

        if ($barangay) {
            $q->join('barangays as b', 'ta.barangay_id', '=', 'b.id')
              ->where('b.name', $barangay);
        }

        $this->applyDateFilter($q, $request, 'vh.visited_at');

        return $q->groupBy('ta.id', 'ta.name', 'ta.image_url', 'ta.images', 'ta.barangay_id')
                 ->orderByDesc('visit_count')
                 ->limit($limit)
                 ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Top rated spots
    //  Condition: 10+ VISITS (all-time) + at least 1 review.
    //  Returns top 3, ordered by avg rating desc.
    //
    //  Uses `reviews` table (tourist_spot_id, rating, is_archived,
    //  is_visible). If your ratings live elsewhere, swap the join.
    // ─────────────────────────────────────────────────────────────

    private function buildTopRatedSpots(): \Illuminate\Support\Collection
    {
        // All-time visit totals per spot
        $visitCounts = DB::table('visit_history')
            ->selectRaw('tourist_spot_id, COUNT(*) as total_visits')
            ->groupBy('tourist_spot_id');

        // Review stats (visible, non-archived reviews only)
        $reviewStats = DB::table('reviews')
            ->where('is_archived', false)
            ->where('is_visible', true)
            ->selectRaw('tourist_spot_id, ROUND(AVG(rating),1) as avg_rating, COUNT(*) as rating_count')
            ->groupBy('tourist_spot_id');

        return DB::table('tourist_attractions as ta')
            ->joinSub($visitCounts, 'vc', 'ta.id', '=', 'vc.tourist_spot_id')
            ->joinSub($reviewStats, 'rs', 'ta.id', '=', 'rs.tourist_spot_id')
            ->where('ta.is_archived', false)
            ->where('vc.total_visits', '>=', 10)   // ← must have 10+ visits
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
    //  Helper: enrich a spot collection with img URL + review stats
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
                $spot->avg_rating   = $avg ? round((float)$avg, 1) : null;
                $spot->rating_count = $rq->count();
            }

            return $spot;
        });
    }

    // ─────────────────────────────────────────────────────────────
    //  Helper: build grouped Recent Visits (main visits + others-only,
    //  each with companions attached), newest first. Global — all
    //  barangays.
    // ─────────────────────────────────────────────────────────────

    private function buildRecentVisits(int $limit = 10): \Illuminate\Support\Collection
    {
        $mainVisits = DB::table('visit_history as vh')
            ->join('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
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
    //  Main Dashboard
    // ─────────────────────────────────────────────────────────────

    public function adminDashboard()
    {
        // ── Static sub-card counts (NOT affected by filters) ──────
        $stats = [
            'total_spots'    => TouristAttraction::where('is_archived', false)->count(),
            'total_products' => Product::where('is_archived', false)->count(),
            'total_services' => DB::table('services')->where('is_archived', false)->count(),
            'total_visits'   => DB::table('visit_history')->count(),
            'total_bookings' => TourGuideBooking::count(),
        ];

        // Charts (initial load = overall / last 6 months)
        $visitsPerMonth = DB::table('visit_history')
            ->selectRaw("DATE_FORMAT(visited_at, '%b') as month, MONTH(visited_at) as month_num, COUNT(*) as count")
            ->whereRaw("visited_at >= NOW() - INTERVAL 6 MONTH")
            ->groupByRaw("MONTH(visited_at), DATE_FORMAT(visited_at, '%b')")
            ->orderByRaw("MONTH(visited_at)")
            ->get();

        $bookingsPerMonth = TourGuideBooking::selectRaw("DATE_FORMAT(booking_date, '%b') as month, MONTH(booking_date) as month_num, COUNT(*) as count")
            ->whereRaw("booking_date >= NOW() - INTERVAL 6 MONTH")
            ->groupByRaw("MONTH(booking_date), DATE_FORMAT(booking_date, '%b')")
            ->orderByRaw("MONTH(booking_date)")
            ->get();

        // ── Most visited spots (all time, top 3) ──────────────────
        $rawTopSpots = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->selectRaw('ta.id, ta.name, ta.image_url, ta.images, COUNT(*) as visit_count')
            ->where('ta.is_archived', false)
            ->groupBy('ta.id', 'ta.name', 'ta.image_url', 'ta.images')
            ->orderByDesc('visit_count')
            ->limit(3)
            ->get();

        $topSpots = $this->enrichSpots($rawTopSpots);

        // ── Top rated (10+ visits, sorted by avg rating) ──────────
        $topRatedSpots = $this->enrichSpots($this->buildTopRatedSpots());

        // ── Main card data (filter-affected, initial = overall) ───
        $visitorSex = DB::table('visit_history')
            ->selectRaw('sex, COUNT(*) as count')
            ->whereNotNull('sex')
            ->groupBy('sex')
            ->pluck('count', 'sex')
            ->toArray();

        $visitorOrigin = DB::table('visit_history')
            ->selectRaw('origin, COUNT(*) as count')
            ->whereNotNull('origin')
            ->groupBy('origin')
            ->orderByDesc('count')
            ->get();

        // ── Recent visits — grouped with companions attached ──────
        $recentVisits = $this->buildRecentVisits(10);

        $avgGuideRating = TourGuideRating::avg('rating') ?? 0;

        $barangays = DB::table('barangays')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->pluck('name');

        return view('admin.dashboard', compact(
            'stats',
            'visitsPerMonth',
            'bookingsPerMonth',
            'topSpots',
            'topRatedSpots',
            'visitorSex',
            'visitorOrigin',
            'recentVisits',
            'avgGuideRating',
            'barangays'
        ));
    }

    // ─────────────────────────────────────────────────────────────
    //  AJAX filter endpoint  →  GET /admin/dashboard/filter
    // ─────────────────────────────────────────────────────────────

    public function filterData(Request $request)
    {
        $barangay = $request->input('barangay');

        // Spots count — barangay filtered only (not date filtered)
        $spotsQuery = DB::table('tourist_attractions as ta')->where('ta.is_archived', false);
        if ($barangay) {
            $spotsQuery->join('barangays as b', 'ta.barangay_id', '=', 'b.id')
                       ->where('b.name', $barangay);
        }

        $totalVisits = $this->visitQuery($request)->count();
        $genderData  = $this->buildGenderData($request);
        $originData  = $this->buildOriginData($request);
        $topSpots    = $this->enrichSpots($this->buildTopSpots($request, 3));

        return response()->json([
            'stats' => [
                'total_spots'  => $spotsQuery->count(),
                'total_visits' => $totalVisits,
            ],
            'visitsPerMonth'   => $this->buildVisitsChart($request),
            'bookingsPerMonth' => $this->buildBookingsChart($request),
            'topSpots'         => $topSpots,
            'label'            => $this->buildLabel($request),
            'trendLabel'       => $this->buildTrendLabel($request),
            'genderData'       => $genderData,
            'originData'       => $originData,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    //  Chart builders
    // ─────────────────────────────────────────────────────────────

    private function buildVisitsChart(Request $request): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');

        if ($period === 'overall') {
            return DB::table('visit_history')
                ->selectRaw("DATE_FORMAT(visited_at, '%b') as month, COUNT(*) as count")
                ->whereRaw("visited_at >= NOW() - INTERVAL 6 MONTH")
                ->groupByRaw("MONTH(visited_at), DATE_FORMAT(visited_at, '%b')")
                ->orderByRaw("MONTH(visited_at)")
                ->get();
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return DB::table('visit_history')
                ->selectRaw("DATE_FORMAT(visited_at, '%e %b') as month, COUNT(*) as count")
                ->whereMonth('visited_at', $month)
                ->whereYear('visited_at',  $year)
                ->groupByRaw("DAY(visited_at), DATE_FORMAT(visited_at, '%e %b')")
                ->orderByRaw("DAY(visited_at)")
                ->get();
        }

        [$monday, $sunday] = $this->parseWeekRange($request);
        return DB::table('visit_history')
            ->selectRaw("DATE_FORMAT(visited_at, '%a') as month, COUNT(*) as count")
            ->whereBetween('visited_at', [$monday, $sunday])
            ->groupByRaw("DAYOFWEEK(visited_at), DATE_FORMAT(visited_at, '%a')")
            ->orderByRaw("DAYOFWEEK(visited_at)")
            ->get();
    }

    private function buildBookingsChart(Request $request): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');

        if ($period === 'overall') {
            return TourGuideBooking::selectRaw("DATE_FORMAT(booking_date, '%b') as month, COUNT(*) as count")
                ->whereRaw("booking_date >= NOW() - INTERVAL 6 MONTH")
                ->groupByRaw("MONTH(booking_date), DATE_FORMAT(booking_date, '%b')")
                ->orderByRaw("MONTH(booking_date)")
                ->get();
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return TourGuideBooking::selectRaw("DATE_FORMAT(booking_date, '%e %b') as month, COUNT(*) as count")
                ->whereMonth('booking_date', $month)
                ->whereYear('booking_date',  $year)
                ->groupByRaw("DAY(booking_date), DATE_FORMAT(booking_date, '%e %b')")
                ->orderByRaw("DAY(booking_date)")
                ->get();
        }

        [$monday, $sunday] = $this->parseWeekRange($request);
        return TourGuideBooking::selectRaw("DATE_FORMAT(booking_date, '%a') as month, COUNT(*) as count")
            ->whereBetween('booking_date', [$monday, $sunday])
            ->groupByRaw("DAYOFWEEK(booking_date), DATE_FORMAT(booking_date, '%a')")
            ->orderByRaw("DAYOFWEEK(booking_date)")
            ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Other admin pages
    // ─────────────────────────────────────────────────────────────

    public function settings()
    {
        return view('admin.settings');
    }

    public function updateSettings(Request $request)
    {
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