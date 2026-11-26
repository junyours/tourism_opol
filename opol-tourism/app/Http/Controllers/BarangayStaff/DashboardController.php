<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Product;
use App\Models\TouristAttraction;
use App\Models\Barangay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Carbon\Carbon;

class DashboardController extends Controller
{
    // ─────────────────────────────────────────────────────────────
    //  Scope
    //  Every visit query is limited to THIS barangay's attractions.
    //  Instead of joining tourist_attractions on every query, the
    //  barangay's attraction ids (a handful of rows) are loaded once per
    //  request and applied as `vh.tourist_spot_id IN (...)`. Archived
    //  attractions are included, same as the old join, so totals match.
    // ─────────────────────────────────────────────────────────────

    private array $spotIdsMemo = [];

    private function spotIds(int $barangayId): array
    {
        return $this->spotIdsMemo[$barangayId] ??= DB::table('tourist_attractions')
            ->where('barangay_id', $barangayId)
            ->pluck('id')
            ->all();
    }

    private function visitBase(int $barangayId)
    {
        return DB::table('visit_history as vh')
            ->whereIn('vh.tourist_spot_id', $this->spotIds($barangayId));
    }

    // ─────────────────────────────────────────────────────────────
    //  Helpers
    // ─────────────────────────────────────────────────────────────

    /**
     * Apply period-based date filter to a query.
     * Supports: overall (no filter), yearly, monthly, weekly.
     */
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
            case 'yearly':
                return 'Year ' . (int) $request->input('year', now()->year);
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
    //  Period-aware chart builders (scoped to barangay)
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

    // '6'   → the last 6 months (one point per month)
    // '12'  → the given calendar year, January to December (empty months = 0)
    // 'all' → every year with data up to this year (one point per year)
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

        // 6 months: rolling, zero-filled, ordered across the new year
        $rows = (clone $query)
            ->where($column, '>=', now()->subMonths(5)->startOfMonth())
            ->selectRaw("DATE_FORMAT({$column}, '%Y-%m') as ym, COUNT(*) as count")
            ->groupByRaw("DATE_FORMAT({$column}, '%Y-%m')")
            ->pluck('count', 'ym');

