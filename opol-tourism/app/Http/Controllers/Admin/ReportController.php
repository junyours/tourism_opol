<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\GeneratedReport;
use App\Models\TourGuideRating;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class SimpleExport implements FromArray, WithHeadings, WithTitle, WithStyles
{
    public function __construct(
        private string $sheetTitle,
        private array  $headings,
        private array  $rows,
    ) {}

    public function array(): array    { return $this->rows; }
    public function headings(): array { return $this->headings; }
    public function title(): string   { return $this->sheetTitle; }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}

class ReportController extends Controller
{
    // Per-request memo so the guide/provider earnings (the heaviest
    // calculation in this controller) are only ever computed once per
    // month/year, no matter how many places ask for them.
    private array $earnMemo = [];

    // ── Reports Index ─────────────────────────────────────────
    public function index(Request $request)
    {
        $allTypes = ['visitors', 'spots', 'demographics', 'bookings', 'salary'];

        // Multi-select, opt-IN model: nothing checked = show everything
        // (a default "browse all" view); checking one or more types
        // narrows the view down to just those. Additive — checking a
        // second type adds it alongside the first, rather than replacing
        // it.
        //
        // $types is kept as the RAW checkbox selection (possibly empty)
        // so the chips render correctly unchecked by default — it must
        // NOT be silently defaulted to $allTypes here, or every chip
        // would incorrectly render as checked whenever nothing was
        // actually picked. $typesToShow is the separate, actual set of
        // data to display: the explicit selection if there is one,
        // otherwise everything.
        $types = $request->get('types', []);
        if (!is_array($types)) $types = [$types];
        $types = array_values(array_intersect($types, $allTypes));

        $month = (int) $request->get('month', now()->month);
        $year  = (int) $request->get('year', now()->year);
        $barangayId = (int) $request->get('barangay', 0); // 0 = All Barangays
        $fresh = $request->boolean('fresh'); // ?fresh=1 skips the 60s result cache

        $typesToShow = empty($types) ? $allTypes : $types;

        // Bookings/Salary can't be meaningfully filtered by barangay — a
        // booking's package can span multiple barangays at once, and
        // custom/service-only bookings have no location at all. Rather
        // than show them unfiltered (misleadingly implying the barangay
        // filter applied), exclude them entirely whenever a specific
        // barangay is selected. Enforced here too (not just hidden in the
        // UI) so it can't be bypassed via a hand-crafted URL.
        if ($barangayId > 0) {
            $typesToShow = array_values(array_diff($typesToShow, ['bookings', 'salary']));
        }

        // One data-set per selected type, keyed by type name — the view
        // loops over this and renders a section per entry, in the same
        // order as $allTypes (not necessarily the order they were
        // selected in) for a consistent, predictable layout.
        $reports = [];
        foreach ($allTypes as $t) {
            if (in_array($t, $typesToShow)) {
                $reports[$t] = $this->reportData($t, $month, $year, $barangayId, $fresh);
            }
        }

        $typeMeta = [
            'visitors'     => ['icon' => 'bi-people',         'label' => 'Visitors',     'color' => '#0d6efd'],
            'spots'        => ['icon' => 'bi-geo-alt',        'label' => 'Attractions',  'color' => '#198754'],
            'demographics' => ['icon' => 'bi-bar-chart',      'label' => 'Demographics', 'color' => '#0dcaf0'],
            'bookings'     => ['icon' => 'bi-calendar-check', 'label' => 'Bookings',     'color' => '#fd7e14'],
            'salary'       => ['icon' => 'bi-cash-stack',     'label' => 'Salary/Earnings', 'color' => '#dc3545'],
        ];

        // AJAX requests (live filter updates, matching the dashboard's
        // instant-update behavior) only need the results section
        // re-rendered — not the whole page. The summary strip and the
        // barangay list are therefore only built for full page loads.
        if ($request->ajax()) {
            return view('admin.reports.partials._report-content', compact(
                'types', 'allTypes', 'month', 'year', 'reports', 'typeMeta'
            ));
        }

        $summary   = $this->summaryStats();
        $barangays = Cache::remember('reports:barangays', 300, fn() => DB::table('barangays')->orderBy('name')->get());

        return view('admin.reports.index', compact('summary', 'types', 'allTypes', 'month', 'year', 'reports', 'typeMeta', 'barangays', 'barangayId'));
    }

    // Header strip numbers. Cached for a minute — they are headline
    // totals, not something that has to be to-the-second.
    private function summaryStats(): array
    {
        return Cache::remember('reports:summary', 60, fn() => [
            'total_visitors' => DB::table('visit_history')->count(),
            'total_spots'    => DB::table('tourist_attractions')->where('status', 'approved')->where('is_active', true)->count(),
            'total_guides'   => User::where('role', 'tour_guide')->where('is_active', true)->count(),
            'total_bookings' => DB::table('tour_guide_bookings')->where('status', 'completed')->count(),
        ]);
    }

    // Short result cache for the on-screen report sections, so flipping
    // chips/filters back and forth doesn't recompute the same numbers.
    // Bookings are paginated per request so they're never cached, and
    // exports never go through here (they always read fresh data).
    private function reportData(string $type, int $month, int $year, int $barangayId, bool $fresh): array
    {
        if ($fresh || $type === 'bookings') {
            return $this->getReportTypeData($type, $month, $year, $barangayId);
        }
        return Cache::remember(
            "reports:v1:{$type}:{$month}:{$year}:{$barangayId}",
            60,
            fn() => $this->getReportTypeData($type, $month, $year, $barangayId)
        );
    }

    // ── Period filter (index-friendly) ──────────────────────────
    // Replaces whereMonth()/whereYear(), which wrap the column in a
    // function and force a full table scan. A plain BETWEEN range can use
    // an index on the date column and returns exactly the same rows.
    // $month === 0 → whole year, $year === 0 → all time (month-only
    // keeps the old whereMonth behaviour, since "January of every year"
    // can't be expressed as one range).
    private function period($q, string $col, int $month, int $year)
    {
        if ($year > 0 && $month > 0) {
            $start = Carbon::create($year, $month, 1)->startOfMonth();
            return $q->whereBetween($col, [$start->format('Y-m-d H:i:s'), $start->copy()->endOfMonth()->format('Y-m-d H:i:s')]);
        }
        if ($year > 0) {
            return $q->whereBetween($col, ["{$year}-01-01 00:00:00", "{$year}-12-31 23:59:59"]);
        }
        if ($month > 0) {
            return $q->whereMonth($col, $month);
        }
        return $q;
    }

