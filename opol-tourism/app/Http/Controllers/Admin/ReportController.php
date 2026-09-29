<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\GeneratedReport;
use App\Models\TourGuideRating;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    // ── Reports Index ─────────────────────────────────────────
    public function index(Request $request)
    {
        $summary = [
            'total_visitors'    => DB::table('visit_history')->count(),
            'total_spots'       => DB::table('tourist_attractions')->where('status', 'approved')->where('is_active', true)->count(),
            'total_guides'      => User::where('role', 'tour_guide')->where('is_active', true)->count(),
            'total_bookings'    => DB::table('tour_guide_bookings')->where('status', 'completed')->count(),
            'this_month_visits' => DB::table('visit_history')->whereMonth('visited_at', now()->month)->whereYear('visited_at', now()->year)->count(),
            'this_month_salary' => $this->computeGuideSalaryEarnings(now()->month, now()->year)->sum('total_earnings'),
        ];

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

        $barangays = DB::table('barangays')->orderBy('name')->get();

        // One data-set per selected type, keyed by type name — the view
        // loops over this and renders a section per entry, in the same
        // order as $allTypes (not necessarily the order they were
        // selected in) for a consistent, predictable layout.
        $reports = [];
        foreach ($allTypes as $t) {
            if (in_array($t, $typesToShow)) {
                $reports[$t] = $this->getReportTypeData($t, $month, $year, $barangayId);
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
        // re-rendered — not the whole page (header, builder form, modals,
        // etc. all stay exactly as they are on screen).
        if ($request->ajax()) {
            return view('admin.reports.partials._report-content', compact(
                'types', 'allTypes', 'month', 'year', 'reports', 'typeMeta'
            ));
        }

        return view('admin.reports.index', compact('summary', 'types', 'allTypes', 'month', 'year', 'reports', 'typeMeta', 'barangays', 'barangayId'));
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
    // Both are combined into one 'total_earnings' figure per guide here,
    // since this report shows one number per guide rather than the app's
    // own two-line Salary/Earning breakdown — but each guide's 'salary'
    // and 'earning' are also returned separately for anyone who wants
    // the split (e.g. a future column, or the Excel export).
    private function computeGuideSalaryEarnings(int $month, int $year): \Illuminate\Support\Collection
    {
        $bookings = DB::table('tour_guide_bookings')
            ->where('status', 'completed')
            ->whereIn('booking_type', ['package', 'custom'])
            ->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))
            ->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))
            ->get();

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
            $servicesTotal = (float) \App\Models\BookingServiceStatus::where('booking_id', $b->id)
                ->whereIn('status', ['approved', 'completed'])
                ->get()
                ->sum(function ($row) {
                    $service = \App\Models\Service::find($row->service_id);
                    return $service ? $this->reportGuideServiceCost($service, $row) : 0.0;
                });
            $itineraryTotal = max(0, round((float) $b->total_price - $servicesTotal, 2));
            $byGuide[$guideId]['earning'] += $itineraryTotal;
        }

        if (empty($byGuide)) {
            return collect();
        }

        $profiles = DB::table('profiles')->whereIn('id', array_keys($byGuide))->get()->keyBy('id');

        return collect($byGuide)->map(function ($data, $guideId) use ($profiles) {
            $p = $profiles->get($guideId);
            $avgRating = TourGuideRating::whereHas('booking', fn($q) => $q->where('tour_guide_id', $guideId))->avg('rating') ?? 0;
            return (object) [
                'id'              => $guideId,
                'full_name'       => $p->full_name ?? 'Unknown Guide',
                'phone'           => $p->phone ?? null,
                'tours_completed' => $data['tours_completed'],
                'salary'          => round($data['salary'], 2),
                'earning'         => round($data['earning'], 2),
                'total_earnings'  => round($data['salary'] + $data['earning'], 2),
                'avg_rating'      => $avgRating,
            ];
        })->sortByDesc('total_earnings')->values();
    }

    // Same per-service cost formula as GuideApiController::
    // guideEarningsServiceCost() — is_transport is derived from the
    // SERVICE's own base_fare/price_per_km, never read off the row
    // itself (booking_service_statuses has no such column; an earlier
    // version of the app-side helper this mirrors read $row->is_transport
    // directly, which silently undercounted every transport service).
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
    // BYTE-FOR-BYTE (customServiceInfo() / computeServiceOnlyAmounts()) so
    // a provider's admin-reported earning can never disagree with what
    // their own app screen shows. Duplicated here rather than made
    // public/shared, since ReportController has no other reason to
    // depend on ProviderApiController.
    // FIX: type-hinted \App\Models\TourGuideBooking, but every caller passes a
    // plain stdClass row from DB::table('tour_guide_bookings')->get() — never a
    // real Eloquent model — which threw a TypeError the moment this report ran.
    private function reportCustomServiceInfo($b): array
    {
        $rows     = \App\Models\BookingServiceStatus::where('booking_id', $b->id)->get();
        $services = \App\Models\Service::whereIn('id', $rows->pluck('service_id'))->get()->keyBy('id');
        $toDate   = fn($v) => $v ? \Carbon\Carbon::parse($v)->toDateString() : null;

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

    // Same fix as reportCustomServiceInfo() above — plain stdClass, not a model.
    private function reportServiceOnlyAmounts($b)
    {
        // Eloquent normally decodes this JSON column via $casts automatically —
        // a raw DB::table() row doesn't get that, so it arrives as text here.
        $serviceIds = is_string($b->services) ? (json_decode($b->services, true) ?? []) : ($b->services ?? []);
        $services = \App\Models\Service::whereIn('id', $serviceIds)
            ->get(['id', 'name', 'price', 'base_fare', 'price_per_km', 'category_id', 'provider_id']);

        $nights = 1;
        if ($b->end_date) {
            $nights = max(1, \Carbon\Carbon::parse($b->booking_date)->diffInDays(\Carbon\Carbon::parse($b->end_date)));
        }

        $nonTransportTotal = $services
            ->filter(fn($s) => $s->base_fare === null && $s->price_per_km === null)
            ->sum(function ($s) use ($nights) {
                $isAccommodation = (int) $s->category_id === 23;
                return $isAccommodation ? (float) ($s->price ?? 0) * $nights : (float) ($s->price ?? 0);
            });

        return $services->map(function ($s) use ($nonTransportTotal, $nights, $b) {
            $isTransport = $s->base_fare !== null || $s->price_per_km !== null;
            $isAccommodation = (int) $s->category_id === 23;

            if ($isTransport) {
                $amount = (float) $b->total_price - $nonTransportTotal;
            } elseif ($isAccommodation) {
                $amount = (float) ($s->price ?? 0) * $nights;
            } else {
                $amount = (float) ($s->price ?? 0);
            }

            // FIX: keyBy('id') needs an 'id' field INSIDE each mapped item to key by —
            // this was missing, so every item resolved to the same empty key and
            // silently overwrote the one before it, collapsing 2 services into 1
            // and dropping the other's earning entirely.
            return ['id' => $s->id, 'amount' => round($amount, 2), 'provider_id' => $s->provider_id];
        })->keyBy('id');
    }

    // Every local provider's own earning within the period — same period
    // filtering convention as the guide table above (completed + booking_date),
    // so both tables in this one report answer "what happened in this period"
    // the same way.
    private function computeProviderEarnings(int $month, int $year): \Illuminate\Support\Collection
    {
        $bookings = DB::table('tour_guide_bookings')
            ->where('status', 'completed')
            ->whereIn('booking_type', ['custom', 'service_only'])
            ->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))
            ->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))
            ->get();

        $byProvider = [];

        foreach ($bookings as $b) {
            $rows = \App\Models\BookingServiceStatus::where('booking_id', $b->id)
                ->whereIn('status', ['approved', 'completed'])
                ->get();
            if ($rows->isEmpty()) continue;

            $amountsById = $b->booking_type === 'custom'
                ? $this->reportCustomServiceInfo($b)
                : $this->reportServiceOnlyAmounts($b);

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
            return collect();
        }

        $profiles = DB::table('profiles')->whereIn('id', array_keys($byProvider))->get()->keyBy('id');

        return collect($byProvider)->map(function ($data, $providerId) use ($profiles) {
            $p = $profiles->get($providerId);
            $serviceIds = \App\Models\Service::where('provider_id', $providerId)->pluck('id');
            $avgRating  = \App\Models\ServiceRating::whereIn('service_id', $serviceIds)->avg('rating') ?? 0;
            return (object) [
                'id'                  => $providerId,
                'full_name'           => $p->full_name ?? 'Unknown Provider',
                'phone'               => $p->phone ?? null,
                'services_completed'  => $data['services_completed'],
                'earning_total'       => round($data['earning_total'], 2),
                'avg_rating'          => $avgRating,
            ];
        })->sortByDesc('earning_total')->values();
    }

    // Fetches everything a single report type's content needs — extracted
    // out of index() so multiple types can each be generated in one pass
    // without duplicating the query logic per type.
    private function getReportTypeData(string $type, int $month, int $year, int $barangayId = 0): array
    {
        // $month === 0 means "Whole Year" was selected, $year === 0 means
        // "All Time" was selected — every query below conditionally skips
        // the relevant filter in that case. The two month-grouped trend
        // charts (Monthly Visits, Registrations) always use the specific
        // $year regardless — a trend needs a bounded year axis to remain
        // meaningful; merging "January" across every year ever recorded
        // wouldn't make sense as a chart.
        switch ($type) {
            case 'visitors':
                $topSpots = DB::table('visit_history')
                    ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
                    ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
                    ->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))
                    ->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))
                    ->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))
                    ->selectRaw('tourist_attractions.name, barangays.name as barangay, COUNT(*) as total_visits')
                    ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name')
                    ->orderByDesc('total_visits')
                    ->limit(10)->get();

                $totalVisits    = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->count();
                $uniqueVisitors = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->distinct('visit_history.tourist_id')->count('visit_history.tourist_id');

                return compact('topSpots', 'totalVisits', 'uniqueVisitors');

            case 'spots':
                $spots = DB::table('tourist_attractions')
                    ->leftJoin('visit_history', function ($join) use ($month, $year) {
                        $join->on('tourist_attractions.id', '=', 'visit_history.tourist_spot_id');
                        if ($year > 0)  $join->whereYear('visit_history.visited_at', $year);
                        if ($month > 0) $join->whereMonth('visit_history.visited_at', $month);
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
                    ->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))
                    ->selectRaw('tourist_attractions.id, tourist_attractions.name, barangays.name as barangay, tourist_attractions.average_rating, tourist_attractions.entrance_fee, categories.name as category, COUNT(DISTINCT visit_history.id) as month_visits, COUNT(DISTINCT reviews.id) as total_reviews')
                    ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name', 'tourist_attractions.average_rating', 'tourist_attractions.entrance_fee', 'categories.name')
                    ->orderByDesc('month_visits')->get();

                return compact('spots');

            case 'demographics':
                $bySex           = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->whereNotNull('sex')->selectRaw('sex, COUNT(*) as total')->groupBy('sex')->get();
                $byOrigin        = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->whereNotNull('origin')->selectRaw('origin, COUNT(*) as total')->groupBy('origin')->orderByDesc('total')->limit(10)->get();
                $localVsNonLocal = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->whereNotNull('origin')->selectRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END as type, COUNT(*) as total")->groupByRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END")->get();

                $totalTourists = User::where('role', 'tourist')->count();

                return compact('bySex', 'byOrigin', 'localVsNonLocal', 'totalTourists');

            case 'bookings':
                $bookings      = DB::table('tour_guide_bookings')->join('profiles as guides', 'tour_guide_bookings.tour_guide_id', '=', 'guides.id')->join('profiles as tourists', 'tour_guide_bookings.tourist_id', '=', 'tourists.id')->leftJoin('packages', 'tour_guide_bookings.package_id', '=', 'packages.id')->when($month > 0, fn($q) => $q->whereMonth('tour_guide_bookings.booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('tour_guide_bookings.booking_date', $year))->selectRaw("tour_guide_bookings.*, guides.full_name as guide_name, tourists.full_name as tourist_name, COALESCE(packages.name, CASE tour_guide_bookings.booking_type WHEN 'custom' THEN 'Custom Tour' WHEN 'service_only' THEN 'Service Only' ELSE 'N/A' END) as package_name, packages.price as package_price")->orderByDesc('tour_guide_bookings.booking_date')->paginate(20, ['*'], 'bookings_page')->withQueryString();
                $byStatus      = DB::table('tour_guide_bookings')->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))->selectRaw('status, COUNT(*) as total, SUM(total_price) as revenue')->groupBy('status')->get();
                $topGuides     = DB::table('tour_guide_bookings')->join('profiles', 'tour_guide_bookings.tour_guide_id', '=', 'profiles.id')->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))->where('tour_guide_bookings.status', 'completed')->selectRaw('profiles.full_name, COUNT(*) as total_bookings, SUM(total_price) as total_earnings')->groupBy('profiles.id', 'profiles.full_name')->orderByDesc('total_bookings')->limit(5)->get();
                $totalRevenue  = DB::table('tour_guide_bookings')->where('status', 'completed')->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))->sum('total_price');
                $totalBookings = DB::table('tour_guide_bookings')->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))->count();

                return compact('bookings', 'byStatus', 'topGuides', 'totalRevenue', 'totalBookings');

            case 'salary':
                // Replaces the raw SUM(total_price) calculation with the
                // same 20%-package / custom-itinerary formula the guide's
                // own app screen uses — see computeGuideSalaryEarnings().
                $guideEarnings = $this->computeGuideSalaryEarnings($month, $year);

                $totalGuides   = $guideEarnings->count();
                $totalEarnings = $guideEarnings->sum('total_earnings');
                $totalTours    = $guideEarnings->sum('tours_completed');

                // Local providers, in the same report, same period — see
                // computeProviderEarnings().
                $providerEarnings     = $this->computeProviderEarnings($month, $year);
                $totalProviders       = $providerEarnings->count();
                $totalProviderEarning = $providerEarnings->sum('earning_total');
                $totalServices        = $providerEarnings->sum('services_completed');

                return compact('guideEarnings', 'totalGuides', 'totalEarnings', 'totalTours', 'providerEarnings', 'totalProviders', 'totalProviderEarning', 'totalServices');

            default:
                return [];
        }
    }

    // Shared per-type export data — reuses the exact same (unpaginated)
    // query logic each individual export method already had, extracted
    // here so the new combined-types export can reuse it too instead of
    // duplicating every query a second time.
    private function getExportDataForType(string $type, int $month, int $year, int $barangayId = 0): array
    {
        switch ($type) {
            case 'visitors':
                $topSpots = DB::table('visit_history')
                    ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
                    ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
                    ->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))
                    ->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))
                    ->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))
                    ->selectRaw('tourist_attractions.name, barangays.name as barangay, COUNT(*) as total_visits')
                    ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name')
                    ->orderByDesc('total_visits')
                    ->limit(10)->get();

                $totalVisits    = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->count();
                $uniqueVisitors = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->distinct('visit_history.tourist_id')->count('visit_history.tourist_id');

                return [
                    'pdfData' => compact('topSpots', 'totalVisits', 'uniqueVisitors', 'month', 'year') + ['type' => 'visitors'],
                    'excelHeadings' => ['Spot Name', 'Barangay', 'Total Visits'],
                    'excelRows' => $topSpots->map(fn($s) => [$s->name, $s->barangay ?? 'N/A', $s->total_visits])->toArray(),
                    'sheetTitle' => 'Visitor Report',
                ];

            case 'spots':
                $spots = DB::table('tourist_attractions')
                    ->leftJoin('visit_history', function ($join) use ($month, $year) {
                        $join->on('tourist_attractions.id', '=', 'visit_history.tourist_spot_id');
                        if ($year > 0)  $join->whereYear('visit_history.visited_at', $year);
                        if ($month > 0) $join->whereMonth('visit_history.visited_at', $month);
                    })
                    ->leftJoin('categories', 'tourist_attractions.category_id', '=', 'categories.id')
                    ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
                    ->where('tourist_attractions.status', 'approved')
                    ->where('tourist_attractions.is_active', true)
                    ->whereNull('tourist_attractions.deleted_at')
                    ->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))
                    ->selectRaw('tourist_attractions.name, barangays.name as barangay, categories.name as category, tourist_attractions.average_rating, COUNT(DISTINCT visit_history.id) as month_visits')
                    ->groupBy('tourist_attractions.id', 'tourist_attractions.name', 'barangays.name', 'tourist_attractions.average_rating', 'categories.name')
                    ->orderByDesc('month_visits')->get();

                return [
                    'pdfData' => compact('spots', 'month', 'year') + ['type' => 'spots'],
                    'excelHeadings' => ['Spot Name', 'Barangay', 'Category', 'This Period', 'Rating'],
                    'excelRows' => $spots->map(fn($s) => [$s->name, $s->barangay ?? 'N/A', $s->category, $s->month_visits, $s->average_rating])->toArray(),
                    'sheetTitle' => 'Spot Performance',
                ];

            case 'demographics':
                $bySex           = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->whereNotNull('sex')->selectRaw('sex, COUNT(*) as total')->groupBy('sex')->get();
                $byOrigin        = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->whereNotNull('origin')->selectRaw('origin, COUNT(*) as total')->groupBy('origin')->orderByDesc('total')->limit(10)->get();
                $localVsNonLocal = DB::table('visit_history')->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')->when($month > 0, fn($q) => $q->whereMonth('visit_history.visited_at', $month))->when($year > 0, fn($q) => $q->whereYear('visit_history.visited_at', $year))->when($barangayId > 0, fn($q) => $q->where('tourist_attractions.barangay_id', $barangayId))->whereNotNull('origin')->selectRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END as type, COUNT(*) as total")->groupByRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END")->get();
                $totalTourists   = User::where('role', 'tourist')->count();

                return [
                    'pdfData' => compact('bySex', 'byOrigin', 'localVsNonLocal', 'totalTourists', 'month', 'year') + ['type' => 'demographics'],
                    'excelHeadings' => ['Origin', 'Total Visitors'],
                    'excelRows' => $byOrigin->map(fn($o) => [$o->origin, $o->total])->toArray(),
                    'sheetTitle' => 'Demographics',
                ];

            case 'bookings':
                $bookings = DB::table('tour_guide_bookings')->join('profiles as guides', 'tour_guide_bookings.tour_guide_id', '=', 'guides.id')->join('profiles as tourists', 'tour_guide_bookings.tourist_id', '=', 'tourists.id')->leftJoin('packages', 'tour_guide_bookings.package_id', '=', 'packages.id')->when($month > 0, fn($q) => $q->whereMonth('tour_guide_bookings.booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('tour_guide_bookings.booking_date', $year))->selectRaw("tour_guide_bookings.*, guides.full_name as guide_name, tourists.full_name as tourist_name, COALESCE(packages.name, CASE tour_guide_bookings.booking_type WHEN 'custom' THEN 'Custom Tour' WHEN 'service_only' THEN 'Service Only' ELSE 'N/A' END) as package_name")->orderByDesc('tour_guide_bookings.booking_date')->get();
                $byStatus      = DB::table('tour_guide_bookings')->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))->selectRaw('status, COUNT(*) as total, SUM(total_price) as revenue')->groupBy('status')->get();
                $topGuides     = DB::table('tour_guide_bookings')->join('profiles', 'tour_guide_bookings.tour_guide_id', '=', 'profiles.id')->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))->where('tour_guide_bookings.status', 'completed')->selectRaw('profiles.full_name, COUNT(*) as total_bookings, SUM(total_price) as total_earnings')->groupBy('profiles.id', 'profiles.full_name')->orderByDesc('total_bookings')->limit(5)->get();
                $totalRevenue  = DB::table('tour_guide_bookings')->where('status', 'completed')->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))->sum('total_price');
                $totalBookings = $bookings->count();

                return [
                    'pdfData' => compact('bookings', 'byStatus', 'topGuides', 'totalRevenue', 'totalBookings', 'month', 'year') + ['type' => 'bookings'],
                    'excelHeadings' => ['Date', 'Tourist', 'Tour Guide', 'Package', 'Amount', 'Status'],
                    'excelRows' => $bookings->map(fn($b) => [Carbon::parse($b->booking_date)->format('M d, Y'), $b->tourist_name, $b->guide_name, $b->package_name, '₱' . number_format($b->total_price, 2), ucfirst($b->status)])->toArray(),
                    'sheetTitle' => 'Bookings',
                ];

            case 'salary':
                // Same corrected calculation as getReportTypeData()'s own
                // 'salary' case — export and on-screen display must never
                // be allowed to disagree.
                $guideEarnings = $this->computeGuideSalaryEarnings($month, $year);
                $providerEarnings = $this->computeProviderEarnings($month, $year);

                $totalGuides   = $guideEarnings->count();
                $totalEarnings = $guideEarnings->sum('total_earnings');
                $totalTours    = $guideEarnings->sum('tours_completed');
                $totalProviders       = $providerEarnings->count();
                $totalProviderEarning = $providerEarnings->sum('earning_total');
                $totalServices        = $providerEarnings->sum('services_completed');

                // Excel: guides first, a blank separator row, then local
                // providers — one sheet, two stacked tables (matches how
                // generateCombinedExcel() already stacks sections elsewhere
                // in this controller).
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
                    'pdfData' => compact('guideEarnings', 'totalGuides', 'totalEarnings', 'totalTours', 'providerEarnings', 'totalProviders', 'totalProviderEarning', 'totalServices', 'month', 'year') + ['type' => 'salary'],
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

        foreach ($sections as $type => $sectionData) {
            $accentColor = $typeColors[$type] ?? '374151';
            $colCount = count($sectionData['excelHeadings']);
            $lastCol = Coordinate::stringFromColumnIndex(max($colCount, 1));

            // Section title — colored fill band spanning the full table
            // width, white bold text.
            $sheet->setCellValue('A' . $currentRow, $sectionData['sheetTitle']);
            $sheet->mergeCells('A' . $currentRow . ':' . $lastCol . $currentRow);
            $sheet->getStyle('A' . $currentRow)->getFont()->setBold(true)->setSize(13)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A' . $currentRow . ':' . $lastCol . $currentRow)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FF' . $accentColor);
            $currentRow++;

            // Column headings — same accent color, white bold text, full
            // borders so the header row looks like a real table header.
            $headingsRow = $currentRow;
            foreach ($sectionData['excelHeadings'] as $colIndex => $heading) {
                $col = Coordinate::stringFromColumnIndex($colIndex + 1);
                $sheet->setCellValue($col . $headingsRow, $heading);
                $cellStyle = $sheet->getStyle($col . $headingsRow);
                $cellStyle->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
                $cellStyle->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF' . $accentColor);
                $cellStyle->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
                $maxColsUsed = max($maxColsUsed, $colIndex + 1);
            }
            $currentRow++;

            // Data rows — full grid borders + light zebra striping so
            // it reads like a proper table instead of plain floating text.
            foreach ($sectionData['excelRows'] as $rowOffset => $row) {
                foreach ($row as $colIndex => $cellValue) {
                    $col = Coordinate::stringFromColumnIndex($colIndex + 1);
                    $sheet->setCellValue($col . $currentRow, $cellValue);
                    $cellStyle = $sheet->getStyle($col . $currentRow);
                    $cellStyle->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)->getColor()->setARGB('FFD1D5DB');
                    if ($rowOffset % 2 === 1) {
                        $cellStyle->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFF9FAFB');
                    }
                    $maxColsUsed = max($maxColsUsed, $colIndex + 1);
                }
                $currentRow++;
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