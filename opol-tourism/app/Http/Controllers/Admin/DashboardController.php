<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TouristAttraction;
use App\Models\Product;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
        // 'o' = ISO year, so the last days of December / first days of January
        // give the right year-week pair (e.g. 2027-W01, not 2026-W01).
        $weekStr = $request->input('week', now()->format('o-\WW'));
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

    // Parse a Y-m-d (or any Carbon-readable) string to the start of that day,
    // or null when empty / unreadable.
    private function parseDay($value): ?Carbon
    {
        if (!$value) return null;
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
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
    //  Counts visits per spot FIRST (small grouped query), then joins the
    //  attraction details — so the wide `images` column is never part of
    //  the GROUP BY.
    // ─────────────────────────────────────────────────────────────

    private function buildTopSpots(Request $request, int $limit = 3): \Illuminate\Support\Collection
    {
        $barangay = $request->input('barangay');

        $counts = DB::table('visit_history as vh')
            ->selectRaw('vh.tourist_spot_id, COUNT(*) as visit_count');
        $this->applyDateFilter($counts, $request, 'vh.visited_at');
        $counts->groupBy('vh.tourist_spot_id');

        $q = DB::table('tourist_attractions as ta')
            ->joinSub($counts, 'c', 'ta.id', '=', 'c.tourist_spot_id')
            ->where('ta.is_archived', false)
            ->select('ta.id', 'ta.name', 'ta.image_url', 'ta.images', 'ta.barangay_id', 'c.visit_count');

        if ($barangay) {
            $q->join('barangays as b', 'ta.barangay_id', '=', 'b.id')
              ->where('b.name', $barangay);
        }

        return $q->orderByDesc('c.visit_count')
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
    //
    //  $since / $until (optional): only look at visits inside that window.
    //  They are applied INSIDE both halves of the union, so MySQL never
    //  builds the whole table before filtering. The Recent Visits panel
    //  uses $since; the "View all" modal uses both (date range).
    // ─────────────────────────────────────────────────────────────

    private function visitEventsQuery(?string $since = null, ?string $until = null)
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

        // Guests half, step 1: group the batches on NARROW columns only
        // (scanner + spot + time). The wide columns (names, emails) are joined
        // afterwards, so the temp table MySQL builds for the GROUP BY stays small.
        $batches = DB::table('visit_history as vh')
            ->whereNotNull('vh.companion_name')
            ->where(function ($w) use ($since, $until) {
                $w->where('vh.visit_type', 'others_only')
                  ->orWhereNotExists(function ($q) use ($since, $until) {
                      $q->select(DB::raw(1))
                        ->from('visit_history as m')
                        ->whereColumn('m.tourist_id', 'vh.scanned_by')
                        ->whereColumn('m.tourist_spot_id', 'vh.tourist_spot_id')
                        ->whereColumn('m.visited_at', 'vh.visited_at')
                        ->whereNull('m.companion_name');

                      // m.visited_at = vh.visited_at, so the same window is valid here.
                      // It stops MySQL from materializing the whole table for this check.
                      if ($since) $q->where('m.visited_at', '>=', $since);
                      if ($until) $q->where('m.visited_at', '<=', $until);
                  });
            })
            ->groupBy('vh.visited_at', 'vh.tourist_spot_id', 'vh.scanned_by')
            ->select(
                DB::raw('MIN(vh.id) as id'),
                'vh.tourist_spot_id',
                'vh.scanned_by',
                'vh.visited_at',
                DB::raw('MAX(vh.check_in_method) as check_in_method')
            );

        if ($since) {
            $main->where('vh.visited_at', '>=', $since);
            $batches->where('vh.visited_at', '>=', $since);
        }

        if ($until) {
            $main->where('vh.visited_at', '<=', $until);
            $batches->where('vh.visited_at', '<=', $until);
        }

        // With a date window, start from the visited_at index (range scan) and join
        // the small tables by primary key. Without this, MySQL starts from profiles /
        // tourist_attractions and reads far more rows than the window contains.
        if ($since || $until) {
            $main->forceIndex('idx_vh_visited_at');
            $batches->forceIndex('idx_vh_visited_at');
        }

        // Guests half, step 2: attach spot / barangay / scanner details to the
        // already-grouped batches. (Built AFTER the filters above, because
        // fromSub() captures the subquery as it is at this moment.)
        $guests = DB::query()->fromSub($batches, 'g')
            ->join('tourist_attractions as ta', 'g.tourist_spot_id', '=', 'ta.id')
            ->leftJoin('barangays as b', 'ta.barangay_id', '=', 'b.id')
            ->leftJoin('profiles as p', 'g.scanned_by', '=', 'p.id')
            ->select(
                'g.id',
                'p.full_name',
                'p.email as visitor_email',
                'p.phone as visitor_phone',
                'ta.id as spot_id',
                'ta.name as spot_name',
                'b.name as barangay_name',
                'g.visited_at',
                DB::raw("'others_only' as visit_type"),
                DB::raw('NULL as origin'),
                DB::raw('NULL as sex'),
                'g.check_in_method',
                'g.scanned_by as scan_key',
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
    //  Only the newest ~$limit*50 raw rows are considered, so the query
    //  never scans the whole visit_history table.
    // ─────────────────────────────────────────────────────────────

    private function buildRecentVisits(int $limit = 10): \Illuminate\Support\Collection
    {
        $since = DB::table('visit_history')
            ->orderByDesc('visited_at')
            ->limit($limit * 50)
            ->pluck('visited_at')
            ->last();

        $events = $this->visitEventsQuery($since)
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
    //  date_to (Y-m-d), sort (newest|oldest), all (1 = no date limit).
    //
    //  PERFORMANCE: with no dates given, only the last 7 days are
    //  loaded (the date window is applied inside the union). `all=1`
    //  looks at every row and skips the slow total count — meta.total
    //  and meta.last_page are then null; use meta.has_more for "Next".
    // ─────────────────────────────────────────────────────────────

    public function visitsList(Request $request)
    {
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) $perPage = 10;

        $all  = $request->boolean('all');
        $from = $this->parseDay($request->input('date_from'));
        $to   = $this->parseDay($request->input('date_to'));

        // No dates given → last 7 days, so the default view never scans the whole table.
        if (!$all && !$from && !$to) {
            $from = now()->subDays(6)->startOfDay();
        }

        $q = $this->visitEventsQuery(
            $from?->toDateTimeString(),
            $to?->copy()->endOfDay()->toDateTimeString()
        );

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

        $dir = $request->input('sort') === 'oldest' ? 'asc' : 'desc';
        $q->orderBy('v.visited_at', $dir)->orderBy('v.id', $dir);

        // simplePaginate() skips the COUNT over the whole union (the slow part).
        $page = $all ? $q->simplePaginate($perPage) : $q->paginate($perPage);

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
                'last_page'    => $all ? null : $page->lastPage(),
                'has_more'     => $page->hasMorePages(),
                'per_page'     => $page->perPage(),
                'total'        => $all ? null : $page->total(),
                'from'         => $page->firstItem(),
                'to'           => $page->lastItem(),
                'applied_from' => $from?->toDateString(),
                'applied_to'   => $to?->toDateString(),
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
        $topSpots = $this->enrichSpots($this->buildTopSpots(request(), 3));

        // ── Top rated (10+ visits, sorted by avg rating) ──────────
        // Changes slowly (needs 10+ visits and reviews) — cached for 5 minutes
        $topRatedSpots = Cache::remember(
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

        // Foreign visitors by country (the view shows the top 3 + "Others")
        $visitorCountries = $this->buildCountryData(request(), 300);

        $avgGuideRating = TourGuideRating::avg('rating') ?? 0;

        $barangays = Cache::remember('admin.dash.barangays', 600, fn() => DB::table('barangays')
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
    //  Each filter combination is computed once, then served from the
    //  cache for FILTER_CACHE_SECONDS. Short on purpose: new check-ins
    //  show up within a few seconds, while rapid repeated clicks on the
    //  same filter still don't re-run every query.
    //  Run `php artisan cache:clear` to see fresh numbers immediately.
    // ─────────────────────────────────────────────────────────────

    private const FILTER_CACHE_SECONDS = 5;

    public function filterData(Request $request)
    {
        $key = 'admin.dash.filter.' . md5(json_encode($request->only(
            ['period', 'month', 'year', 'week', 'barangay', 'visits_range', 'bookings_range']
        )));

        return response()
            ->json(Cache::remember($key, self::FILTER_CACHE_SECONDS, fn () => $this->buildFilterPayload($request)))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private function buildFilterPayload(Request $request): array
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
        $topSpots    = $this->enrichSpots($this->buildTopSpots($request, 3));

        return [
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
            'countryAll'       => $countryData,   // same list — one query, not two
        ];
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

        $from = now()->startOfMonth()->subMonths(5);

        $rows = (clone $query)
            ->whereBetween($column, [$from, now()->endOfMonth()])
            ->selectRaw("DATE_FORMAT({$column}, '%Y-%m') as ym, COUNT(*) as count")
            ->groupByRaw("DATE_FORMAT({$column}, '%Y-%m')")
            ->pluck('count', 'ym');

        return collect(range(0, 5))->map(function ($i) use ($from, $rows) {
            $m = $from->copy()->addMonths($i);
            return (object) ['month' => $m->format('M'), 'count' => (int) ($rows[$m->format('Y-m')] ?? 0)];
        });
    }

    // One bar per day from $from to $to; days with no records show 0.
    private function dailySeries($query, string $column, Carbon $from, Carbon $to, string $labelFormat): \Illuminate\Support\Collection
    {
        $rows = (clone $query)
            ->whereBetween($column, [$from, $to])
            ->selectRaw("DATE_FORMAT({$column}, '%Y-%m-%d') as d, COUNT(*) as count")
            ->groupByRaw("DATE_FORMAT({$column}, '%Y-%m-%d')")
            ->pluck('count', 'd');

        $out = collect();
        for ($day = $from->copy()->startOfDay(); $day <= $to; $day->addDay()) {
            $out->push((object) ['month' => $day->format($labelFormat), 'count' => (int) ($rows[$day->format('Y-m-d')] ?? 0)]);
        }
        return $out;
    }

    // ─────────────────────────────────────────────────────────────
    //  Chart builders
    // ─────────────────────────────────────────────────────────────

    private function buildVisitsChart(Request $request): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');
        $base   = $this->insightBase($request->input('barangay') ?: null, null);

        if ($period === 'overall') {
            return $this->monthlySeries($base, 'vh.visited_at', $request->input('visits_range', '6'));
        }

        if ($period === 'yearly') {
            return $this->monthlySeries($base, 'vh.visited_at', '12', (int) $request->input('year', now()->year));
        }

        if ($period === 'monthly') {
            $from = Carbon::create((int) $request->input('year', now()->year), (int) $request->input('month', now()->month), 1)->startOfMonth();
            return $this->dailySeries($base, 'vh.visited_at', $from, $from->copy()->endOfMonth(), 'j M');
        }

        [$monday, $sunday] = $this->parseWeekRange($request);
        return $this->dailySeries($base, 'vh.visited_at', $monday, $sunday, 'D');
    }

    private function buildBookingsChart(Request $request): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');
        $base   = TourGuideBooking::query();

        if ($period === 'overall') {
            return $this->monthlySeries($base, 'booking_date', $request->input('bookings_range', '6'));
        }

        if ($period === 'yearly') {
            return $this->monthlySeries($base, 'booking_date', '12', (int) $request->input('year', now()->year));
        }

        if ($period === 'monthly') {
            $from = Carbon::create((int) $request->input('year', now()->year), (int) $request->input('month', now()->month), 1)->startOfMonth();
            return $this->dailySeries($base, 'booking_date', $from, $from->copy()->endOfMonth(), 'j M');
        }

        [$monday, $sunday] = $this->parseWeekRange($request);
        return $this->dailySeries($base, 'booking_date', $monday, $sunday, 'D');
    }

    // ─────────────────────────────────────────────────────────────
    //  INSIGHTS modal  →  GET /admin/dashboard/insights
    //  Params: period (overall|yearly|monthly|weekly), year, month, week, barangay
    //  Compares with the previous period (previous year / month / week).
    // ─────────────────────────────────────────────────────────────

    public function insights(Request $request)
    {
        $key = 'admin.dash.insights.v4.' . md5(json_encode($request->only(
            ['period', 'month', 'year', 'week', 'barangay']
        )));

        // A finished period rarely changes: keep it 1 hour. Overall and periods
        // still in progress get new check-ins: keep them 60 seconds.
        // The two use separate keys, so a short-lived result is never kept as a finished one.
        $range    = $this->insightRange($request);
        $finished = $range && $range[1]->lt(now());
        $key     .= $finished ? '.done' : '.live';

        return response()
            ->json(Cache::remember($key, $finished ? 3600 : 60, fn () => $this->buildInsights($request)))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private function insightRange(Request $r): ?array
    {
        switch ($r->input('period', 'overall')) {
            case 'yearly':
                $f = Carbon::create((int) $r->input('year', now()->year), 1, 1)->startOfYear();
                return [$f, $f->copy()->endOfYear()];
            case 'monthly':
                $f = Carbon::create((int) $r->input('year', now()->year), (int) $r->input('month', now()->month), 1)->startOfMonth();
                return [$f, $f->copy()->endOfMonth()];
            case 'weekly':
                return $this->parseWeekRange($r);
        }
        return null;
    }

    // For a period still in progress, compare up to the same point of the previous one.
    private function insightPrevRange(string $period, ?array $range): ?array
    {
        if (!$range) return null;
        [$from, $to] = $range;

        $shift = fn (Carbon $d) => match ($period) {
            'yearly'  => $d->copy()->subYearNoOverflow(),
            'monthly' => $d->copy()->subMonthNoOverflow(),
            default   => $d->copy()->subWeek(),
        };

        $prevFrom = $shift($from);

        if (now()->between($from, $to)) {
            $prevTo = $shift(now());
        } else {
            $prevTo = match ($period) {
                'yearly'  => $prevFrom->copy()->endOfYear(),
                'monthly' => $prevFrom->copy()->endOfMonth(),
                default   => $prevFrom->copy()->addDays(6)->endOfDay(),
            };
        }

        return [$prevFrom, $prevTo];
    }

    private function insightBase(?string $barangay, ?array $range)
    {
        $q = DB::table('visit_history as vh');
        if ($barangay) {
            $q->join('tourist_attractions as ta_i', 'vh.tourist_spot_id', '=', 'ta_i.id')
              ->join('barangays as b_i', 'ta_i.barangay_id', '=', 'b_i.id')
              ->where('b_i.name', $barangay);
        }
        if ($range) {
            $q->whereBetween('vh.visited_at', [$range[0], $range[1]]);
        }
        return $q;
    }

    // One bar per day (week / month) or per month (year / overall = last 12 months), gaps filled with 0.
    private function insightSeries(?string $barangay, ?array $range, string $period): array
    {
        $monthly = in_array($period, ['yearly', 'overall'], true);

        if ($period === 'overall') {
            $from = now()->startOfMonth()->subMonths(11);
            $to   = now()->endOfMonth();
        } else {
            [$from, $to] = $range;
        }

        $fmt  = $monthly ? '%Y-%m' : '%Y-%m-%d';
        $rows = $this->insightBase($barangay, null)
            ->whereBetween('vh.visited_at', [$from, $to])
            ->selectRaw("DATE_FORMAT(vh.visited_at, '{$fmt}') as k, COUNT(*) as c")
            ->groupByRaw("DATE_FORMAT(vh.visited_at, '{$fmt}')")
            ->pluck('c', 'k');

        $out = [];
        $cur = $from->copy()->startOfDay();
        while ($cur <= $to) {
            $k = $cur->format($monthly ? 'Y-m' : 'Y-m-d');
            $out[] = [
                'label' => $monthly ? $cur->format('M') : ($period === 'weekly' ? $cur->format('D') : $cur->format('j')),
                'full'  => $monthly ? $cur->format('M Y') : $cur->format('D, M d'),
                'count' => (int) ($rows[$k] ?? 0),
            ];
            $monthly ? $cur->addMonth()->startOfMonth() : $cur->addDay();
        }
        return $out;
    }

    // ─────────────────────────────────────────────────────────────
    //  Standout findings: gather the numbers, then keep only what
    //  passes the thresholds in pickFindings().
    //  Overall compares the last 3 complete months with the 3 before.
    // ─────────────────────────────────────────────────────────────

    private function buildStandouts(?string $barangay, string $period, ?array $range, ?array $prevRange): array
    {
        $first = $this->insightBase($barangay, null)->min('vh.visited_at');
        if (!$first) return [];
        $first = Carbon::parse($first)->startOfDay();

        if ($period === 'overall') {
            $month     = now()->startOfMonth();
            $curRange  = [$month->copy()->subMonths(3), $month->copy()->subSecond()];
            $prevRange = [$month->copy()->subMonths(6), $month->copy()->subMonths(3)->subSecond()];
            $curText   = $curRange[0]->format('M Y') . ' to ' . $curRange[1]->format('M Y');
            $prevText  = $prevRange[0]->format('M Y') . ' to ' . $prevRange[1]->format('M Y');
        } else {
            $unit     = ['yearly' => 'year', 'monthly' => 'month', 'weekly' => 'week'][$period];
            $partial  = now()->between($range[0], $range[1]);
            $curRange = $range;
            $curText  = 'this period';
            $prevText = $partial ? "the same point last {$unit}" : "the previous {$unit}";
        }

        $spotCounts = fn (array $r) => $this->insightBase($barangay, $r)
            ->selectRaw('vh.tourist_spot_id as id, COUNT(*) as c')
            ->groupBy('vh.tourist_spot_id')->pluck('c', 'id')->all();
        $originCounts = fn (array $r) => $this->insightBase($barangay, $r)
            ->whereNotNull('vh.origin')
            ->selectRaw('vh.origin as o, COUNT(*) as c')
            ->groupBy('vh.origin')->pluck('c', 'o')->all();

        // Compare only when records already existed at the start of the earlier window.
        $comparison = null;
        if ($prevRange && $first <= $prevRange[0]) {
            $comparison = [
                'curText'     => $curText,
                'prevText'    => $prevText,
                'curSpots'    => $spotCounts($curRange),
                'prevSpots'   => $spotCounts($prevRange),
                'curOrigins'  => $originCounts($curRange),
                'prevOrigins' => $originCounts($prevRange),
            ];
        }

        // How many Mondays, Tuesdays, ... the selection covers (up to today).
        $from = $range ? $range[0]->copy() : $first->copy();
        if ($from < $first) $from = $first->copy();
        $to = ($range && $range[1] < now()) ? $range[1] : now();
        $dayNumbers = array_fill(0, 7, 0);
        for ($day = $from->copy()->startOfDay(); $day <= $to; $day->addDay()) {
            $dayNumbers[$day->dayOfWeek]++;
        }

        $weekdays = $this->insightBase($barangay, $range)
            ->selectRaw('DAYOFWEEK(vh.visited_at) as d, COUNT(*) as c')
            ->groupByRaw('DAYOFWEEK(vh.visited_at)')->pluck('c', 'd')->all();

        $names = DB::table('tourist_attractions')->get(['id', 'name', 'is_archived'])->keyBy('id');

        return $this->pickFindings($comparison, $spotCounts($range ?? [$first, now()]), $names->all(), $weekdays, $dayNumbers);
    }

    // Thresholds: at least 30 check-ins behind every finding; visits change 10%+;
    // an origin share moves 5+ points; the top day is 1.5x the other days;
    // the top attraction has 30%+ and matches at least the next 2 combined.
    private function pickFindings(?array $cmp, array $spots, array $names, array $weekdays, array $dayNumbers): array
    {
        $out  = [];
        $name = fn ($id) => isset($names[$id]) ? $names[$id]->name : 'an unlisted attraction';

        if ($cmp) {
            $cur  = array_sum($cmp['curSpots']);
            $prev = array_sum($cmp['prevSpots']);
            $diff = $cur - $prev;

            // 1. What changed, and where
            if ($prev >= 30 && abs($diff) * 10 >= $prev) {
                $dir  = $diff > 0 ? 1 : -1;
                $word = $diff > 0 ? 'rose' : 'fell';
                $moves = [];
                foreach (array_keys($cmp['curSpots'] + $cmp['prevSpots']) as $id) {
                    $moves[$id] = (($cmp['curSpots'][$id] ?? 0) - ($cmp['prevSpots'][$id] ?? 0)) * $dir;
                }
                arsort($moves);
                $id    = array_key_first($moves);
                $moved = $moves[$id];
                $net   = abs($diff);

                if ($moved > $net) {
                    $where = "{$name($id)} alone {$word} by {$moved}, more than the overall change. Other attractions offset part of it.";
                } elseif ($moved === $net) {
                    $where = "The change at {$name($id)} equals the whole net change.";
                } elseif ($moved * 2 >= $net) {
                    $where = "{$moved} of that net change matches the change at {$name($id)}.";
                } else {
                    $where = "No single attraction explains half of it. The largest was {$name($id)}, which {$word} by {$moved}.";
                }

                $out[] = [
                    'type'   => $diff > 0 ? 'up' : 'down',
                    'title'  => "Visits {$word} by {$net} (" . round($net / $prev * 100) . '%)',
                    'detail' => "{$cur} check-ins in {$cmp['curText']}, against {$prev} in {$cmp['prevText']}. {$where}",
                ];
            }

            // 2. Shift in where visitors come from
            $curO  = array_sum($cmp['curOrigins']);
            $prevO = array_sum($cmp['prevOrigins']);
            if ($curO >= 30 && $prevO >= 30) {
                $best = null;
                foreach (array_keys($cmp['curOrigins'] + $cmp['prevOrigins']) as $o) {
                    $a = ($cmp['prevOrigins'][$o] ?? 0) / $prevO * 100;
                    $b = ($cmp['curOrigins'][$o] ?? 0) / $curO * 100;
                    if (abs($b - $a) >= 5 && (!$best || abs($b - $a) > abs($best[2] - $best[1]))) {
                        $best = [$o, $a, $b];
                    }
                }
                if ($best) {
                    [$o, $a, $b] = $best;
                    $label = $this->originLabel((string) $o);
                    $out[] = [
                        'type'   => 'origin',
                        'title'  => "{$label} share " . ($b > $a ? 'rose' : 'fell') . ' from ' . round($a) . '% to ' . round($b) . '%',
                        'detail' => "Share of check-ins with a recorded origin, {$cmp['curText']} against {$cmp['prevText']}.",
                    ];
                }
            }
        }

        // 3. A day that is much busier than the rest (needs 4+ of every weekday)
        if (array_sum($weekdays) >= 30 && min($dayNumbers) >= 4) {
            $avg = [];
            for ($i = 0; $i < 7; $i++) $avg[$i] = ($weekdays[$i + 1] ?? 0) / $dayNumbers[$i];
            $top    = array_search(max($avg), $avg);
            $others = (array_sum($avg) - $avg[$top]) / 6;
            if ($others > 0 && $avg[$top] / $others >= 1.5) {
                $day = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][$top];
                $out[] = [
                    'type'   => 'day',
                    'title'  => "{$day}s are " . number_format($avg[$top] / $others, 1) . ' times as busy as other days',
                    'detail' => 'Average of ' . number_format($avg[$top], 1) . " check-ins per {$day}, against " . number_format($others, 1) . ' on the other days.',
                ];
            }
        }

        // 4. Dependence on one attraction (archived spots are not named as leader)
        $total  = array_sum($spots);
        $active = array_filter($spots, fn ($id) => isset($names[$id]) && !$names[$id]->is_archived, ARRAY_FILTER_USE_KEY);
        arsort($active);
        if ($total >= 30 && count($active) >= 3) {
            $id     = array_key_first($active);
            $lead   = $active[$id];
            $sum    = 0;
            $behind = 0;
            foreach (array_slice(array_values($active), 1) as $c) {
                if ($sum + $c > $lead) break;
                $sum += $c;
                $behind++;
            }
            if ($lead / $total >= 0.3 && $behind >= 2) {
                $out[] = [
                    'type'   => 'spot',
                    'title'  => "{$name($id)} draws " . round($lead / $total * 100) . '% of check-ins',
                    'detail' => "Its {$lead} check-ins are at least as many as the next {$behind} attractions combined ({$sum}).",
                ];
            }
        }

        return $out;
    }

    private function buildInsights(Request $request): array
    {
        $period = $request->input('period', 'overall');
        if (!in_array($period, ['overall', 'yearly', 'monthly', 'weekly'], true)) $period = 'overall';
        $barangay = $request->input('barangay') ?: null;
        $range    = $this->insightRange($request);
        $prevR    = $this->insightPrevRange($period, $range);

        $total  = $this->insightBase($barangay, $range)->count();
        $prev   = $prevR ? $this->insightBase($barangay, $prevR)->count() : null;
        $change = ($prev !== null && $prev > 0) ? round((($total - $prev) / $prev) * 100, 1) : null;

        $activeDays = (int) $this->insightBase($barangay, $range)
            ->selectRaw('COUNT(DISTINCT DATE(vh.visited_at)) as d')->value('d');

        // Distinct tourists who checked in themselves (companion rows excluded)
        $uniqueVisitors = (int) $this->insightBase($barangay, $range)
            ->whereNull('vh.companion_name')->whereNotNull('vh.tourist_id')
            ->selectRaw('COUNT(DISTINCT vh.tourist_id) as u')->value('u');

        // Day of week (Sun..Sat)
        $wd = $this->insightBase($barangay, $range)
            ->selectRaw('DAYOFWEEK(vh.visited_at) as d, COUNT(*) as c')
            ->groupByRaw('DAYOFWEEK(vh.visited_at)')->pluck('c', 'd');
        $byWeekday = [];
        for ($i = 1; $i <= 7; $i++) $byWeekday[] = (int) ($wd[$i] ?? 0);

        // Hour of day (0..23)
        $hr = $this->insightBase($barangay, $range)
            ->selectRaw('HOUR(vh.visited_at) as h, COUNT(*) as c')
            ->groupByRaw('HOUR(vh.visited_at)')->pluck('c', 'h');
        $byHour = [];
        for ($h = 0; $h < 24; $h++) $byHour[] = (int) ($hr[$h] ?? 0);
        $peakHour = max($byHour) > 0
            ? ['hour' => array_search(max($byHour), $byHour), 'count' => max($byHour)]
            : null;

        $peakDate = $this->insightBase($barangay, $range)
            ->selectRaw('DATE(vh.visited_at) as d, COUNT(*) as c')
            ->groupByRaw('DATE(vh.visited_at)')->orderByDesc('c')->limit(1)->first();

        // Top attractions (+ the same spots in the previous period, for movement)
        $spotsQ = $this->insightBase($barangay, $range);
        if (!$barangay) {
            $spotsQ->join('tourist_attractions as ta_i', 'vh.tourist_spot_id', '=', 'ta_i.id');
        }
        $topSpots = $spotsQ->where('ta_i.is_archived', false)
            ->selectRaw('ta_i.id as id, ta_i.name as name, COUNT(*) as c')
            ->groupBy('ta_i.id', 'ta_i.name')->orderByDesc('c')->limit(5)->get();

        $prevMap = collect();
        if ($prevR && $topSpots->isNotEmpty()) {
            $prevMap = $this->insightBase($barangay, $prevR)
                ->whereIn('vh.tourist_spot_id', $topSpots->pluck('id')->all())
                ->selectRaw('vh.tourist_spot_id as id, COUNT(*) as c')
                ->groupBy('vh.tourist_spot_id')->pluck('c', 'id');
        }
        $spotsOut = $topSpots->map(function ($s) use ($prevR, $prevMap) {
            $delta = null;
            if ($prevR) {
                $p = (int) ($prevMap[$s->id] ?? 0);
                $delta = $p > 0 ? round((($s->c - $p) / $p) * 100) : 'new';
            }
            return ['name' => $s->name, 'count' => (int) $s->c, 'delta' => $delta];
        })->values();

        $topBarangays = collect();
        if (!$barangay) {
            $topBarangays = $this->insightBase(null, $range)
                ->join('tourist_attractions as ta_i', 'vh.tourist_spot_id', '=', 'ta_i.id')
                ->join('barangays as b_i', 'ta_i.barangay_id', '=', 'b_i.id')
                ->selectRaw('b_i.name as name, COUNT(*) as c')
                ->groupBy('b_i.id', 'b_i.name')->orderByDesc('c')->limit(5)->get();
        }

        $originTotal = (int) $this->insightBase($barangay, $range)->whereNotNull('vh.origin')->count();
        $origins = $this->insightBase($barangay, $range)->whereNotNull('vh.origin')
            ->selectRaw('vh.origin as name, COUNT(*) as c')
            ->groupBy('vh.origin')->orderByDesc('c')->limit(5)->get()
            ->map(fn($o) => ['name' => $this->originLabel($o->name), 'count' => (int) $o->c]);

        $topCountries = collect();
        if (Schema::hasColumn('visit_history', 'country')) {
            $topCountries = $this->insightBase($barangay, $range)
                ->where('vh.origin', 'foreign')->whereNotNull('vh.country')->where('vh.country', '!=', '')
                ->selectRaw('vh.country as name, COUNT(*) as c')
                ->groupBy('vh.country')->orderByDesc('c')->limit(3)->get()
                ->map(fn($c) => ['name' => $c->name, 'count' => (int) $c->c]);
        }

        $sex = $this->insightBase($barangay, $range)->whereNotNull('vh.sex')
            ->selectRaw('LOWER(TRIM(vh.sex)) as s, COUNT(*) as c')->groupByRaw('LOWER(TRIM(vh.sex))')->pluck('c', 's');

        // Solo vs group check-ins (main rows only)
        $types = $this->insightBase($barangay, $range)->whereNull('vh.companion_name')
            ->selectRaw('vh.visit_type as t, COUNT(*) as c')->groupBy('vh.visit_type')->pluck('c', 't');

        return [
            'label'          => $this->buildLabel($request),
            'period'         => $period,
            'findings'       => $this->buildStandouts($barangay, $period, $range, $prevR),
            'isPartial'      => $range ? now()->between($range[0], $range[1]) : false,
            'total'          => $total,
            'prevTotal'      => $prev,
            'changePct'      => $change,
            'activeDays'     => $activeDays,
            'avgPerDay'      => $activeDays ? round($total / $activeDays, 1) : 0,
            'uniqueVisitors' => $uniqueVisitors,
            'series'         => $this->insightSeries($barangay, $range, $period),
            'byWeekday'      => $byWeekday,
            'byHour'         => $byHour,
            'peakHour'       => $peakHour,
            'peakDate'       => $peakDate ? ['date' => Carbon::parse($peakDate->d)->format('M d, Y'), 'count' => (int) $peakDate->c] : null,
            'topSpots'       => $spotsOut,
            'topBarangays'   => $topBarangays->map(fn($b) => ['name' => $b->name, 'count' => (int) $b->c])->values(),
            'origins'        => $origins->values(),
            'originTotal'    => $originTotal,
            'topCountries'   => $topCountries->values(),
            'male'           => (int) ($sex['male'] ?? 0) + (int) ($sex['m'] ?? 0),
            'female'         => (int) ($sex['female'] ?? 0) + (int) ($sex['f'] ?? 0),
            'solo'           => (int) ($types['solo'] ?? 0),
            'group'          => (int) ($types['me_and_companions'] ?? 0),
        ];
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