    // ── Salary/Earnings — shared calculation ────────────────────
    // Matches the mobile app's guide "Salary & Earnings" screen exactly,
    // so this report can never show a different number than what a guide
    // sees for themselves:
    //   - Salary: 20% of a PACKAGE's price (paid in full through the app).
    //   - Earning: a CUSTOM tour's itinerary charge (per-day rate × days,
    //     found by subtracting the add-on services' own cost from the
    //     booking's stored total — the services belong to their
    //     providers, not the guide).
    // Both are combined into one 'total_earnings' figure per guide here.
    //
    // Optimized: every booking's service rows, every service and every
    // guide rating is loaded in ONE query each (was one query per booking,
    // per service row and per guide), then the exact same formulas run
    // in memory.
    private function computeGuideSalaryEarnings(int $month, int $year): \Illuminate\Support\Collection
    {
        $key = "g:{$month}:{$year}";
        if (isset($this->earnMemo[$key])) return $this->earnMemo[$key];

        $bookings = $this->period(
            DB::table('tour_guide_bookings')
                ->where('status', 'completed')
                ->whereIn('booking_type', ['package', 'custom']),
            'booking_date', $month, $year
        )->get(['id', 'tour_guide_id', 'booking_type', 'total_price']);

        if ($bookings->isEmpty()) {
            return $this->earnMemo[$key] = collect();
        }

        // Add-on service rows (approved/completed) for all custom bookings at once.
        $customIds = $bookings->where('booking_type', 'custom')->pluck('id')->all();
        $rowsByBooking = collect();
        $services = collect();
        if ($customIds) {
            $rowsByBooking = \App\Models\BookingServiceStatus::whereIn('booking_id', $customIds)
                ->whereIn('status', ['approved', 'completed'])
                ->get()->groupBy('booking_id');
            $serviceIds = $rowsByBooking->flatten(1)->pluck('service_id')->unique()->values()->all();
            $services = $serviceIds
                ? \App\Models\Service::whereIn('id', $serviceIds)->get()->keyBy('id')
                : collect();
        }

        $byGuide = [];

        foreach ($bookings as $b) {
            $guideId = $b->tour_guide_id;
            $byGuide[$guideId] ??= ['tours_completed' => 0, 'salary' => 0.0, 'earning' => 0.0];
            $byGuide[$guideId]['tours_completed']++;

            if ($b->booking_type === 'package') {
                $byGuide[$guideId]['salary'] += round((float) $b->total_price * 0.20, 2);
                continue;
            }

            // Custom: same itinerary-by-subtraction + per-service cost
            // formula as GuideApiController::earnings() — kept in sync
            // deliberately, since both answer the same question.
            $servicesTotal = (float) ($rowsByBooking->get($b->id) ?? collect())->sum(function ($row) use ($services) {
                $service = $services->get($row->service_id);
                return $service ? $this->reportGuideServiceCost($service, $row) : 0.0;
            });
            $itineraryTotal = max(0, round((float) $b->total_price - $servicesTotal, 2));
            $byGuide[$guideId]['earning'] += $itineraryTotal;
        }

        $guideIds = array_keys($byGuide);
        $profiles = DB::table('profiles')->whereIn('id', $guideIds)->get(['id', 'full_name', 'phone'])->keyBy('id');

        // All guides' average ratings in one grouped query.
        $ratings = DB::table((new TourGuideRating)->getTable() . ' as r')
            ->join('tour_guide_bookings as tb', 'tb.id', '=', 'r.booking_id')
            ->whereIn('tb.tour_guide_id', $guideIds)
            ->selectRaw('tb.tour_guide_id as gid, AVG(r.rating) as avg_rating')
            ->groupBy('tb.tour_guide_id')
            ->pluck('avg_rating', 'gid');

        return $this->earnMemo[$key] = collect($byGuide)->map(function ($data, $guideId) use ($profiles, $ratings) {
            $p = $profiles->get($guideId);
            return (object) [
                'id'              => $guideId,
                'full_name'       => $p->full_name ?? 'Unknown Guide',
                'phone'           => $p->phone ?? null,
                'tours_completed' => $data['tours_completed'],
                'salary'          => round($data['salary'], 2),
                'earning'         => round($data['earning'], 2),
                'total_earnings'  => round($data['salary'] + $data['earning'], 2),
                'avg_rating'      => (float) ($ratings[$guideId] ?? 0),
            ];
        })->sortByDesc('total_earnings')->values();
    }

    // Same per-service cost formula as GuideApiController::
    // guideEarningsServiceCost() — is_transport is derived from the
    // SERVICE's own base_fare/price_per_km, never read off the row
    // itself (booking_service_statuses has no such column).
    private function reportGuideServiceCost($service, $row): float
    {
        $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
        if ($isTransport) {
            $distance = (float) ($row->service_distance_km ?? 0);
            return (float) ($service->base_fare ?? 0) + (float) ($service->price_per_km ?? 0) * $distance;
        }
        if ($row->service_check_in && $row->service_check_out) {
            $nights = max(1, \Carbon\Carbon::parse($row->service_check_in)->diffInDays(\Carbon\Carbon::parse($row->service_check_out)));
            return (float) $service->price * $nights;
        }
        return (float) $service->price;
    }


    // ── Local Provider earnings (same table, under the guide table) ──
    // Mirrors ProviderApiController's own per-service cost formulas
    // (customServiceInfo() / computeServiceOnlyAmounts()) so a provider's
    // admin-reported earning can never disagree with what their own app
    // screen shows. The formulas are unchanged — only the data loading is
    // batched: service rows and services are loaded once for ALL bookings
    // instead of once per booking.
    //
    // $rows = that booking's BookingServiceStatus rows (all statuses),
    // $services = every needed Service keyed by id.
    private function reportCustomServiceInfo($rows, $services): array
    {
        $toDate = fn($v) => $v ? \Carbon\Carbon::parse($v)->toDateString() : null;

        $out = [];
        foreach ($rows as $row) {
            $s = $services->get($row->service_id);
            if (!$s) continue;

            $isTransport = $s->base_fare !== null || $s->price_per_km !== null;
            $isAcc       = (int) $s->category_id === 23;
            $checkIn     = $toDate($row->service_check_in);
            $checkOut    = $toDate($row->service_check_out);
            $nights      = ($isAcc && $checkIn && $checkOut)
                ? max(1, \Carbon\Carbon::parse($checkIn)->diffInDays(\Carbon\Carbon::parse($checkOut)))
                : null;
            $distanceKm  = $row->service_distance_km !== null ? (float) $row->service_distance_km : 0.0;

            $amount = $isTransport
                ? ($s->computeTransportFare($distanceKm) ?? 0)
                : ($isAcc ? (float) ($s->price ?? 0) * ($nights ?? 1) : (float) ($s->price ?? 0));

            $out[$s->id] = ['amount' => round((float) $amount, 2), 'provider_id' => $s->provider_id];
        }
        return $out;
    }

    // $b is a plain stdClass row (DB::table), so `services` arrives as JSON text.
    private function reportServiceOnlyAmounts($b, $services)
    {
        $serviceIds = is_string($b->services) ? (json_decode($b->services, true) ?? []) : ($b->services ?? []);
        $svc = $services->only($serviceIds)->values();

        $nights = 1;
        if ($b->end_date) {
            $nights = max(1, \Carbon\Carbon::parse($b->booking_date)->diffInDays(\Carbon\Carbon::parse($b->end_date)));
        }

        $nonTransportTotal = $svc
            ->filter(fn($s) => $s->base_fare === null && $s->price_per_km === null)
            ->sum(function ($s) use ($nights) {
                $isAccommodation = (int) $s->category_id === 23;
                return $isAccommodation ? (float) ($s->price ?? 0) * $nights : (float) ($s->price ?? 0);
            });

        return $svc->map(function ($s) use ($nonTransportTotal, $nights, $b) {
            $isTransport = $s->base_fare !== null || $s->price_per_km !== null;
            $isAccommodation = (int) $s->category_id === 23;

            if ($isTransport) {
                $amount = (float) $b->total_price - $nonTransportTotal;
            } elseif ($isAccommodation) {
                $amount = (float) ($s->price ?? 0) * $nights;
            } else {
                $amount = (float) ($s->price ?? 0);
            }

            return ['id' => $s->id, 'amount' => round($amount, 2), 'provider_id' => $s->provider_id];
        })->keyBy('id');
    }

