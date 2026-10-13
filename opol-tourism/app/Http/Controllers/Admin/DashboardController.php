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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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

        // Date ranges (BETWEEN) instead of MONTH()/YEAR() so MySQL can use the date index.
        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            $from  = Carbon::create($year, $month, 1)->startOfMonth();
            $query->whereBetween($column, [$from, $from->copy()->endOfMonth()]);
            return;
        }

        if ($period === 'yearly') {
            $from = Carbon::create((int) $request->input('year', now()->year), 1, 1)->startOfYear();
            $query->whereBetween($column, [$from, $from->copy()->endOfYear()]);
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
            case 'yearly':
                return 'Year ' . (int) $request->input('year', now()->year) . $suffix;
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
            'yearly'  => 'Month by month',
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
    //  Top countries — foreign visitors only (visit_history.country)
    // ─────────────────────────────────────────────────────────────

    private function buildCountryData(Request $request, int $limit = 5): \Illuminate\Support\Collection
    {
        if (!Schema::hasColumn('visit_history', 'country')) {
            return collect();
        }

        $q = DB::table('visit_history as vh')
            ->where('vh.origin', 'foreign')
            ->whereNotNull('vh.country')
            ->where('vh.country', '!=', '');

        $barangay = $request->input('barangay');
        if ($barangay) {
            $q->join('tourist_attractions as ta_c', 'vh.tourist_spot_id', '=', 'ta_c.id')
              ->join('barangays as b_c', 'ta_c.barangay_id', '=', 'b_c.id')
              ->where('b_c.name', $barangay);
        }

        $this->applyDateFilter($q, $request, 'vh.visited_at');

        return $q->selectRaw('vh.country, COUNT(*) as count')
                 ->groupBy('vh.country')
                 ->orderByDesc('count')
                 ->limit($limit)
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
        // One grouped query for every spot that has no rating yet (was 2 queries per spot).
        $missing = $spots->filter(fn($s) => !isset($s->avg_rating))->pluck('id')->all();
        $stats   = empty($missing) ? collect() : DB::table('reviews')
            ->whereIn('tourist_spot_id', $missing)
            ->where('is_archived', false)
            ->where('is_visible', true)
            ->selectRaw('tourist_spot_id, AVG(rating) as avg_rating, COUNT(*) as rating_count')
            ->groupBy('tourist_spot_id')
            ->get()
            ->keyBy('tourist_spot_id');

        return $spots->map(function ($spot) use ($stats) {
            $images    = json_decode($spot->images ?? '[]', true);
            $raw       = $spot->image_url ?? ($images[0] ?? null);
            $spot->img = $raw ? (str_starts_with($raw, 'http') ? $raw : asset('storage/' . $raw)) : null;

            if (!isset($spot->avg_rating)) {
                $row = $stats->get($spot->id);
                $spot->avg_rating   = ($row && $row->avg_rating) ? round((float) $row->avg_rating, 1) : null;
                $spot->rating_count = $row ? (int) $row->rating_count : 0;
            }

            return $spot;
        });
    }

    // ─────────────────────────────────────────────────────────────
    //  Check-in events — ONE definition shared by the dashboard's
    //  Recent Visits panel and the "View all" modal, so the two can
    //  never disagree.
    //
    //  An event is either:
    //    • a MAIN visit  — a tourist's own check-in (solo, or a group
    //      they scanned for), or
    //    • a GUESTS batch — companion rows scanned by someone who did
    //      not check in themselves (visit_type = others_only), or a
    //      companion batch whose main row is missing.
    //  A companion batch that already belongs to a main visit is NOT
    //  listed again as its own "guests" row (it used to be, which showed
    //  the same group twice).
    //
    //  Returns a builder over the union; callers add filters, ordering
    //  and limit/paginate. Columns: id, full_name, visitor_email,
    //  visitor_phone, spot_id, spot_name, barangay_name, visited_at,
    //  visit_type, origin, sex, check_in_method, scan_key, kind.
    // ─────────────────────────────────────────────────────────────

    private function visitEventsQuery()
    {
        $main = DB::table('visit_history as vh')
            ->join('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->leftJoin('barangays as b', 'ta.barangay_id', '=', 'b.id')
            ->whereNull('vh.companion_name')
            ->select(
                'vh.id',
                'p.full_name',
                'p.email as visitor_email',
                'p.phone as visitor_phone',
                'ta.id as spot_id',
                'ta.name as spot_name',
                'b.name as barangay_name',
                'vh.visited_at',
                'vh.visit_type',
                'vh.origin',
                'vh.sex',
                'vh.check_in_method',
                'vh.tourist_id as scan_key',
                DB::raw("'main' as kind")
            );

        $guests = DB::table('visit_history as vh')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->leftJoin('barangays as b', 'ta.barangay_id', '=', 'b.id')
            ->leftJoin('profiles as p', 'vh.scanned_by', '=', 'p.id')
            ->whereNotNull('vh.companion_name')
            ->where(function ($w) {
                $w->where('vh.visit_type', 'others_only')
                  ->orWhereNotExists(function ($q) {
                      $q->select(DB::raw(1))
                        ->from('visit_history as m')
                        ->whereColumn('m.tourist_id', 'vh.scanned_by')
                        ->whereColumn('m.tourist_spot_id', 'vh.tourist_spot_id')
                        ->whereColumn('m.visited_at', 'vh.visited_at')
                        ->whereNull('m.companion_name');
                  });
            })
            ->groupBy(
                'vh.visited_at', 'ta.id', 'ta.name', 'b.name',
                'p.full_name', 'p.email', 'p.phone', 'vh.scanned_by'
            )
            ->select(
                DB::raw('MIN(vh.id) as id'),
                'p.full_name',
                'p.email as visitor_email',
                'p.phone as visitor_phone',
                'ta.id as spot_id',
                'ta.name as spot_name',
                'b.name as barangay_name',
                'vh.visited_at',
                DB::raw("'others_only' as visit_type"),
                DB::raw('NULL as origin'),
                DB::raw('NULL as sex'),
                DB::raw('MAX(vh.check_in_method) as check_in_method'),
                'vh.scanned_by as scan_key',
                DB::raw("'guests' as kind")
            );

        return DB::query()->fromSub($main->unionAll($guests), 'v');
    }

    // Attach each event's companions (one query for the whole page, not
    // one per row). A companion belongs to an event when scanner, spot
    // and visited_at all match — the same link the app writes.
    private function attachCompanions(\Illuminate\Support\Collection $events): \Illuminate\Support\Collection
    {
        if ($events->isEmpty()) return $events;

        $rows = DB::table('visit_history')
            ->whereNotNull('companion_name')
            ->whereIn('scanned_by',      $events->pluck('scan_key')->filter()->unique()->values()->all())
            ->whereIn('tourist_spot_id', $events->pluck('spot_id')->unique()->values()->all())
            ->whereIn('visited_at',      $events->pluck('visited_at')->unique()->values()->all())
            ->orderBy('created_at')
            ->get(['scanned_by', 'tourist_spot_id', 'visited_at', 'companion_name', 'sex', 'origin'])
            ->groupBy(fn($r) => $r->scanned_by . '|' . $r->tourist_spot_id . '|' . $r->visited_at);

        return $events->map(function ($e) use ($rows) {
            $e->companions = ($rows->get($e->scan_key . '|' . $e->spot_id . '|' . $e->visited_at) ?? collect())->values();
            return $e;
        });
    }

    private function originLabel(?string $origin): ?string
    {
        return $origin ? (string) Str::of($origin)->replace('_', ' ')->title() : null;
    }

    // ─────────────────────────────────────────────────────────────
    //  Recent Visits panel (top N, newest first). Global — all barangays.
    // ─────────────────────────────────────────────────────────────

    private function buildRecentVisits(int $limit = 10): \Illuminate\Support\Collection
    {
        $events = $this->visitEventsQuery()
            ->orderByDesc('visited_at')
            ->limit($limit)
            ->get();

        return $this->attachCompanions($events)->map(function ($e) {
            if ($e->kind === 'guests') {
                $e->full_name = ($e->full_name ?: 'Unknown') . ' (scanner)';
            }
            return $e;
        })->values();
    }

    // ─────────────────────────────────────────────────────────────
    //  "View all" modal  →  GET /admin/dashboard/visits
    //  Search + filters + sort + pagination over the same events as
    //  the Recent Visits panel. Every row carries its full details
    //  (companions included), so opening one needs no second request.
    //
    //  Params: page, per_page (10|25|50), search, type
    //  (solo|me_and_companions|others_only), barangay, date_from,
    //  date_to (Y-m-d), sort (newest|oldest).
    // ─────────────────────────────────────────────────────────────

    public function visitsList(Request $request)
    {
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) $perPage = 10;

        $q = $this->visitEventsQuery();

        if (($search = trim((string) $request->input('search', ''))) !== '') {
            $like   = '%' . addcslashes($search, '%_\\') . '%';
            $likeUs = '%' . addcslashes(str_replace(' ', '_', $search), '%_\\') . '%'; // "other province" → other_province
            $q->where(function ($w) use ($like, $likeUs) {
                $w->where('v.full_name', 'like', $like)
                  ->orWhere('v.visitor_email', 'like', $like)
                  ->orWhere('v.spot_name', 'like', $like)
                  ->orWhere('v.barangay_name', 'like', $like)
                  ->orWhere('v.origin', 'like', $likeUs)
                  ->orWhereExists(function ($c) use ($like, $likeUs) {
                      $c->select(DB::raw(1))
                        ->from('visit_history as c')
                        ->whereColumn('c.scanned_by', 'v.scan_key')
                        ->whereColumn('c.tourist_spot_id', 'v.spot_id')
                        ->whereColumn('c.visited_at', 'v.visited_at')
                        ->whereNotNull('c.companion_name')
                        ->where(function ($x) use ($like, $likeUs) {
                            $x->where('c.companion_name', 'like', $like)
                              ->orWhere('c.origin', 'like', $likeUs);
                        });
                  });
            });
        }

        if (in_array($request->input('type'), ['solo', 'me_and_companions', 'others_only'], true)) {
            $q->where('v.visit_type', $request->input('type'));
        }

        if ($request->filled('barangay')) {
            $q->where('v.barangay_name', $request->input('barangay'));
        }

        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $op) {
            if (!$request->filled($key)) continue;
            try {
                $q->whereDate('v.visited_at', $op, Carbon::parse($request->input($key))->toDateString());
            } catch (\Throwable $e) {
                // ignore an unreadable date rather than failing the whole list
            }
        }

        $dir  = $request->input('sort') === 'oldest' ? 'asc' : 'desc';
        $page = $q->orderBy('v.visited_at', $dir)->orderBy('v.id', $dir)->paginate($perPage);

        $typeLabels = ['solo' => 'Solo', 'me_and_companions' => 'Group', 'others_only' => 'Guests'];

        $items = $this->attachCompanions(collect($page->items()))->map(function ($e) use ($typeLabels) {
            $at     = $e->visited_at ? Carbon::parse($e->visited_at) : null;
            $guests = $e->kind === 'guests';
            $comps  = $e->companions->map(fn($c) => [
                'name'   => $c->companion_name,
                'sex'    => $c->sex,
                'origin' => $this->originLabel($c->origin),
            ])->values();

            return [
                'id'           => $e->id,
                'kind'         => $e->kind,
                'name'         => $e->full_name ?: 'Unknown',
                'email'        => $e->visitor_email,
                'phone'        => $e->visitor_phone,
                'spot_id'      => $e->spot_id,
                'spot_name'    => $e->spot_name,
                'barangay'     => $e->barangay_name,
                'visit_type'   => $e->visit_type,
                'type_label'   => $typeLabels[$e->visit_type] ?? 'Solo',
                'origin'       => $this->originLabel($e->origin),
                'sex'          => $e->sex ? ucfirst(strtolower($e->sex)) : null,
                'method'       => $e->check_in_method ? preg_replace('/\bqr\b/i', 'QR', ucfirst(str_replace('_', ' ', $e->check_in_method))) : null,
                // People checked in by this event: the visitor + companions
                // for a main visit, only the companions for a guests batch.
                'party_size'   => $comps->count() + ($guests ? 0 : 1),
                'companions'   => $comps,
                'date_label'   => $at?->format('M d, Y'),
                'time_label'   => $at?->format('g:i A'),
                'ago'          => $at?->diffForHumans(),
            ];
        })->values();

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'total'        => $page->total(),
                'from'         => $page->firstItem(),
                'to'           => $page->lastItem(),
            ],
        ]);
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
        $visitsPerMonth   = $this->monthlySeries(DB::table('visit_history'), 'visited_at', '6');
        $bookingsPerMonth = $this->monthlySeries(TourGuideBooking::query(), 'booking_date', '6');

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
        // Changes slowly (needs 10+ visits and reviews) — cached for 5 minutes
        $topRatedSpots = \Illuminate\Support\Facades\Cache::remember(
            'admin.dash.top_rated', 300,
            fn() => $this->enrichSpots($this->buildTopRatedSpots())
        );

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

        // Top 4 countries of foreign visitors (empty until country is being recorded)
        $visitorCountries = $this->buildCountryData(request(), 300);

        $avgGuideRating = TourGuideRating::avg('rating') ?? 0;

        $barangays = \Illuminate\Support\Facades\Cache::remember('admin.dash.barangays', 600, fn() => DB::table('barangays')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->pluck('name'));

        return view('admin.dashboard', compact(
            'stats',
            'visitsPerMonth',
            'bookingsPerMonth',
            'topSpots',
            'topRatedSpots',
            'visitorSex',
            'visitorOrigin',
            'visitorCountries',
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
        $countryData = $this->buildCountryData($request, 300);
        $countryAll  = $countryData;   // same list — was running the identical query twice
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
            'visitsTrendLabel'   => $request->input('period', 'overall') === 'overall'
                ? $this->rangeLabel($this->normalizeRange($request->input('visits_range', '6')))
                : $this->buildTrendLabel($request),
            'bookingsTrendLabel' => $request->input('period', 'overall') === 'overall'
                ? $this->rangeLabel($this->normalizeRange($request->input('bookings_range', '6')))
                : $this->buildTrendLabel($request),
            'genderData'       => $genderData,
            'originData'       => $originData,
            'countryData'      => $countryData,
            'countryAll'       => $countryAll,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    //  Monthly series for the "Overall" trend charts.
    //  $range: '6' | '12' | 'all'. Grouped by YEAR-month so the order is
    //  right across a new year and the same month of two years never merges.
    // ─────────────────────────────────────────────────────────────

    private function normalizeRange($range): string
    {
        return in_array((string) $range, ['6', '12', 'all'], true) ? (string) $range : '6';
    }

    private function rangeLabel(string $range): string
    {
        return match ($range) {
            '12'    => 'Jan – Dec ' . now()->year,
            'all'   => 'All time · by year',
            default => 'Last 6 months',
        };
    }

    // '6'   → the last 6 months (one bar per month)
    // '12'  → this calendar year, January to December (12 bars, empty months = 0)
    // 'all' → every year with data up to this year (one bar per year)
    private function monthlySeries($query, string $column, string $range, ?int $year = null): \Illuminate\Support\Collection
    {
        $range = $this->normalizeRange($range);
        $year  = $year ?: now()->year;

        if ($range === '12') {
            $rows = (clone $query)
                ->whereBetween($column, [Carbon::create($year, 1, 1)->startOfYear(), Carbon::create($year, 12, 31)->endOfYear()])
                ->selectRaw("MONTH({$column}) as m, COUNT(*) as count")
                ->groupByRaw("MONTH({$column})")
                ->pluck('count', 'm');

            return collect(range(1, 12))->map(fn($m) => (object) [
                'month' => Carbon::create(2000, $m, 1)->format('M'),
                'count' => (int) ($rows[$m] ?? 0),
            ]);
        }

        if ($range === 'all') {
            $rows = (clone $query)
                ->whereNotNull($column)
                ->selectRaw("YEAR({$column}) as y, COUNT(*) as count")
                ->groupByRaw("YEAR({$column})")
                ->pluck('count', 'y');

            if ($rows->isEmpty()) {
                return collect();
            }

            return collect(range((int) $rows->keys()->min(), now()->year))->map(fn($y) => (object) [
                'month' => (string) $y,
                'count' => (int) ($rows[$y] ?? 0),
            ]);
        }

        return $query
            ->where($column, '>=', now()->subMonths(5)->startOfMonth())
            ->selectRaw("DATE_FORMAT({$column}, '%Y-%m') as ym, DATE_FORMAT({$column}, '%b') as month, COUNT(*) as count")
            ->groupByRaw("DATE_FORMAT({$column}, '%Y-%m'), DATE_FORMAT({$column}, '%b')")
            ->orderBy('ym')
            ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Chart builders
    // ─────────────────────────────────────────────────────────────

    private function buildVisitsChart(Request $request): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');

        if ($period === 'overall') {
            return $this->monthlySeries(DB::table('visit_history'), 'visited_at', $request->input('visits_range', '6'));
        }

        if ($period === 'yearly') {
            return $this->monthlySeries(DB::table('visit_history'), 'visited_at', '12', (int) $request->input('year', now()->year));
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return DB::table('visit_history')
                ->selectRaw("DATE_FORMAT(visited_at, '%e %b') as month, COUNT(*) as count")
                ->whereBetween('visited_at', [Carbon::create($year, $month, 1)->startOfMonth(), Carbon::create($year, $month, 1)->endOfMonth()])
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
            return $this->monthlySeries(TourGuideBooking::query(), 'booking_date', $request->input('bookings_range', '6'));
        }

        if ($period === 'yearly') {
            return $this->monthlySeries(TourGuideBooking::query(), 'booking_date', '12', (int) $request->input('year', now()->year));
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return TourGuideBooking::selectRaw("DATE_FORMAT(booking_date, '%e %b') as month, COUNT(*) as count")
                ->whereBetween('booking_date', [Carbon::create($year, $month, 1)->startOfMonth(), Carbon::create($year, $month, 1)->endOfMonth()])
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