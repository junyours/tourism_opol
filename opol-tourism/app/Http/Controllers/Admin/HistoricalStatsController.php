<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HistoricalMonthlyStat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class HistoricalStatsController extends Controller
{
    private const MONTH_NAMES = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
        7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
    ];

    private const ORIGIN_KEYS = ['opol', 'misamis_oriental', 'other_province', 'foreign'];

    // Shared password re-check — every create/edit on this manually-
    // entered historical data requires the admin to re-type their own
    // password, protecting against an accidental or unauthorized edit to
    // numbers that (unlike live visit_history data) have no audit trail
    // of their own — nothing automatically recorded them, so nothing
    // automatically corrects them either.
    private function verifyPassword(Request $request): ?\Illuminate\Http\JsonResponse
    {
        $request->validate(['password' => 'required|string']);

        if (!Hash::check($request->password, auth()->user()->password)) {
            return response()->json(['message' => 'Incorrect password. No changes were made.'], 422);
        }

        return null;
    }

    // ── GET /admin/historical-stats ───────────────────────────
    // FIX: this previously returned raw JSON — but the dashboard's
    // "Historical Data" button navigates here as a normal page link,
    // expecting a full HTML page like every other admin route. Now
    // renders the actual Blade view, with the entries list embedded
    // directly (same pattern the main dashboard already uses for its own
    // initial stats) rather than needing a separate AJAX call just to
    // show the page for the first time.
    public function index()
    {
        $entries = HistoricalMonthlyStat::with('creator:id,full_name')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get()
            ->map(fn($e) => [
                'id'                     => $e->id,
                'year'                   => $e->year,
                'month'                  => $e->month,
                'month_label'            => self::MONTH_NAMES[$e->month] ?? $e->month,
                'male_count'             => $e->male_count,
                'female_count'           => $e->female_count,
                'total_visitors'         => $e->total_visitors,
                'opol_count'             => $e->opol_count,
                'misamis_oriental_count' => $e->misamis_oriental_count,
                'other_province_count'   => $e->other_province_count,
                'foreign_count'          => $e->foreign_count,
                'created_by'             => $e->creator?->full_name ?? 'Unknown',
                'updated_at'             => $e->updated_at->format('M d, Y g:i A'),
            ]);

        return view('admin.historical-stats.index', [
            'entries'    => $entries,
            'monthNames' => self::MONTH_NAMES,
        ]);
    }

    // ── POST /admin/historical-stats ──────────────────────────
    // Creates a NEW entry, or updates the existing one for that exact
    // year+month if it already exists (the unique constraint on the
    // table makes this safe — same period always maps to one row).
    // No delete endpoint exists at all — entries can only be created or
    // corrected via a fresh submission for the same period, never
    // permanently removed.
    public function store(Request $request)
    {
        if ($passwordError = $this->verifyPassword($request)) {
            return $passwordError;
        }

        $validated = $request->validate([
            'year'                   => 'required|integer|min:2000|max:' . (now()->year),
            'month'                  => 'required|integer|min:1|max:12',
            'male_count'             => 'required|integer|min:0',
            'female_count'           => 'required|integer|min:0',
            'opol_count'             => 'required|integer|min:0',
            'misamis_oriental_count' => 'required|integer|min:0',
            'other_province_count'   => 'required|integer|min:0',
            'foreign_count'          => 'required|integer|min:0',
        ]);

        $entry = HistoricalMonthlyStat::updateOrCreate(
            ['year' => $validated['year'], 'month' => $validated['month']],
            [
                'id'                     => (string) Str::uuid(),
                'male_count'             => $validated['male_count'],
                'female_count'           => $validated['female_count'],
                'opol_count'             => $validated['opol_count'],
                'misamis_oriental_count' => $validated['misamis_oriental_count'],
                'other_province_count'   => $validated['other_province_count'],
                'foreign_count'          => $validated['foreign_count'],
                'created_by'             => auth()->id(),
            ]
        );

        return response()->json([
            'message' => 'Saved successfully.',
            'data'    => [
                'id'                     => $entry->id,
                'year'                   => $entry->year,
                'month'                  => $entry->month,
                'month_label'            => self::MONTH_NAMES[$entry->month] ?? $entry->month,
                'male_count'             => $entry->male_count,
                'female_count'           => $entry->female_count,
                'total_visitors'         => $entry->total_visitors,
                'opol_count'             => $entry->opol_count,
                'misamis_oriental_count' => $entry->misamis_oriental_count,
                'other_province_count'   => $entry->other_province_count,
                'foreign_count'          => $entry->foreign_count,
            ],
        ]);
    }

    // ── GET /admin/historical-stats/monthly?year=2026 ─────────
    // 12 months within ONE selected year, each either the LIVE numbers
    // from visit_history (for periods the system was actually tracking)
    // or the admin's manually-entered numbers (for older periods, or any
    // month the admin has explicitly chosen to supply/correct). A manual
    // entry always takes precedence when one exists for that exact
    // month — that's the admin deliberately saying "use these numbers
    // instead", whether to fill a gap or override.
    public function monthlyBreakdown(Request $request)
    {
        $year = max(2000, min((int) $request->get('year', now()->year), now()->year));

        return response()->json([
            'year'   => $year,
            'months' => self::mergedMonthsForYear($year),
        ]);
    }

    // ── GET /admin/historical-stats/yearly?from=2022&to=2026 ──
    // The "compare by year" view — one total per year across a range,
    // each year's total being the sum of its 12 (live+manual-merged)
    // months' total_visitors, using the exact same precedence rule as
    // the monthly view above so both views always agree with each other.
    public function yearlyTotals(Request $request)
    {
        // Clamp to a sane window (2000 → this year, max 15 years) so a
        // hand-crafted URL can't trigger a huge loop.
        $to   = min((int) $request->get('to', now()->year), now()->year);
        $from = (int) $request->get('from', $to - 4);
        if ($from > $to) [$from, $to] = [$to, $from];
        $from = max($from, 2000, $to - 14);

        // ONE live query + ONE manual-entries query for the whole range
        // (was 3 queries per year).
        $merged = self::mergedMonthsForRange($from, $to);

        $years = [];
        for ($y = $from; $y <= $to; $y++) {
            $months = $merged[$y];
            $sum = fn($key) => array_sum(array_column($months, $key));
            $years[] = [
                'year'                   => $y,
                'total_visitors'         => $sum('total_visitors'),
                'male_count'             => $sum('male_count'),
                'female_count'           => $sum('female_count'),
                'opol_count'             => $sum('opol_count'),
                'misamis_oriental_count' => $sum('misamis_oriental_count'),
                'other_province_count'   => $sum('other_province_count'),
                'foreign_count'          => $sum('foreign_count'),
            ];
        }

        return response()->json(['years' => $years]);
    }

    // Live numbers for each year in the range, as [year => [month => counts]].
    // A year's live aggregate is cached (60 s for the current year, 1 h
    // for past years); only years not already cached hit the database,
    // and they do so in ONE grouped query. Sex and origin are counted
    // together (conditional sums) instead of in two separate scans, and the
    // date filter is a plain range so the visited_at index can be used.
    private static function liveByYear(int $from, int $to): array
    {
        $out = [];
        $missing = [];
        for ($y = $from; $y <= $to; $y++) {
            $cached = Cache::get("histstats:live:{$y}");
            if ($cached === null) $missing[] = $y; else $out[$y] = $cached;
        }

        if ($missing) {
            $lo = min($missing);
            $hi = max($missing);

            $cols = ['male' => "LOWER(sex) = 'male'", 'female' => "LOWER(sex) = 'female'"];
            foreach (self::ORIGIN_KEYS as $k) $cols[$k] = "LOWER(origin) = '{$k}'";
            $sums = collect($cols)->map(fn($cond, $alias) => "SUM({$cond}) as `{$alias}`")->implode(', ');
            $rows = DB::table('visit_history')
                ->whereBetween('visited_at', ["{$lo}-01-01 00:00:00", "{$hi}-12-31 23:59:59"])
                ->selectRaw("YEAR(visited_at) as y, MONTH(visited_at) as m, {$sums}")
                ->groupBy('y', 'm')
                ->get();

            $byYear = [];
            foreach ($rows as $r) {
                $byYear[(int) $r->y][(int) $r->m] = [
                    'male'             => (int) $r->male,
                    'female'           => (int) $r->female,
                    'opol'             => (int) $r->opol,
                    'misamis_oriental' => (int) $r->misamis_oriental,
                    'other_province'   => (int) $r->other_province,
                    'foreign'          => (int) $r->foreign,
                ];
            }

            foreach ($missing as $y) {
                $data = $byYear[$y] ?? [];
                Cache::put("histstats:live:{$y}", $data, $y >= now()->year ? 60 : 3600);
                $out[$y] = $data;
            }
        }

        return $out;
    }

    // Shared merge logic — used by both monthlyBreakdown() and
    // yearlyTotals() so a given month's numbers (and which source they
    // came from) are always computed identically in both views.
    // A manual entry always wins over live data for its month.
    private static function mergedMonthsForRange(int $from, int $to): array
    {
        $live   = self::liveByYear($from, $to);
        $manual = HistoricalMonthlyStat::whereBetween('year', [$from, $to])
            ->get()->groupBy('year')->map(fn($g) => $g->keyBy('month'));

        $result = [];
        for ($year = $from; $year <= $to; $year++) {
            $manualYear = $manual->get($year, collect());
            $liveYear   = $live[$year] ?? [];
            $months = [];

            for ($m = 1; $m <= 12; $m++) {
                if ($e = $manualYear->get($m)) {
                    $months[] = [
                        'month'                  => $m,
                        'month_label'            => self::MONTH_NAMES[$m],
                        'male_count'             => $e->male_count,
                        'female_count'           => $e->female_count,
                        'total_visitors'         => $e->total_visitors,
                        'opol_count'             => $e->opol_count,
                        'misamis_oriental_count' => $e->misamis_oriental_count,
                        'other_province_count'   => $e->other_province_count,
                        'foreign_count'          => $e->foreign_count,
                        'source'                 => 'manual',
                    ];
                    continue;
                }

                $l = $liveYear[$m] ?? null;
                $male   = $l['male']   ?? 0;
                $female = $l['female'] ?? 0;
                $months[] = [
                    'month'                  => $m,
                    'month_label'            => self::MONTH_NAMES[$m],
                    'male_count'             => $male,
                    'female_count'           => $female,
                    'total_visitors'         => $male + $female,
                    'opol_count'             => $l['opol'] ?? 0,
                    'misamis_oriental_count' => $l['misamis_oriental'] ?? 0,
                    'other_province_count'   => $l['other_province'] ?? 0,
                    'foreign_count'          => $l['foreign'] ?? 0,
                    'source'                 => 'live',
                ];
            }
            $result[$year] = $months;
        }
        return $result;
    }

    private static function mergedMonthsForYear(int $year): array
    {
        return self::mergedMonthsForRange($year, $year)[$year];
    }
}