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
use Illuminate\Support\Str;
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
    //  Check-in events — ONE definition shared by the dashboard's
    //  Recent Visits panel and the "View all" modal, so the two can
    //  never disagree. Scoped to ONE barangay (the staff member's own).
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

    private function visitEventsQuery(int $barangayId)
    {
        $main = DB::table('visit_history as vh')
            ->join('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->leftJoin('barangays as b', 'ta.barangay_id', '=', 'b.id')
            ->where('ta.barangay_id', $barangayId)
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
            ->where('ta.barangay_id', $barangayId)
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
    //  Recent Visits panel (top N, newest first). This barangay only.
    // ─────────────────────────────────────────────────────────────

    private function buildRecentVisits(int $barangayId, int $limit = 10): \Illuminate\Support\Collection
    {
        $events = $this->visitEventsQuery($barangayId)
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
    //  (solo|me_and_companions|others_only), date_from, date_to (Y-m-d),
    //  sort (newest|oldest). Always limited to the staff member's barangay.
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

        $q = $this->visitEventsQuery($barangay->id);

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