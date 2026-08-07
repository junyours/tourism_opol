<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HistoricalMonthlyStat;
use Illuminate\Http\Request;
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
        $entries = HistoricalMonthlyStat::with('creator')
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
        $year = (int) $request->get('year', now()->year);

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
        $to   = (int) $request->get('to', now()->year);
        $from = (int) $request->get('from', $to - 4);

        $years = [];
        for ($y = $from; $y <= $to; $y++) {
            $months = self::mergedMonthsForYear($y);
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

    // Shared merge logic — used by both monthlyBreakdown() and
    // yearlyTotals() so a given month's numbers (and which source they
    // came from) are always computed identically in both views.
    private static function mergedMonthsForYear(int $year): array
    {
        // Live gender counts, per month, for this year.
        $liveGender = DB::table('visit_history')
            ->whereYear('visited_at', $year)
            ->whereNotNull('sex')
            ->selectRaw('MONTH(visited_at) as month, LOWER(sex) as sex, COUNT(*) as total')
            ->groupBy('month', 'sex')
            ->get()
            ->groupBy('month');

        // Live origin counts, per month, for this year — only the 4
        // known fixed categories are counted; anything else in the raw
        // data (typos, legacy free-text values, etc.) is intentionally
        // left out rather than guessed at.
        $liveOrigin = DB::table('visit_history')
            ->whereYear('visited_at', $year)
            ->whereIn(DB::raw('LOWER(origin)'), self::ORIGIN_KEYS)
            ->selectRaw('MONTH(visited_at) as month, LOWER(origin) as origin, COUNT(*) as total')
            ->groupBy('month', 'origin')
            ->get()
            ->groupBy('month');

        $manualEntries = HistoricalMonthlyStat::where('year', $year)
            ->get()
            ->keyBy('month');

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $manual = $manualEntries->get($m);

            if ($manual) {
                $months[] = [
                    'month'                  => $m,
                    'month_label'            => self::MONTH_NAMES[$m],
                    'male_count'             => $manual->male_count,
                    'female_count'           => $manual->female_count,
                    'total_visitors'         => $manual->total_visitors,
                    'opol_count'             => $manual->opol_count,
                    'misamis_oriental_count' => $manual->misamis_oriental_count,
                    'other_province_count'   => $manual->other_province_count,
                    'foreign_count'          => $manual->foreign_count,
                    'source'                 => 'manual',
                ];
                continue;
            }

            $genderRows = $liveGender->get($m, collect());
            $male   = (int) ($genderRows->firstWhere('sex', 'male')->total ?? 0);
            $female = (int) ($genderRows->firstWhere('sex', 'female')->total ?? 0);

            $originRows = $liveOrigin->get($m, collect());
            $originCount = fn($key) => (int) ($originRows->firstWhere('origin', $key)->total ?? 0);

            $months[] = [
                'month'                  => $m,
                'month_label'            => self::MONTH_NAMES[$m],
                'male_count'             => $male,
                'female_count'           => $female,
                'total_visitors'         => $male + $female,
                'opol_count'             => $originCount('opol'),
                'misamis_oriental_count' => $originCount('misamis_oriental'),
                'other_province_count'   => $originCount('other_province'),
                'foreign_count'          => $originCount('foreign'),
                'source'                 => 'live',
            ];
        }

        return $months;
    }
}