    // Every local provider's own earning within the period — same period
    // filtering convention as the guide table above (completed + booking_date).
    private function computeProviderEarnings(int $month, int $year): \Illuminate\Support\Collection
    {
        $key = "p:{$month}:{$year}";
        if (isset($this->earnMemo[$key])) return $this->earnMemo[$key];

        $bookings = $this->period(
            DB::table('tour_guide_bookings')
                ->where('status', 'completed')
                ->whereIn('booking_type', ['custom', 'service_only']),
            'booking_date', $month, $year
        )->get(['id', 'booking_type', 'booking_date', 'end_date', 'total_price', 'services']);

        if ($bookings->isEmpty()) {
            return $this->earnMemo[$key] = collect();
        }

        // One query for every booking's service rows, one for every service.
        $rowsByBooking = \App\Models\BookingServiceStatus::whereIn('booking_id', $bookings->pluck('id')->all())
            ->get()->groupBy('booking_id');

        $needed = $rowsByBooking->flatten(1)->pluck('service_id')->all();
        foreach ($bookings as $b) {
            if ($b->booking_type !== 'service_only') continue;
            $ids = is_string($b->services) ? (json_decode($b->services, true) ?? []) : ($b->services ?? []);
            foreach ((array) $ids as $id) $needed[] = $id;
        }
        $needed = array_values(array_unique(array_filter($needed, fn($v) => is_scalar($v))));
        $services = $needed
            ? \App\Models\Service::whereIn('id', $needed)->get()->keyBy('id')
            : collect();

        $byProvider = [];

        foreach ($bookings as $b) {
            $allRows = $rowsByBooking->get($b->id) ?? collect();
            $rows = $allRows->filter(fn($r) => in_array($r->status, ['approved', 'completed']));
            if ($rows->isEmpty()) continue;

            $amountsById = $b->booking_type === 'custom'
                ? $this->reportCustomServiceInfo($allRows, $services)
                : $this->reportServiceOnlyAmounts($b, $services);

            foreach ($rows as $row) {
                $info = $amountsById[$row->service_id] ?? null;
                if (!$info || ($info['amount'] ?? 0) <= 0 || !($info['provider_id'] ?? null)) continue;

                $providerId = $info['provider_id'];
                $byProvider[$providerId] ??= ['services_completed' => 0, 'earning_total' => 0.0];
                $byProvider[$providerId]['services_completed']++;
                $byProvider[$providerId]['earning_total'] += $info['amount'];
            }
        }

        if (empty($byProvider)) {
            return $this->earnMemo[$key] = collect();
        }

        $providerIds = array_keys($byProvider);
        $profiles = DB::table('profiles')->whereIn('id', $providerIds)->get(['id', 'full_name', 'phone'])->keyBy('id');

        // All providers' average service ratings: two grouped queries
        // instead of two per provider.
        $svcByProvider = \App\Models\Service::whereIn('provider_id', $providerIds)->get(['id', 'provider_id'])->groupBy('provider_id');
        $allSvcIds = $svcByProvider->flatten(1)->pluck('id')->all();
        $ratingAgg = $allSvcIds
            ? \App\Models\ServiceRating::whereIn('service_id', $allSvcIds)
                ->selectRaw('service_id, SUM(rating) as s, COUNT(*) as c')->groupBy('service_id')->get()->keyBy('service_id')
            : collect();

        return $this->earnMemo[$key] = collect($byProvider)->map(function ($data, $providerId) use ($profiles, $svcByProvider, $ratingAgg) {
            $p = $profiles->get($providerId);
            $sum = 0.0; $cnt = 0;
            foreach (($svcByProvider->get($providerId) ?? collect()) as $svc) {
                if ($agg = $ratingAgg->get($svc->id)) { $sum += (float) $agg->s; $cnt += (int) $agg->c; }
            }
            return (object) [
                'id'                  => $providerId,
                'full_name'           => $p->full_name ?? 'Unknown Provider',
                'phone'               => $p->phone ?? null,
                'services_completed'  => $data['services_completed'],
                'earning_total'       => round($data['earning_total'], 2),
                'avg_rating'          => $cnt > 0 ? $sum / $cnt : 0,
            ];
        })->sortByDesc('earning_total')->values();
    }

    // ── Shared per-type data builders ───────────────────────────
    // Used by BOTH the on-screen report and the exports, so the two can
    // never disagree — and each is written to hit the database as few
    // times as possible.

    // visit_history joined to its attraction, with period + barangay applied.
    private function visitBase(int $month, int $year, int $barangayId)
    {
        $q = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id');
        $this->period($q, 'visit_history.visited_at', $month, $year);
        if ($barangayId > 0) $q->where('tourist_attractions.barangay_id', $barangayId);
        return $q;
    }

    private function visitorsData(int $month, int $year, int $barangayId): array
    {
        $topSpots = $this->visitBase($month, $year, $barangayId)
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->selectRaw('tourist_attractions.name, barangays.name as barangay, COUNT(*) as total_visits')
            ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name')
            ->orderByDesc('total_visits')
            ->limit(10)->get();

        // Total + unique visitors in ONE query (was two).
        $t = $this->visitBase($month, $year, $barangayId)
            ->selectRaw('COUNT(*) as total_visits, COUNT(DISTINCT visit_history.tourist_id) as unique_visitors')
            ->first();

        return [
            'topSpots'       => $topSpots,
            'totalVisits'    => (int) ($t->total_visits ?? 0),
            'uniqueVisitors' => (int) ($t->unique_visitors ?? 0),
        ];
    }

    private function spotsData(int $month, int $year, int $barangayId, bool $withReviews): array
    {
        // Visits and reviews are counted in their own grouped sub-queries
        // and joined once per spot. The old query joined both tables
        // directly (visits × reviews rows per spot) and then needed
        // COUNT(DISTINCT) to undo the duplication.
        $visitsSub = $this->period(DB::table('visit_history'), 'visited_at', $month, $year)
            ->selectRaw('tourist_spot_id, COUNT(*) as month_visits')
            ->groupBy('tourist_spot_id');

        $q = DB::table('tourist_attractions')
            ->leftJoinSub($visitsSub, 'v', 'v.tourist_spot_id', '=', 'tourist_attractions.id');

        if ($withReviews) {
            $reviewsSub = DB::table('reviews')
                ->where('is_archived', false)->where('is_visible', true)
                ->selectRaw('tourist_spot_id, COUNT(*) as total_reviews')
                ->groupBy('tourist_spot_id');
            $q->leftJoinSub($reviewsSub, 'r', 'r.tourist_spot_id', '=', 'tourist_attractions.id');
        }

        $select = 'tourist_attractions.id, tourist_attractions.name, barangays.name as barangay, tourist_attractions.average_rating, tourist_attractions.entrance_fee, categories.name as category, COALESCE(v.month_visits, 0) as month_visits'
            . ($withReviews ? ', COALESCE(r.total_reviews, 0) as total_reviews' : '');

        $spots = $q
            ->leftJoin('categories', 'tourist_attractions.category_id', '=', 'categories.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->where('tourist_attractions.status', 'approved')
            ->where('tourist_attractions.is_active', true)
            ->whereNull('tourist_attractions.deleted_at')
            ->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))
            ->selectRaw($select)
            ->orderByDesc('month_visits')
            ->orderBy('tourist_attractions.name')
            ->get();