        return collect(range(5, 0))->map(function ($i) use ($rows) {
            $d = now()->startOfMonth()->subMonths($i);
            return (object) ['month' => $d->format('M'), 'count' => (int) ($rows[$d->format('Y-m')] ?? 0)];
        });
    }

    private function buildVisitsChart(Request $request, int $barangayId): \Illuminate\Support\Collection
    {
        $period = $request->input('period', 'overall');
        $base   = $this->visitBase($barangayId);

        if ($period === 'overall') {
            return $this->monthlySeries(clone $base, 'vh.visited_at', $request->input('visits_range', '6'));
        }

        if ($period === 'yearly') {
            return $this->monthlySeries(clone $base, 'vh.visited_at', '12', (int) $request->input('year', now()->year));
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return (clone $base)
                ->selectRaw("DATE_FORMAT(vh.visited_at, '%e %b') as month, DAY(vh.visited_at) as month_num, COUNT(*) as count")
                ->whereBetween('vh.visited_at', [Carbon::create($year, $month, 1)->startOfMonth(), Carbon::create($year, $month, 1)->endOfMonth()])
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

        // fromSub keeps the union's bindings in the right order when more
        // where clauses (month / year / week) are added after it.
        $base = DB::query()->fromSub($unionQuery, 'all_listings');

        if ($period === 'overall') {
            return $this->monthlySeries(clone $base, 'created_at', $request->input('listings_range', '6'));
        }

        if ($period === 'yearly') {
            return $this->monthlySeries(clone $base, 'created_at', '12', (int) $request->input('year', now()->year));
        }

        if ($period === 'monthly') {
            $month = (int) $request->input('month', now()->month);
            $year  = (int) $request->input('year',  now()->year);
            return (clone $base)
                ->selectRaw("DATE_FORMAT(created_at, '%e %b') as month, DAY(created_at) as month_num, COUNT(*) as count")
                ->whereBetween('created_at', [Carbon::create($year, $month, 1)->startOfMonth(), Carbon::create($year, $month, 1)->endOfMonth()])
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
        $q = $this->visitBase($barangayId);
        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q->count();
    }

    private function buildGenderData(Request $request, int $barangayId): array
    {
        $q = $this->visitBase($barangayId)->whereNotNull('vh.sex');
        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q->selectRaw('vh.sex, COUNT(*) as count')
                 ->groupBy('vh.sex')
                 ->pluck('count', 'sex')
                 ->toArray();
    }

    private function buildOriginData(Request $request, int $barangayId): \Illuminate\Support\Collection
    {
        $q = $this->visitBase($barangayId)->whereNotNull('vh.origin');
        $this->applyDateFilter($q, $request, 'vh.visited_at');
        return $q->selectRaw('vh.origin, COUNT(*) as count')
                 ->groupBy('vh.origin')
                 ->orderByDesc('count')
                 ->get();
    }

    // Top countries of FOREIGN visitors at this barangay's attractions.
    // Empty until the `country` column exists and visits start recording it.
    private function buildCountryData(Request $request, int $barangayId, int $limit = 5): \Illuminate\Support\Collection
    {
        if (!Schema::hasColumn('visit_history', 'country')) {
            return collect();
        }

        $q = $this->visitBase($barangayId)
            ->where('vh.origin', 'foreign')
            ->whereNotNull('vh.country')
            ->where('vh.country', '!=', '');
        $this->applyDateFilter($q, $request, 'vh.visited_at');

        return $q->selectRaw('vh.country, COUNT(*) as count')
                 ->groupBy('vh.country')
                 ->orderByDesc('count')
                 ->limit($limit)
                 ->get();
    }

    // Counts visits per spot FIRST (small grouped query), then joins the
    // attraction details — the wide `images` column is never part of the GROUP BY.
    private function buildTopSpots(Request $request, int $barangayId, int $limit = 3): \Illuminate\Support\Collection
    {
        $counts = $this->visitBase($barangayId)
            ->selectRaw('vh.tourist_spot_id, COUNT(*) as visit_count');
        $this->applyDateFilter($counts, $request, 'vh.visited_at');
        $counts->groupBy('vh.tourist_spot_id');

        return DB::table('tourist_attractions as ta')
            ->joinSub($counts, 'c', 'ta.id', '=', 'c.tourist_spot_id')
            ->where('ta.is_archived', false)
            ->select('ta.id', 'ta.name', 'ta.image_url', 'ta.images', 'c.visit_count')
            ->orderByDesc('c.visit_count')
            ->limit($limit)
            ->get();
    }

    // ─────────────────────────────────────────────────────────────
    //  Top rated spots — scoped to barangay
    //  Condition: 10+ visits (all-time) + at least 1 visible review.
    // ─────────────────────────────────────────────────────────────

    private function buildTopRatedSpots(int $barangayId): \Illuminate\Support\Collection
    {
        $ids = $this->spotIds($barangayId);

        // All-time visit totals per spot in this barangay
        $visitCounts = DB::table('visit_history')
            ->whereIn('tourist_spot_id', $ids)
            ->selectRaw('tourist_spot_id, COUNT(*) as total_visits')
            ->groupBy('tourist_spot_id');

        // Review stats (visible, non-archived) — only this barangay's spots
        $reviewStats = DB::table('reviews')
            ->whereIn('tourist_spot_id', $ids)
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
    //  never disagree. Scoped to ONE barangay (the staff member's own).
    //  Same shape as the admin dashboard's version.
    //
    //  An event is either:
    //    • a MAIN visit  — a tourist's own check-in (solo, or a group
    //      they scanned for), or
    //    • a GUESTS batch — companion rows scanned by someone who did
    //      not check in themselves (visit_type = others_only), or a
    //      companion batch whose main row is missing.
    //  A companion batch that already belongs to a main visit is NOT
    //  listed again as its own "guests" row.
    //
    //  Returns a builder over the union; callers add filters, ordering
    //  and limit/paginate. Columns: id, full_name, visitor_email,
    //  visitor_phone, spot_id, spot_name, barangay_name, visited_at,
    //  visit_type, origin, sex, check_in_method, scan_key, kind.
    //
    //  $since / $until (optional): only look at visits inside that window.
    //  They are applied INSIDE both halves of the union, so MySQL never
    //  builds the whole table before filtering.
    // ─────────────────────────────────────────────────────────────

    private function visitEventsQuery(int $barangayId, ?string $since = null, ?string $until = null)
    {
        $ids = $this->spotIds($barangayId);

        $main = DB::table('visit_history as vh')
            ->join('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->leftJoin('barangays as b', 'ta.barangay_id', '=', 'b.id')
            ->whereIn('vh.tourist_spot_id', $ids)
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
            ->whereIn('vh.tourist_spot_id', $ids)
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
        // the small tables by primary key — same hint the admin dashboard uses.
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
    //  Recent Visits panel (top N, newest first). This barangay only.
    //  Only the newest ~$limit*50 raw rows are considered, so the query
    //  never scans this barangay's whole visit history.
    // ─────────────────────────────────────────────────────────────

    private function buildRecentVisits(int $barangayId, int $limit = 10): \Illuminate\Support\Collection
    {
        $since = $this->visitBase($barangayId)
            ->orderByDesc('vh.visited_at')
            ->limit($limit * 50)
            ->pluck('vh.visited_at')
            ->last();

        $events = $this->visitEventsQuery($barangayId, $since)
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
    //  "View all" modal  →  GET /barangay/dashboard/visits
    //  Search + filters + sort + pagination over the same events as
    //  the Recent Visits panel. Every row carries its full details
    //  (companions included), so opening one needs no second request.
    //
    //  Params: page, per_page (10|25|50), search, type
    //  (solo|me_and_companions|others_only), date_from, date_to (Y-m-d),
    //  sort (newest|oldest), all (1 = no date limit).
    //  Always limited to the staff member's barangay.
    //
    //  PERFORMANCE (same rules as the admin dashboard): with no dates
    //  given, only the last 7 days are loaded. `all=1` looks at every row
    //  and skips the slow total count — meta.total / meta.last_page are
    //  then null; use meta.has_more for "Next".
    // ─────────────────────────────────────────────────────────────

    public function visitsList(Request $request)
    {
        $user     = Auth::user();
        $profile  = DB::table('profiles')->where('id', $user->id)->first();
        $barangay = $profile ? Barangay::find($profile->barangay_id) : null;

        if (!$barangay) {
            return response()->json(['error' => 'No barangay assigned'], 403);
        }

        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) $perPage = 10;

        $all  = $request->boolean('all');
        $from = $this->parseDay($request->input('date_from'));
        $to   = $this->parseDay($request->input('date_to'));

        // No dates given → last 7 days, so the default view never scans the whole history.
        if (!$all && !$from && !$to) {
            $from = now()->subDays(7)->startOfDay();
        }

        $q = $this->visitEventsQuery(
            $barangay->id,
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
        $visitStats = $this->visitBase($barangayId)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN vh.visited_at >= ? AND vh.visited_at <= ? THEN 1 ELSE 0 END) as this_month
            ', [now()->startOfMonth(), now()->endOfMonth()])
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
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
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
        $visitsPerMonth = $this->monthlySeries($this->visitBase($barangayId), 'vh.visited_at', '6');

        $newListingsPerMonth = $this->monthlySeries(
            DB::table(function ($q) use ($barangayId) {
                $q->selectRaw("created_at")->from('tourist_attractions')
                    ->where('barangay_id', $barangayId)->where('is_archived', false)
                    ->unionAll(DB::table('services')->selectRaw("created_at")
                        ->where('barangay_id', $barangayId)->where('is_archived', false))
                    ->unionAll(DB::table('products')->selectRaw("created_at")
                        ->where('barangay_id', $barangayId)->where('is_archived', false));
            }, 'all_listings'),
            'created_at', '6'
        );

        // ── Top Visited Spots (all-time, enriched with ratings) ───
        $topSpots = $this->enrichSpots($this->buildTopSpots(new Request(), $barangayId, 3));

        // ── Top Rated Spots (barangay-scoped, 10+ visits) ─────────
        // Changes slowly (needs 10+ visits and reviews) — cached for 5 minutes per barangay
        $topRatedSpots = Cache::remember(
            'barangay.dash.top_rated.' . $barangayId, 300,
            fn() => $this->enrichSpots($this->buildTopRatedSpots($barangayId))
        );

        // ── Visitor demographics (all-time) ───────────────────────
        $visitorSex = $this->visitBase($barangayId)
            ->whereNotNull('vh.sex')
            ->selectRaw('vh.sex, COUNT(*) as count')
            ->groupBy('vh.sex')
            ->pluck('count', 'sex')
            ->toArray();

        $visitorOrigin = $this->visitBase($barangayId)
            ->whereNotNull('vh.origin')
            ->selectRaw('vh.origin, COUNT(*) as count')
            ->groupBy('vh.origin')
            ->orderByDesc('count')
            ->get();

        // Foreign visitors by country (the view shows the top 3 + "Others")
        $visitorCountries = $this->buildCountryData(new Request(), $barangayId, 300);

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
            'visitorSex', 'visitorOrigin', 'visitorCountries', 'recentActivities',
            'recentVisits', 'thisMonth', 'listingStatuses'
        ));
    }

    // ─────────────────────────────────────────────────────────────
    //  AJAX filter endpoint  →  GET /barangay/dashboard/filter
    //  Each filter combination is computed once per barangay, then
    //  served from the cache for 5 minutes (same as the admin
    //  dashboard). Run `php artisan cache:clear` to see fresh numbers
    //  immediately.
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

        $key = 'barangay.dash.filter.' . $barangayId . '.' . md5(json_encode($request->only(
            ['period', 'month', 'year', 'week', 'visits_range', 'listings_range']
        )));

        return response()->json(
            Cache::remember($key, 300, fn () => $this->buildFilterPayload($request, $barangayId))
        );
    }

    private function buildFilterPayload(Request $request, int $barangayId): array
    {
        $topSpots    = $this->enrichSpots($this->buildTopSpots($request, $barangayId, 3));
        $countryData = $this->buildCountryData($request, $barangayId, 300);
        $overall     = $request->input('period', 'overall') === 'overall';

        return [
            'stats' => [
                'total_visits' => $this->buildVisitCount($request, $barangayId),
            ],
            'visitsPerMonth'      => $this->buildVisitsChart($request, $barangayId),
            'newListingsPerMonth' => $this->buildNewListingsChart($request, $barangayId),
            'topSpots'            => $topSpots,
            'genderData'          => $this->buildGenderData($request, $barangayId),
            'originData'          => $this->buildOriginData($request, $barangayId),
            'countryData'         => $countryData,
            'countryAll'          => $countryData,   // same list — one query, not two
            'label'               => $this->buildLabel($request),
            'trendLabel'          => $this->buildTrendLabel($request),
            'visitsTrendLabel'    => $overall
                ? $this->rangeLabel($this->normalizeRange($request->input('visits_range', '6')))
                : $this->buildTrendLabel($request),
            'newListingsTrendLabel' => $overall
                ? $this->rangeLabel($this->normalizeRange($request->input('listings_range', '6')))
                : $this->buildTrendLabel($request),
        ];
    }

    // ─────────────────────────────────────────────────────────────
    //  INSIGHTS modal  →  GET /barangay/dashboard/insights
    //  Params: period (overall|yearly|monthly|weekly), year, month, week
    //
    //  SCOPE: the barangay comes ONLY from the logged-in account's profile.
    //  The request is never allowed to name a barangay, so a staff member
    //  cannot ask for another barangay's numbers.
    //  Cached per barangay (the barangay id is part of the cache key).
    // ─────────────────────────────────────────────────────────────

    public function insights(Request $request)
    {
        $profile  = DB::table('profiles')->where('id', Auth::id())->first();
        $barangay = $profile ? Barangay::find($profile->barangay_id) : null;

        if (!$barangay) {
            return response()->json(['error' => 'No barangay assigned'], 403);
        }

        // A finished period rarely changes: keep it 1 hour. Overall and periods
        // still in progress get new check-ins: keep them 60 seconds.
        $range    = $this->insightRange($request);
        $finished = $range && $range[1]->lt(now());

        $key = 'barangay.dash.insights.v1.' . $barangay->id . '.'
             . md5(json_encode($request->only(['period', 'month', 'year', 'week'])))
             . ($finished ? '.done' : '.live');

        return response()
            ->json(Cache::remember($key, $finished ? 3600 : 60, fn () => $this->buildInsights($request, $barangay->id)))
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

    // Visits of THIS barangay's attractions only (same base as every other query here).
    private function insightBase(int $barangayId, ?array $range)
    {
        $q = $this->visitBase($barangayId);
        if ($range) {
            $q->whereBetween('vh.visited_at', [$range[0], $range[1]]);
        }
        return $q;
    }

    private function buildInsights(Request $request, int $barangayId): array
    {
        $period = $request->input('period', 'overall');
        if (!in_array($period, ['overall', 'yearly', 'monthly', 'weekly'], true)) $period = 'overall';

        $range = $this->insightRange($request);
        $prevR = $this->insightPrevRange($period, $range);

        $total  = $this->insightBase($barangayId, $range)->count();
        $prev   = $prevR ? $this->insightBase($barangayId, $prevR)->count() : null;
        $change = ($prev !== null && $prev > 0) ? round((($total - $prev) / $prev) * 100, 1) : null;

        $activeDays = (int) $this->insightBase($barangayId, $range)
            ->selectRaw('COUNT(DISTINCT DATE(vh.visited_at)) as d')->value('d');

        // Day of week (Sun..Sat)
        $wd = $this->insightBase($barangayId, $range)
            ->selectRaw('DAYOFWEEK(vh.visited_at) as d, COUNT(*) as c')
            ->groupByRaw('DAYOFWEEK(vh.visited_at)')->pluck('c', 'd');
        $byWeekday = [];
        for ($i = 1; $i <= 7; $i++) $byWeekday[] = (int) ($wd[$i] ?? 0);

        // Hour of day (0..23)
        $hr = $this->insightBase($barangayId, $range)
            ->selectRaw('HOUR(vh.visited_at) as h, COUNT(*) as c')
            ->groupByRaw('HOUR(vh.visited_at)')->pluck('c', 'h');
        $byHour = [];
        for ($h = 0; $h < 24; $h++) $byHour[] = (int) ($hr[$h] ?? 0);
        $peakHour = max($byHour) > 0
            ? ['hour' => array_search(max($byHour), $byHour), 'count' => max($byHour)]
            : null;

        $peakDate = $this->insightBase($barangayId, $range)
            ->selectRaw('DATE(vh.visited_at) as d, COUNT(*) as c')
            ->groupByRaw('DATE(vh.visited_at)')->orderByDesc('c')->limit(1)->first();

        // Top attractions (this barangay only; archived ones are not listed)
        $topSpots = $this->insightBase($barangayId, $range)
            ->join('tourist_attractions as ta_i', 'vh.tourist_spot_id', '=', 'ta_i.id')
            ->where('ta_i.is_archived', false)
            ->selectRaw('ta_i.id as id, ta_i.name as name, COUNT(*) as c')
            ->groupBy('ta_i.id', 'ta_i.name')->orderByDesc('c')->limit(5)->get();

        $originTotal = (int) $this->insightBase($barangayId, $range)->whereNotNull('vh.origin')->count();
        $origins = $this->insightBase($barangayId, $range)->whereNotNull('vh.origin')
            ->selectRaw('vh.origin as name, COUNT(*) as c')
            ->groupBy('vh.origin')->orderByDesc('c')->limit(5)->get()
            ->map(fn ($o) => ['name' => $this->originLabel($o->name), 'count' => (int) $o->c]);

        $topCountries = collect();
        if (Schema::hasColumn('visit_history', 'country')) {
            $topCountries = $this->insightBase($barangayId, $range)
                ->where('vh.origin', 'foreign')->whereNotNull('vh.country')->where('vh.country', '!=', '')
                ->selectRaw('vh.country as name, COUNT(*) as c')
                ->groupBy('vh.country')->orderByDesc('c')->limit(3)->get()
                ->map(fn ($c) => ['name' => $c->name, 'count' => (int) $c->c]);
        }

        $sex = $this->insightBase($barangayId, $range)->whereNotNull('vh.sex')
            ->selectRaw('LOWER(TRIM(vh.sex)) as s, COUNT(*) as c')
            ->groupByRaw('LOWER(TRIM(vh.sex))')->pluck('c', 's');

        return [
            'label'        => $this->buildLabel($request),
            'period'       => $period,
            'isPartial'    => $range ? now()->between($range[0], $range[1]) : false,
            'total'        => $total,
            'prevTotal'    => $prev,
            'changePct'    => $change,
            'activeDays'   => $activeDays,
            'avgPerDay'    => $activeDays ? round($total / $activeDays, 1) : 0,
            'byWeekday'    => $byWeekday,
            'peakHour'     => $peakHour,
            'peakDate'     => $peakDate ? ['date' => Carbon::parse($peakDate->d)->format('M d, Y'), 'count' => (int) $peakDate->c] : null,
            'topSpots'     => $topSpots->map(fn ($s) => ['name' => $s->name, 'count' => (int) $s->c])->values()->all(),
            'topBarangays' => [],   // never ranks other barangays
            'origins'      => $origins->values()->all(),
            'originTotal'  => $originTotal,
            'topCountries' => $topCountries->values()->all(),
            'male'         => (int) ($sex['male'] ?? 0) + (int) ($sex['m'] ?? 0),
            'female'       => (int) ($sex['female'] ?? 0) + (int) ($sex['f'] ?? 0),
        ];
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
            'visitorCountries'    => collect([]),
            'recentActivities'    => collect([]),
            'recentVisits'        => collect([]),
            'thisMonth'           => ['visits' => 0, 'new_spots' => 0, 'new_services' => 0, 'new_products' => 0],
            'listingStatuses'     => ['active' => 0, 'inactive' => 0],
        ];
    }
}