        return compact('spots');
    }

    private function demographicsData(int $month, int $year, int $barangayId): array
    {
        $bySex = $this->visitBase($month, $year, $barangayId)
            ->whereNotNull('visit_history.sex')
            ->selectRaw('visit_history.sex as sex, COUNT(*) as total')
            ->groupBy('visit_history.sex')->get();

        // ONE grouped query on origin feeds both the Top-10 list and the
        // Local / Non-Local split (was two separate scans of visit_history).
        $origins = $this->visitBase($month, $year, $barangayId)
            ->whereNotNull('visit_history.origin')
            ->selectRaw('visit_history.origin as origin, COUNT(*) as total')
            ->groupBy('visit_history.origin')
            ->orderByDesc('total')->get();

        $byOrigin = $origins->take(10)->values();

        $local = 0; $nonLocal = 0;
        foreach ($origins as $o) {
            if (mb_stripos((string) $o->origin, 'opol') !== false) $local += (int) $o->total;
            else $nonLocal += (int) $o->total;
        }
        $localVsNonLocal = collect();
        if ($local > 0)    $localVsNonLocal->push((object) ['type' => 'Local',     'total' => $local]);
        if ($nonLocal > 0) $localVsNonLocal->push((object) ['type' => 'Non-Local', 'total' => $nonLocal]);

        $totalTourists = Cache::remember('reports:total_tourists', 300, fn() => User::where('role', 'tourist')->count());

        return compact('bySex', 'byOrigin', 'localVsNonLocal', 'totalTourists');
    }

    // $paginate = true → the on-screen paginated list; false → every row (exports).
    private function bookingsData(int $month, int $year, bool $paginate): array
    {
        $list = $this->period(
            DB::table('tour_guide_bookings')
                ->join('profiles as guides', 'tour_guide_bookings.tour_guide_id', '=', 'guides.id')
                ->join('profiles as tourists', 'tour_guide_bookings.tourist_id', '=', 'tourists.id')
                ->leftJoin('packages', 'tour_guide_bookings.package_id', '=', 'packages.id'),
            'tour_guide_bookings.booking_date', $month, $year
        )
            // Only the columns the report actually shows (was tour_guide_bookings.*).
            ->selectRaw("tour_guide_bookings.id, tour_guide_bookings.booking_date, tour_guide_bookings.total_price, tour_guide_bookings.status, tour_guide_bookings.booking_type, guides.full_name as guide_name, tourists.full_name as tourist_name, COALESCE(packages.name, CASE tour_guide_bookings.booking_type WHEN 'custom' THEN 'Custom Tour' WHEN 'service_only' THEN 'Service Only' ELSE 'N/A' END) as package_name, packages.price as package_price")
            ->orderByDesc('tour_guide_bookings.booking_date')
            ->orderByDesc('tour_guide_bookings.id');

        $bookings = $paginate
            ? $list->paginate(20, ['*'], 'bookings_page')->withQueryString()
            : $list->get();

        // Status breakdown — also gives total bookings and completed
        // revenue for free (was 2 extra queries).
        $byStatus = $this->period(DB::table('tour_guide_bookings'), 'booking_date', $month, $year)
            ->selectRaw('status, COUNT(*) as total, SUM(total_price) as revenue')
            ->groupBy('status')->get();

        $totalBookings = (int) $byStatus->sum('total');
        $totalRevenue  = (float) ($byStatus->firstWhere('status', 'completed')->revenue ?? 0);

        $topGuides = $this->period(
            DB::table('tour_guide_bookings')
                ->join('profiles', 'tour_guide_bookings.tour_guide_id', '=', 'profiles.id')
                ->where('tour_guide_bookings.status', 'completed'),
            'tour_guide_bookings.booking_date', $month, $year
        )
            ->selectRaw('profiles.full_name, COUNT(*) as total_bookings, SUM(tour_guide_bookings.total_price) as total_earnings')
            ->groupBy('profiles.id', 'profiles.full_name')
            ->orderByDesc('total_bookings')->limit(5)->get();

        return compact('bookings', 'byStatus', 'topGuides', 'totalRevenue', 'totalBookings');
    }

    private function salaryData(int $month, int $year): array
    {
        // Same 20%-package / custom-itinerary formula the guide's own app
        // screen uses — see computeGuideSalaryEarnings().
        $guideEarnings = $this->computeGuideSalaryEarnings($month, $year);
        $providerEarnings = $this->computeProviderEarnings($month, $year);

        $totalGuides          = $guideEarnings->count();
        $totalEarnings        = $guideEarnings->sum('total_earnings');
        $totalTours           = $guideEarnings->sum('tours_completed');
        $totalProviders       = $providerEarnings->count();
        $totalProviderEarning = $providerEarnings->sum('earning_total');
        $totalServices        = $providerEarnings->sum('services_completed');

        return compact('guideEarnings', 'totalGuides', 'totalEarnings', 'totalTours', 'providerEarnings', 'totalProviders', 'totalProviderEarning', 'totalServices');
    }

    // Fetches everything a single report type's on-screen content needs.
    // $month === 0 means "Whole Year", $year === 0 means "All Time".
    private function getReportTypeData(string $type, int $month, int $year, int $barangayId = 0): array
    {
        switch ($type) {
            case 'visitors':     return $this->visitorsData($month, $year, $barangayId);
            case 'spots':        return $this->spotsData($month, $year, $barangayId, true);
            case 'demographics': return $this->demographicsData($month, $year, $barangayId);
            case 'bookings':     return $this->bookingsData($month, $year, true);
            case 'salary':       return $this->salaryData($month, $year);
            default:             return [];
        }
    }

    // Per-type export data (unpaginated) — built from the same shared
    // builders as the on-screen report.
    private function getExportDataForType(string $type, int $month, int $year, int $barangayId = 0): array
    {
        switch ($type) {
            case 'visitors':
                $d = $this->visitorsData($month, $year, $barangayId);
                return [
                    'pdfData' => $d + compact('month', 'year') + ['type' => 'visitors'],
                    'excelHeadings' => ['Spot Name', 'Barangay', 'Total Visits'],
                    'excelRows' => $d['topSpots']->map(fn($s) => [$s->name, $s->barangay ?? 'N/A', $s->total_visits])->toArray(),
                    'sheetTitle' => 'Visitor Report',
                ];

            case 'spots':
                $d = $this->spotsData($month, $year, $barangayId, false);
                return [
                    'pdfData' => $d + compact('month', 'year') + ['type' => 'spots'],
                    'excelHeadings' => ['Spot Name', 'Barangay', 'Category', 'This Period', 'Rating'],
                    'excelRows' => $d['spots']->map(fn($s) => [$s->name, $s->barangay ?? 'N/A', $s->category, $s->month_visits, $s->average_rating])->toArray(),
                    'sheetTitle' => 'Spot Performance',
                ];

            case 'demographics':
                $d = $this->demographicsData($month, $year, $barangayId);
                return [
                    'pdfData' => $d + compact('month', 'year') + ['type' => 'demographics'],
                    'excelHeadings' => ['Origin', 'Total Visitors'],
                    'excelRows' => $d['byOrigin']->map(fn($o) => [$o->origin, $o->total])->toArray(),
                    'sheetTitle' => 'Demographics',
                ];

            case 'bookings':
                $d = $this->bookingsData($month, $year, false);
                return [
                    'pdfData' => $d + compact('month', 'year') + ['type' => 'bookings'],
                    'excelHeadings' => ['Date', 'Tourist', 'Tour Guide', 'Package', 'Amount', 'Status'],
                    'excelRows' => $d['bookings']->map(fn($b) => [Carbon::parse($b->booking_date)->format('M d, Y'), $b->tourist_name, $b->guide_name, $b->package_name, '₱' . number_format($b->total_price, 2), ucfirst($b->status)])->toArray(),
                    'sheetTitle' => 'Bookings',
                ];

            case 'salary':
                $d = $this->salaryData($month, $year);
                $guideEarnings    = $d['guideEarnings'];
                $providerEarnings = $d['providerEarnings'];

                // Excel: guides first, a blank separator row, then local
                // providers — one sheet, two stacked tables.
                $excelRows = $guideEarnings->map(fn($g) => [
                    $g->full_name, $g->phone ?? 'N/A', $g->tours_completed,
                    '₱' . number_format($g->salary, 2), '₱' . number_format($g->earning, 2),
                    '₱' . number_format($g->total_earnings, 2), number_format($g->avg_rating, 1),
                ])->toArray();
                $excelRows[] = ['', '', '', '', '', '', ''];
                $excelRows[] = ['LOCAL PROVIDERS', '', '', '', '', '', ''];
                $excelRows[] = ['Provider', 'Phone', 'Services Completed', '', '', 'Total Earning', 'Rating'];
                foreach ($providerEarnings as $pr) {
                    $excelRows[] = [
                        $pr->full_name, $pr->phone ?? 'N/A', $pr->services_completed, '', '',
                        '₱' . number_format($pr->earning_total, 2), number_format($pr->avg_rating, 1),
                    ];
                }

                return [
                    'pdfData' => $d + compact('month', 'year') + ['type' => 'salary'],
                    'excelHeadings' => ['Tour Guide', 'Phone', 'Tours/Services Completed', 'Salary (Packages)', 'Earning (Custom)', 'Total Salary/Earnings', 'Rating'],
                    'excelRows' => $excelRows,
                    'sheetTitle' => 'Salary/Earnings',
                ];

            default:
                return ['pdfData' => [], 'excelHeadings' => [], 'excelRows' => [], 'sheetTitle' => $type];
        }
    }

    // ── Visitor Report ────────────────────────────────────────
    public function visitors(Request $request)
    {
        $month = $request->month ?? now()->month;
        $year  = $request->year  ?? now()->year;

        $dailyVisits = DB::table('visit_history')
            ->whereMonth('visited_at', $month)
            ->whereYear('visited_at', $year)
            ->selectRaw('DATE(visited_at) as date, COUNT(*) as total')
            ->groupBy('date')->orderBy('date')->get();

        // ✅ MySQL fix
        $monthlyVisits = DB::table('visit_history')
            ->whereYear('visited_at', $year)
            ->selectRaw('MONTH(visited_at) as month, COUNT(*) as total')
            ->groupBy('month')->orderBy('month')->get();

        $topSpots = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->whereMonth('visit_history.visited_at', $month)
            ->whereYear('visit_history.visited_at', $year)
            ->selectRaw('tourist_attractions.name, barangays.name as barangay, COUNT(*) as total_visits')
            ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name')
            ->orderByDesc('total_visits')
            ->limit(10)->get();

        $totalVisits    = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->count();
        $uniqueVisitors = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->distinct('tourist_id')->count('tourist_id');

        return view('admin.reports.visitors', compact('dailyVisits', 'monthlyVisits', 'topSpots', 'totalVisits', 'uniqueVisitors', 'month', 'year'));
    }

    public function exportVisitors(Request $request)
    {
        $month  = $request->month ?? now()->month;
        $year   = $request->year  ?? now()->year;
        $format = $request->format ?? 'pdf';
        $mode   = $request->get('mode', 'download');
        $title  = $request->name ?? 'Visitor Report ' . Carbon::create($year, $month)->format('F Y');

        $topSpots = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->whereMonth('visit_history.visited_at', $month)
            ->whereYear('visit_history.visited_at', $year)
            ->selectRaw('tourist_attractions.name, barangays.name as barangay, COUNT(*) as total_visits')
            ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name')
            ->orderByDesc('total_visits')
            ->limit(10)->get();

        // ✅ MySQL fix
        $monthlyVisits  = DB::table('visit_history')
            ->whereYear('visited_at', $year)
            ->selectRaw('MONTH(visited_at) as month, COUNT(*) as total')
            ->groupBy('month')->orderBy('month')->get();

        $totalVisits    = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->count();
        $uniqueVisitors = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->distinct('tourist_id')->count('tourist_id');

        return $this->generateAndExport(
            request: $request, type: 'visitors', title: $title, format: $format, mode: $mode,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.report',
            pdfData: compact('topSpots', 'monthlyVisits', 'totalVisits', 'uniqueVisitors', 'month', 'year', 'title') + ['type' => 'visitors'],
            excelSheetTitle: 'Visitor Report',
            excelHeadings: ['Spot Name', 'Barangay', 'Total Visits'],
            excelRows: $topSpots->map(fn($s) => [$s->name, $s->barangay ?? 'N/A', $s->total_visits])->toArray(),
        );
    }

    // ── Spot Performance ──────────────────────────────────────
    public function spots(Request $request)
    {
        $month = $request->month ?? now()->month;
        $year  = $request->year  ?? now()->year;

        $spots = DB::table('tourist_attractions')
            ->leftJoin('visit_history', function ($join) use ($month, $year) {
                $join->on('tourist_attractions.id', '=', 'visit_history.tourist_spot_id')
                    ->whereMonth('visit_history.visited_at', $month)
                    ->whereYear('visit_history.visited_at', $year);
            })
            ->leftJoin('reviews', function ($join) {
                $join->on('tourist_attractions.id', '=', 'reviews.tourist_spot_id')
                    ->where('reviews.is_archived', false)
                    ->where('reviews.is_visible', true);
            })
            ->leftJoin('categories', 'tourist_attractions.category_id', '=', 'categories.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->where('tourist_attractions.status', 'approved')
            ->where('tourist_attractions.is_active', true)
            ->whereNull('tourist_attractions.deleted_at')
            ->selectRaw('tourist_attractions.id, tourist_attractions.name, barangays.name as barangay, tourist_attractions.total_visits, tourist_attractions.average_rating, tourist_attractions.entrance_fee, categories.name as category, COUNT(DISTINCT visit_history.id) as month_visits, COUNT(DISTINCT reviews.id) as total_reviews')
            ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name', 'tourist_attractions.total_visits', 'tourist_attractions.average_rating', 'tourist_attractions.entrance_fee', 'categories.name')
            ->orderByDesc('month_visits')->get();

        $byBarangay = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->whereMonth('visit_history.visited_at', $month)
            ->whereYear('visit_history.visited_at', $year)
            ->selectRaw('barangays.name as barangay, COUNT(*) as total')
            ->groupBy('barangays.name')
            ->orderByDesc('total')->get();

        $byCategory = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->join('categories', 'tourist_attractions.category_id', '=', 'categories.id')->whereMonth('visit_history.visited_at', $month)->whereYear('visit_history.visited_at', $year)->selectRaw('categories.name as category, COUNT(*) as total')->groupBy('categories.name')->orderByDesc('total')->get();

        return view('admin.reports.spots', compact('spots', 'byBarangay', 'byCategory', 'month', 'year'));
    }

    public function exportSpots(Request $request)
    {
        $month  = $request->month ?? now()->month;
        $year   = $request->year  ?? now()->year;
        $format = $request->format ?? 'pdf';
        $mode   = $request->get('mode', 'download');
        $title  = $request->name ?? 'Spot Performance ' . Carbon::create($year, $month)->format('F Y');

        $spots = DB::table('tourist_attractions')
            ->leftJoin('visit_history', function ($join) use ($month, $year) {
                $join->on('tourist_attractions.id', '=', 'visit_history.tourist_spot_id')
                    ->whereMonth('visit_history.visited_at', $month)
                    ->whereYear('visit_history.visited_at', $year);
            })
            ->leftJoin('categories', 'tourist_attractions.category_id', '=', 'categories.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->where('tourist_attractions.status', 'approved')
            ->where('tourist_attractions.is_active', true)
            ->whereNull('tourist_attractions.deleted_at')
            ->selectRaw('tourist_attractions.name, barangays.name as barangay, categories.name as category, tourist_attractions.total_visits, tourist_attractions.average_rating, COUNT(DISTINCT visit_history.id) as month_visits')
            ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name', 'tourist_attractions.total_visits', 'tourist_attractions.average_rating', 'categories.name')
            ->orderByDesc('month_visits')->get();

        $byBarangay = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->whereMonth('visit_history.visited_at', $month)
            ->whereYear('visit_history.visited_at', $year)
            ->selectRaw('barangays.name as barangay, COUNT(*) as total')
            ->groupBy('barangays.name')
            ->orderByDesc('total')->get();

        $byCategory = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->join('categories', 'tourist_attractions.category_id', '=', 'categories.id')->whereMonth('visit_history.visited_at', $month)->whereYear('visit_history.visited_at', $year)->selectRaw('categories.name as category, COUNT(*) as total')->groupBy('categories.name')->orderByDesc('total')->get();

        return $this->generateAndExport(
            request: $request, type: 'spots', title: $title, format: $format, mode: $mode,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.report',
            pdfData: compact('spots', 'byBarangay', 'byCategory', 'month', 'year', 'title') + ['type' => 'spots'],
            excelSheetTitle: 'Spot Performance',
            excelHeadings: ['Spot Name', 'Barangay', 'Category', 'This Month', 'All Time', 'Rating'],
            excelRows: $spots->map(fn($s) => [$s->name, $s->barangay ?? 'N/A', $s->category, $s->month_visits, $s->total_visits, $s->average_rating])->toArray(),
        );
    }

    // ── Demographics ──────────────────────────────────────────
    public function demographics(Request $request)
    {
        $month = $request->month ?? now()->month;
        $year  = $request->year  ?? now()->year;

        $bySex           = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('sex')->selectRaw('sex, COUNT(*) as total')->groupBy('sex')->get();
        $byOrigin        = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('origin')->selectRaw('origin, COUNT(*) as total')->groupBy('origin')->orderByDesc('total')->limit(10)->get();
        $localVsNonLocal = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('origin')->selectRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END as type, COUNT(*) as total")->groupByRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END")->get();

        // ✅ MySQL fix
        $registrations = DB::table('profiles')
            ->where('role', 'tourist')
            ->whereYear('created_at', $year)
            ->selectRaw('MONTH(created_at) as month, COUNT(*) as total')
            ->groupBy('month')->orderBy('month')->get();

        $totalTourists = User::where('role', 'tourist')->count();

        return view('admin.reports.demographics', compact('bySex', 'byOrigin', 'localVsNonLocal', 'registrations', 'totalTourists', 'month', 'year'));
    }

    public function exportDemographics(Request $request)
    {
        $month  = $request->month ?? now()->month;
        $year   = $request->year  ?? now()->year;
        $format = $request->format ?? 'pdf';
        $mode   = $request->get('mode', 'download');
        $title  = $request->name ?? 'Demographics Report ' . Carbon::create($year, $month)->format('F Y');

        $bySex           = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('sex')->selectRaw('sex, COUNT(*) as total')->groupBy('sex')->get();
        $byOrigin        = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('origin')->selectRaw('origin, COUNT(*) as total')->groupBy('origin')->orderByDesc('total')->limit(10)->get();
        $localVsNonLocal = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('origin')->selectRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END as type, COUNT(*) as total")->groupByRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END")->get();
        $totalTourists   = User::where('role', 'tourist')->count();
        // FIX: was missing despite the PDF template requiring it for the
        // "Tourist Registrations" table.
        $registrations = DB::table('profiles')
            ->where('role', 'tourist')
            ->whereYear('created_at', $year)
            ->selectRaw('MONTH(created_at) as month, COUNT(*) as total')
            ->groupBy('month')->orderBy('month')->get();

        return $this->generateAndExport(
            request: $request, type: 'demographics', title: $title, format: $format, mode: $mode,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.report',
            pdfData: compact('bySex', 'byOrigin', 'localVsNonLocal', 'registrations', 'totalTourists', 'month', 'year', 'title') + ['type' => 'demographics'],
            excelSheetTitle: 'Demographics',
            excelHeadings: ['Origin', 'Total Visitors'],
            excelRows: $byOrigin->map(fn($o) => [$o->origin, $o->total])->toArray(),
        );
    }

    // ── Bookings ──────────────────────────────────────────────
    public function bookings(Request $request)
    {
        $month = $request->month ?? now()->month;
        $year  = $request->year  ?? now()->year;

        $bookings      = DB::table('tour_guide_bookings')->join('profiles as guides', 'tour_guide_bookings.tour_guide_id', '=', 'guides.id')->join('profiles as tourists', 'tour_guide_bookings.tourist_id', '=', 'tourists.id')->leftJoin('packages', 'tour_guide_bookings.package_id', '=', 'packages.id')->whereMonth('tour_guide_bookings.booking_date', $month)->whereYear('tour_guide_bookings.booking_date', $year)->selectRaw("tour_guide_bookings.*, guides.full_name as guide_name, tourists.full_name as tourist_name, COALESCE(packages.name, CASE tour_guide_bookings.booking_type WHEN 'custom' THEN 'Custom Tour' WHEN 'service_only' THEN 'Service Only' ELSE 'N/A' END) as package_name, packages.price as package_price")->orderByDesc('tour_guide_bookings.booking_date')->paginate(20);
        $byStatus      = DB::table('tour_guide_bookings')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->selectRaw('status, COUNT(*) as total, SUM(total_price) as revenue')->groupBy('status')->get();
        $topGuides     = DB::table('tour_guide_bookings')->join('profiles', 'tour_guide_bookings.tour_guide_id', '=', 'profiles.id')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->where('tour_guide_bookings.status', 'completed')->selectRaw('profiles.full_name, COUNT(*) as total_bookings, SUM(total_price) as total_earnings')->groupBy('profiles.id', 'profiles.full_name')->orderByDesc('total_bookings')->limit(5)->get();
        $totalRevenue  = DB::table('tour_guide_bookings')->where('status', 'completed')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->sum('total_price');
        $totalBookings = DB::table('tour_guide_bookings')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->count();

        return view('admin.reports.bookings', compact('bookings', 'byStatus', 'topGuides', 'totalRevenue', 'totalBookings', 'month', 'year'));
    }

    public function exportBookings(Request $request)
    {
        $month  = $request->month ?? now()->month;
        $year   = $request->year  ?? now()->year;
        $format = $request->format ?? 'pdf';
        $mode   = $request->get('mode', 'download');
        $title  = $request->name ?? 'Bookings Report ' . Carbon::create($year, $month)->format('F Y');

        $bookings      = DB::table('tour_guide_bookings')->join('profiles as guides', 'tour_guide_bookings.tour_guide_id', '=', 'guides.id')->join('profiles as tourists', 'tour_guide_bookings.tourist_id', '=', 'tourists.id')->leftJoin('packages', 'tour_guide_bookings.package_id', '=', 'packages.id')->whereMonth('tour_guide_bookings.booking_date', $month)->whereYear('tour_guide_bookings.booking_date', $year)->selectRaw("tour_guide_bookings.*, guides.full_name as guide_name, tourists.full_name as tourist_name, COALESCE(packages.name, CASE tour_guide_bookings.booking_type WHEN 'custom' THEN 'Custom Tour' WHEN 'service_only' THEN 'Service Only' ELSE 'N/A' END) as package_name")->orderByDesc('tour_guide_bookings.booking_date')->get();
        $byStatus      = DB::table('tour_guide_bookings')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->selectRaw('status, COUNT(*) as total, SUM(total_price) as revenue')->groupBy('status')->get();
        $topGuides     = DB::table('tour_guide_bookings')->join('profiles', 'tour_guide_bookings.tour_guide_id', '=', 'profiles.id')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->where('tour_guide_bookings.status', 'completed')->selectRaw('profiles.full_name, COUNT(*) as total_bookings, SUM(total_price) as total_earnings')->groupBy('profiles.id', 'profiles.full_name')->orderByDesc('total_bookings')->limit(5)->get();
        $totalRevenue  = DB::table('tour_guide_bookings')->where('status', 'completed')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->sum('total_price');
        $totalBookings = $bookings->count();

        return $this->generateAndExport(
            request: $request, type: 'bookings', title: $title, format: $format, mode: $mode,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.report',
            pdfData: compact('bookings', 'byStatus', 'topGuides', 'totalRevenue', 'totalBookings', 'month', 'year', 'title') + ['type' => 'bookings'],
            excelSheetTitle: 'Bookings',
            excelHeadings: ['Date', 'Tourist', 'Tour Guide', 'Package', 'Amount', 'Status'],
            excelRows: $bookings->map(fn($b) => [Carbon::parse($b->booking_date)->format('M d, Y'), $b->tourist_name, $b->guide_name, $b->package_name, '₱' . number_format($b->total_price, 2), ucfirst($b->status)])->toArray(),
        );
    }

    // ── Salary ────────────────────────────────────────────────
    // ── Saved Reports ─────────────────────────────────────────
    public function savedReports(Request $request)
    {
        $query = GeneratedReport::with('generator')->orderByDesc('created_at');

        if ($request->search) { $query->where('title', 'like', '%' . $request->search . '%'); }
        if ($request->type)   { $query->where('type', $request->type); }
        if ($request->format) { $query->where('format', $request->format); }
        if ($request->month)  { $query->whereRaw("JSON_EXTRACT(filters, '$.month') = ?", [$request->month]); }
        if ($request->year)   { $query->whereRaw("JSON_EXTRACT(filters, '$.year') = ?", [$request->year]); }

        $reports = $query->paginate(20);
        return view('admin.reports.saved', compact('reports'));
    }

    public function deleteReport($id)
    {
        $report = GeneratedReport::findOrFail($id);

        if ($report->file_url) {
            // Derive the relative storage path back out of the full
            // public URL (e.g. ".../storage/reports/x.pdf" -> "reports/x.pdf")
            // so the actual file gets removed from disk, not just the
            // database record.
            $publicPrefix = Storage::disk('public')->url('');
            $relativePath = str_replace($publicPrefix, '', $report->file_url);
            Storage::disk('public')->delete($relativePath);
        }

        $report->delete();
        return back()->with('success', 'Report deleted.');
    }

    // Forces an actual download rather than linking directly to the raw
    // public storage URL — browsers (especially for PDFs) frequently
    // ignore the HTML `download` attribute and just open the file inline
    // in a new tab instead. Storage::download() sets a real
    // Content-Disposition: attachment header server-side, which reliably
    // forces a download regardless of file type or browser quirks.
    public function downloadSaved($id)
    {
        $report = GeneratedReport::findOrFail($id);
        abort_if(!$report->file_url, 404);

        $publicPrefix = Storage::disk('public')->url('');
        $relativePath = str_replace($publicPrefix, '', $report->file_url);
        abort_if(!Storage::disk('public')->exists($relativePath), 404);

        return Storage::disk('public')->download($relativePath, $report->file_name);
    }

    // Previews a saved Excel file as an HTML table — reusing the same
    // excel-preview view built for the export flow. Unlike that flow, the
    // raw rows aren't available anymore here (the file's already been
    // generated and saved), so this actually reads the real .xlsx content
    // back off disk via Laravel Excel's toArray().
    public function previewSavedExcel($id)
    {
        $report = GeneratedReport::findOrFail($id);
        abort_if(!$report->file_url || $report->format !== 'excel', 404);

        $publicPrefix = Storage::disk('public')->url('');
        $relativePath = str_replace($publicPrefix, '', $report->file_url);
        abort_if(!Storage::disk('public')->exists($relativePath), 404);

        $fullPath = Storage::disk('public')->path($relativePath);
        $sheets   = Excel::toArray(null, $fullPath);
        $allRows  = $sheets[0] ?? [];

        // Combined reports are saved as ONE sheet with multiple stacked
        // sections (title row, headings row, data rows, blank gap,
        // repeat) — not a single flat table. Reading it back the old way
        // (row 1 = headings, everything else = data) mangled this
        // entirely, showing section titles as if they were data rows.
        if ($report->type === 'combined') {
            $sections = $this->parseStackedExcelSections($allRows);
            return view('admin.reports.pdf.excel-preview-saved-combined', [
                'title'    => $report->title,
                'sections' => $sections,
            ]);
        }

        $headings = $allRows[0] ?? [];
        $dataRows = array_slice($allRows, 1);

        return view('admin.reports.pdf.excel-preview', [
            'title'    => $report->title,
            'headings' => $headings,
            'rows'     => $dataRows,
        ]);
    }

    // Detects each stacked section within a combined Excel's single sheet:
    // a title row (only the first cell filled), immediately followed by a
    // headings row (multiple cells filled), then data rows, until a blank
    // row signals the gap before the next section.
    private function parseStackedExcelSections(array $rows): array
    {
        $sections = [];
        $i = 0;
        $count = count($rows);

        $isBlankRow = fn($row) => collect($row)->filter(fn($v) => $v !== null && $v !== '')->isEmpty();

        while ($i < $count) {
            if ($isBlankRow($rows[$i])) { $i++; continue; }

            $title = $rows[$i][0] ?? 'Section';
            $i++;
            if ($i >= $count) break;

            $headings = array_values(array_filter($rows[$i], fn($v) => $v !== null && $v !== ''));
            $i++;

            $dataRows = [];
            while ($i < $count && !$isBlankRow($rows[$i])) {
                $dataRows[] = array_slice($rows[$i], 0, count($headings));
                $i++;
            }

            $sections[] = ['title' => $title, 'headings' => $headings, 'rows' => $dataRows];
        }

        return $sections;
    }

    // ── Combined Export (multiple types → one file) ────────────
    // Reverts from per-section export buttons to a single general
    // Export/Save button that operates on whatever types are currently
    // displayed/filtered on the index — producing ONE combined PDF (each
    // selected type as its own section, one after another) or ONE Excel
    // workbook (one sheet per type), instead of forcing a separate action
    // per report type.
    public function exportCombined(Request $request)
    {
        $allTypes = ['visitors', 'spots', 'demographics', 'bookings', 'salary'];
        $types = $request->get('types', []);
        if (!is_array($types)) $types = [$types];
        $types = array_values(array_intersect($types, $allTypes));
        if (empty($types)) $types = $allTypes;

        $month      = (int) $request->get('month', now()->month);
        $year       = (int) $request->get('year', now()->year);
        $barangayId = (int) $request->get('barangay', 0);
        $format     = $request->get('format', 'pdf');
        $mode       = $request->get('mode', 'download');

        // Same reasoning as index() — Bookings/Salary can't be
        // meaningfully filtered by barangay, so exclude them from the
        // export entirely whenever a specific barangay is selected.
        if ($barangayId > 0) {
            $types = array_values(array_diff($types, ['bookings', 'salary']));
        }

        // FIX: Carbon::create($year, 0) (month=0, i.e. "Whole Year") rolls
        // over into December of the previous year instead of throwing —
        // silently producing a wrong default title. Build the fallback
        // title the same way the rest of the app now displays periods.
        $defaultPeriod = $year == 0 ? 'All Time' : ($month > 0 ? Carbon::create($year, $month)->format('F Y') : 'Whole Year ' . $year);
        $title = $request->get('name') ?: 'Combined Report ' . $defaultPeriod;

        // One data-set per selected type, in a fixed, predictable order.
        $sections = [];
        foreach ($allTypes as $t) {
            if (in_array($t, $types)) {
                $sections[$t] = $this->getExportDataForType($t, $month, $year, $barangayId);
            }
        }

        set_time_limit(120);
        @ini_set('memory_limit', '512M');

        $safeFileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $title);

        if ($format === 'excel') {
            return $this->generateCombinedExcel($request, $title, $safeFileName, $sections, $mode, $types, $month, $year);
        }

        return $this->generateCombinedPdf($request, $title, $safeFileName, $sections, $mode, $types, $month, $year);
    }

    private function generateCombinedPdf(Request $request, string $title, string $safeFileName, array $sections, string $mode, array $types, int $month, int $year)
    {
        $typeMeta = [
            'visitors'     => ['icon' => 'bi-people',         'label' => 'Visitors',     'color' => '#1a56db'],
            'spots'        => ['icon' => 'bi-geo-alt',        'label' => 'Attractions',  'color' => '#057a55'],
            'demographics' => ['icon' => 'bi-bar-chart',      'label' => 'Demographics', 'color' => '#0e9f6e'],
            'bookings'     => ['icon' => 'bi-calendar-check', 'label' => 'Bookings',     'color' => '#d97706'],
            'salary'       => ['icon' => 'bi-cash-stack',     'label' => 'Salary/Earnings', 'color' => '#dc2626'],
        ];

        $pdf = Pdf::loadView('admin.reports.pdf.combined-report', [
            'title'     => $title,
            'types'     => $types,
            'sections'  => $sections,
            'typeMeta'  => $typeMeta,
            'month'     => $month,
            'year'      => $year,
        ])->setPaper('a4', 'portrait');

        $content  = $pdf->output();
        $mimeType = 'application/pdf';
        $fileName = $title . '.pdf';

        if ($mode === 'preview') {
            return response($content, 200, [
                'Content-Type'        => $mimeType,
                'Content-Disposition' => 'inline; filename="' . $fileName . '"',
            ]);
        }

        if ($mode === 'save' || $mode === 'both') {
            $relativePath = 'reports/' . $safeFileName . '.pdf';
            Storage::disk('public')->put($relativePath, $content);
            $fileUrl = Storage::disk('public')->url($relativePath);

            GeneratedReport::create([
                'id'           => Str::uuid(),
                'title'        => $title,
                'type'         => 'combined',
                'format'       => 'pdf',
                'filters'      => ['types' => $types, 'month' => $month, 'year' => $year],
                'file_name'    => $fileName,
                'file_url'     => $fileUrl,
                'file_size'    => strlen($content),
                'generated_by' => auth()->id(),
            ]);
        }

        if ($mode === 'save') {
            $message = "\"{$title}\" has been saved. You can download it anytime from Saved Reports.";
            if ($request->ajax()) {
                return response()->json(['success' => true, 'message' => $message]);
            }
            return redirect()->back()->with('success', $message);
        }

        return response($content, 200, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    private function generateCombinedExcel(Request $request, string $title, string $safeFileName, array $sections, string $mode, array $types, int $month, int $year)
    {
        $typeLabels = ['visitors' => 'Visitors', 'spots' => 'Attractions', 'demographics' => 'Demographics', 'bookings' => 'Bookings', 'salary' => 'Salary/Earnings'];

        // Excel preview: render each type's data as its own labeled HTML
        // table section (same technique as the single-type preview),
        // rather than generating the real workbook just to discard it.
        if ($mode === 'preview') {
            return view('admin.reports.pdf.excel-preview-combined', [
                'title'      => $title,
                'sections'   => $sections,
                'typeLabels' => $typeLabels,
                'types'      => $types,
            ]);
        }

        // One single sheet — each selected type's data becomes its own
        // stacked table section (a colored title band, then colored
        // headings, then bordered rows, then a blank gap row before the
        // next section), rather than spreading types across separate
        // sheet tabs. Colors match each type's accent used in the PDF
        // exports, for visual consistency across formats.
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr(preg_replace('/[\[\]\*\/\\\\\?:]/', '', $title), 0, 31));

        $typeColors = [
            'visitors'     => '4A6FA5',
            'spots'        => '4C8C6E',
            'demographics' => '3E8E7E',
            'bookings'     => 'B8860B',
            'salary'       => 'A94442',
        ];

        $currentRow = 1;
        $maxColsUsed = 0;
        $thin = \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN;
        $solid = \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID;

        foreach ($sections as $type => $sectionData) {
            $accentColor = $typeColors[$type] ?? '374151';
            $colCount = max(count($sectionData['excelHeadings']), 1);
            $lastCol = Coordinate::stringFromColumnIndex($colCount);
            $maxColsUsed = max($maxColsUsed, $colCount);

            // Section title — colored fill band spanning the full table width.
            $sheet->setCellValue('A' . $currentRow, $sectionData['sheetTitle']);
            $sheet->mergeCells('A' . $currentRow . ':' . $lastCol . $currentRow);
            $sheet->getStyle('A' . $currentRow . ':' . $lastCol . $currentRow)->applyFromArray([
                'font' => ['bold' => true, 'size' => 13, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => $solid, 'startColor' => ['argb' => 'FF' . $accentColor]],
            ]);
            $currentRow++;

            // Column headings — written and styled as one range.
            $headingsRow = $currentRow;
            $sheet->fromArray([array_values($sectionData['excelHeadings'])], null, 'A' . $headingsRow, true);
            $sheet->getStyle('A' . $headingsRow . ':' . $lastCol . $headingsRow)->applyFromArray([
                'font'    => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill'    => ['fillType' => $solid, 'startColor' => ['argb' => 'FF' . $accentColor]],
                'borders' => ['allBorders' => ['borderStyle' => $thin]],
            ]);
            $currentRow++;

            // Data rows — written in one fromArray() call, then bordered as
            // one block (instead of building a style object per cell, which
            // is what made big workbooks slow).
            $rows = array_map('array_values', $sectionData['excelRows']);
            if ($rows) {
                $first = $currentRow;
                $sheet->fromArray($rows, null, 'A' . $first, true);
                $last = $first + count($rows) - 1;
                $sheet->getStyle('A' . $first . ':' . $lastCol . $last)->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => $thin, 'color' => ['argb' => 'FFD1D5DB']]],
                ]);
                for ($r = $first + 1; $r <= $last; $r += 2) {
                    $sheet->getStyle('A' . $r . ':' . $lastCol . $r)->getFill()
                        ->setFillType($solid)->getStartColor()->setARGB('FFF9FAFB');
                }
                foreach ($rows as $row) $maxColsUsed = max($maxColsUsed, count($row));
                $currentRow = $last + 1;
            }

            // Blank gap row between this section and the next one.
            $currentRow++;
        }

        // Auto-size every column that was actually used, so headings and
        // long values (guide names, package names, etc.) are never cut
        // off by a too-narrow default column width.
        for ($c = 1; $c <= $maxColsUsed; $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        $tempPath = storage_path('app/temp_' . Str::uuid() . '.xlsx');
        (new Xlsx($spreadsheet))->save($tempPath);
        $content = file_get_contents($tempPath);
        @unlink($tempPath);

        $mimeType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $fileName = $title . '.xlsx';

        if ($mode === 'save' || $mode === 'both') {
            $relativePath = 'reports/' . $safeFileName . '.xlsx';
            Storage::disk('public')->put($relativePath, $content);
            $fileUrl = Storage::disk('public')->url($relativePath);

            GeneratedReport::create([
                'id'           => Str::uuid(),
                'title'        => $title,
                'type'         => 'combined',
                'format'       => 'excel',
                'filters'      => ['types' => $types, 'month' => $month, 'year' => $year],
                'file_name'    => $fileName,
                'file_url'     => $fileUrl,
                'file_size'    => strlen($content),
                'generated_by' => auth()->id(),
            ]);
        }

        if ($mode === 'save') {
            $message = "\"{$title}\" has been saved. You can download it anytime from Saved Reports.";
            if ($request->ajax()) {
                return response()->json(['success' => true, 'message' => $message]);
            }
            return redirect()->back()->with('success', $message);
        }

        return response($content, 200, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    // ── Core Export Engine ────────────────────────────────────
    private function generateAndExport(
        Request $request,
        string $type,
        string $title,
        string $format,
        string $mode,
        array  $filters,
        string $pdfView,
        array  $pdfData,
        string $excelSheetTitle,
        array  $excelHeadings,
        array  $excelRows,
    ) {
        set_time_limit(120);

        $extension    = $format === 'excel' ? 'xlsx' : 'pdf';
        $fileName     = $title . '.' . $extension;
        $safeFileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $title) . '.' . $extension;

        // Excel preview: browsers can't render a real .xlsx file inline
        // anyway, so instead of generating the actual spreadsheet just to
        // discard it, render the exact same rows/headings as a simple
        // HTML table — genuinely showing what the file will contain,
        // without the wasted work of building a file nobody can view yet.
        if ($mode === 'preview' && $format === 'excel') {
            return response()->view('admin.reports.pdf.excel-preview', [
                'title'    => $title,
                'headings' => $excelHeadings,
                'rows'     => $excelRows,
            ]);
        }

        if ($format === 'excel') {
            $export   = new SimpleExport($excelSheetTitle, $excelHeadings, $excelRows);
            $tempKey  = 'temp_' . Str::uuid() . '.xlsx';
            Excel::store($export, $tempKey, 'local');
            // Read back through the same disk abstraction that wrote it,
            // rather than manually reconstructing storage_path('app/...') —
            // Laravel 11/12's 'local' disk root can actually live at
            // storage/app/private/ instead of storage/app/ directly
            // depending on config/filesystems.php, which was causing a
            // "file not found" mismatch when the path was rebuilt by hand.
            $content = Storage::disk('local')->get($tempKey);
            Storage::disk('local')->delete($tempKey);
            $mimeType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } else {
            $pdf      = Pdf::loadView($pdfView, $pdfData)->setPaper('a4', 'portrait');
            $content  = $pdf->output();
            $mimeType = 'application/pdf';
        }

        // 'preview' (PDF only, at this point — Excel already returned
        // above) — used by the "see it before confirming" modal on the
        // Report Builder page. Renders the actual generated file inline
        // (Content-Disposition: inline, not attachment) so it displays in
        // an <iframe> instead of triggering a download, and doesn't save
        // anything — this is purely a look-before-you-commit step.
        if ($mode === 'preview') {
            return response($content, 200, [
                'Content-Type'        => $mimeType,
                'Content-Disposition' => 'inline; filename="' . $fileName . '"',
            ]);
        }

        // 'save' and 'both' both persist the file to storage + a database
        // record — 'download' alone (the classic "just give me the file
        // right now, don't keep a copy" option) skips this entirely.
        if ($mode === 'save' || $mode === 'both') {
            // Stored under storage/app/public/reports/, made web-accessible
            // via the standard `php artisan storage:link` symlink (public/
            // storage → storage/app/public). Requires that symlink to
            // exist for file_url to actually resolve in the browser.
            $relativePath = 'reports/' . $safeFileName;
            Storage::disk('public')->put($relativePath, $content);
            $fileUrl = Storage::disk('public')->url($relativePath);

            GeneratedReport::create([
                'id'           => Str::uuid(),
                'title'        => $title,
                'type'         => $type,
                'format'       => $format === 'excel' ? 'excel' : 'pdf',
                'filters'      => $filters,
                'file_name'    => $fileName,
                'file_url'     => $fileUrl,
                'file_size'    => strlen($content),
                'generated_by' => auth()->id(),
            ]);
        }

        // 'save' alone means "keep it for later, don't download it right
        // now" — no file gets streamed to the browser; instead we just
        // confirm it was saved and point back to where they can grab it
        // whenever they want.
        if ($mode === 'save') {
            $message = "\"{$title}\" has been saved. You can download it anytime from Saved Reports.";
            if ($request->ajax()) {
                return response()->json(['success' => true, 'message' => $message]);
            }
            return redirect()->back()->with('success', $message);
        }

        // 'download' and 'both' both stream the file to the browser now.
        return response($content, 200, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }
}