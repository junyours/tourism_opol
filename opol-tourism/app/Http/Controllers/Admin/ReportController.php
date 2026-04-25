<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\SalaryRequest;
use App\Models\SalaryRequestItem;
use App\Models\GeneratedReport;
use App\Services\SupabaseStorageService;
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
    public function index()
    {
        $summary = [
            'total_visitors'    => DB::table('visit_history')->count(),
            'total_spots'       => DB::table('tourist_attractions')->where('status', 'approved')->where('is_active', true)->count(),
            'total_guides'      => User::where('role', 'tour_guide')->where('is_active', true)->count(),
            'total_bookings'    => DB::table('tour_guide_bookings')->where('status', 'completed')->count(),
            'this_month_visits' => DB::table('visit_history')->whereMonth('visited_at', now()->month)->whereYear('visited_at', now()->year)->count(),
            'this_month_salary' => DB::table('tour_guide_bookings')->where('status', 'completed')->whereMonth('booking_date', now()->month)->whereYear('booking_date', now()->year)->sum('total_price'),
        ];

        return view('admin.reports.index', compact('summary'));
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

        $checkInMethods = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->selectRaw('check_in_method, COUNT(*) as total')->groupBy('check_in_method')->get();
        $totalVisits    = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->count();
        $uniqueVisitors = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->distinct('tourist_id')->count('tourist_id');

        return view('admin.reports.visitors', compact('dailyVisits', 'monthlyVisits', 'topSpots', 'checkInMethods', 'totalVisits', 'uniqueVisitors', 'month', 'year'));
    }

    public function exportVisitors(Request $request)
    {
        $month  = $request->month ?? now()->month;
        $year   = $request->year  ?? now()->year;
        $format = $request->format ?? 'pdf';
        $save   = $request->save == '1';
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

        $checkInMethods = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->selectRaw('check_in_method, COUNT(*) as total')->groupBy('check_in_method')->get();
        $totalVisits    = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->count();
        $uniqueVisitors = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->distinct('tourist_id')->count('tourist_id');

        return $this->generateAndExport(
            type: 'visitors', title: $title, format: $format, save: $save,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.visitors',
            pdfData: compact('topSpots', 'monthlyVisits', 'checkInMethods', 'totalVisits', 'uniqueVisitors', 'month', 'year', 'title'),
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
        $save   = $request->save == '1';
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
            type: 'spots', title: $title, format: $format, save: $save,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.spots',
            pdfData: compact('spots', 'byBarangay', 'byCategory', 'month', 'year', 'title'),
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
        $save   = $request->save == '1';
        $title  = $request->name ?? 'Demographics Report ' . Carbon::create($year, $month)->format('F Y');

        $bySex           = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('sex')->selectRaw('sex, COUNT(*) as total')->groupBy('sex')->get();
        $byOrigin        = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('origin')->selectRaw('origin, COUNT(*) as total')->groupBy('origin')->orderByDesc('total')->limit(10)->get();
        $localVsNonLocal = DB::table('visit_history')->whereMonth('visited_at', $month)->whereYear('visited_at', $year)->whereNotNull('origin')->selectRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END as type, COUNT(*) as total")->groupByRaw("CASE WHEN LOWER(origin) LIKE '%opol%' THEN 'Local' ELSE 'Non-Local' END")->get();
        $totalTourists   = User::where('role', 'tourist')->count();

        return $this->generateAndExport(
            type: 'demographics', title: $title, format: $format, save: $save,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.demographics',
            pdfData: compact('bySex', 'byOrigin', 'localVsNonLocal', 'totalTourists', 'month', 'year', 'title'),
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

        $bookings      = DB::table('tour_guide_bookings')->join('profiles as guides', 'tour_guide_bookings.tour_guide_id', '=', 'guides.id')->join('profiles as tourists', 'tour_guide_bookings.tourist_id', '=', 'tourists.id')->join('tour_packages', 'tour_guide_bookings.package_id', '=', 'tour_packages.id')->whereMonth('tour_guide_bookings.booking_date', $month)->whereYear('tour_guide_bookings.booking_date', $year)->selectRaw('tour_guide_bookings.*, guides.full_name as guide_name, tourists.full_name as tourist_name, tour_packages.name as package_name, tour_packages.price as package_price')->orderByDesc('tour_guide_bookings.booking_date')->paginate(20);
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
        $save   = $request->save == '1';
        $title  = $request->name ?? 'Bookings Report ' . Carbon::create($year, $month)->format('F Y');

        $bookings      = DB::table('tour_guide_bookings')->join('profiles as guides', 'tour_guide_bookings.tour_guide_id', '=', 'guides.id')->join('profiles as tourists', 'tour_guide_bookings.tourist_id', '=', 'tourists.id')->join('tour_packages', 'tour_guide_bookings.package_id', '=', 'tour_packages.id')->whereMonth('tour_guide_bookings.booking_date', $month)->whereYear('tour_guide_bookings.booking_date', $year)->selectRaw('tour_guide_bookings.*, guides.full_name as guide_name, tourists.full_name as tourist_name, tour_packages.name as package_name')->orderByDesc('tour_guide_bookings.booking_date')->get();
        $byStatus      = DB::table('tour_guide_bookings')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->selectRaw('status, COUNT(*) as total, SUM(total_price) as revenue')->groupBy('status')->get();
        $topGuides     = DB::table('tour_guide_bookings')->join('profiles', 'tour_guide_bookings.tour_guide_id', '=', 'profiles.id')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->where('tour_guide_bookings.status', 'completed')->selectRaw('profiles.full_name, COUNT(*) as total_bookings, SUM(total_price) as total_earnings')->groupBy('profiles.id', 'profiles.full_name')->orderByDesc('total_bookings')->limit(5)->get();
        $totalRevenue  = DB::table('tour_guide_bookings')->where('status', 'completed')->whereMonth('booking_date', $month)->whereYear('booking_date', $year)->sum('total_price');
        $totalBookings = $bookings->count();

        return $this->generateAndExport(
            type: 'bookings', title: $title, format: $format, save: $save,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.bookings',
            pdfData: compact('bookings', 'byStatus', 'topGuides', 'totalRevenue', 'totalBookings', 'month', 'year', 'title'),
            excelSheetTitle: 'Bookings',
            excelHeadings: ['Date', 'Tourist', 'Tour Guide', 'Package', 'Amount', 'Status'],
            excelRows: $bookings->map(fn($b) => [Carbon::parse($b->booking_date)->format('M d, Y'), $b->tourist_name, $b->guide_name, $b->package_name, '₱' . number_format($b->total_price, 2), ucfirst($b->status)])->toArray(),
        );
    }

    // ── Salary ────────────────────────────────────────────────
    public function salary(Request $request)
    {
        $requests = SalaryRequest::with('items.tourGuide')->orderByDesc('year')->orderByDesc('month')->get();
        $guides   = User::where('role', 'tour_guide')->where('is_active', true)->get();
        return view('admin.reports.salary', compact('requests', 'guides'));
    }

    public function generateSalary(Request $request)
    {
        $request->validate(['month' => 'required|integer|min:1|max:12', 'year' => 'required|integer|min:2020']);

        $existing = SalaryRequest::where('month', $request->month)->where('year', $request->year)->first();
        if ($existing) return back()->with('error', 'Salary request for this month already exists.');

        $guides = User::where('role', 'tour_guide')->where('is_active', true)->get();
        $items  = [];
        $total  = 0;

        foreach ($guides as $guide) {
            $bookings = DB::table('tour_guide_bookings')->where('tour_guide_id', $guide->id)->where('status', 'completed')->whereMonth('booking_date', $request->month)->whereYear('booking_date', $request->year)->get();
            if ($bookings->isEmpty()) continue;
            $earnings = $bookings->sum('total_price');
            $total   += $earnings;
            $items[]  = ['guide' => $guide, 'total_packages' => $bookings->count(), 'total_earnings' => $earnings];
        }

        $salaryRequest = SalaryRequest::create([
            'id' => Str::uuid(), 'month' => $request->month, 'year' => $request->year,
            'total_guides' => count($items), 'total_amount' => $total,
            'status' => 'draft', 'created_by' => auth()->id(), 'notes' => $request->notes,
        ]);

        foreach ($items as $item) {
            SalaryRequestItem::create([
                'id' => Str::uuid(), 'salary_request_id' => $salaryRequest->id,
                'tour_guide_id' => $item['guide']->id, 'total_packages' => $item['total_packages'],
                'total_earnings' => $item['total_earnings'], 'is_paid' => false,
            ]);
        }

        return back()->with('success', 'Salary request generated for ' . Carbon::create($request->year, $request->month)->format('F Y') . '.');
    }

    public function updateSalaryStatus(Request $request, $id)
    {
        $request->validate(['status' => 'required|in:submitted,received,paid']);
        $salaryRequest = SalaryRequest::findOrFail($id);
        $data = ['status' => $request->status];
        if ($request->status === 'submitted') $data['submitted_at'] = now();
        if ($request->status === 'received')  $data['received_at']  = now();
        $salaryRequest->update($data);
        return back()->with('success', 'Status updated to ' . $request->status . '.');
    }

    public function markGuideAsPaid(Request $request, $itemId)
    {
        SalaryRequestItem::findOrFail($itemId)->update(['is_paid' => true, 'paid_at' => now()]);
        return back()->with('success', 'Tour guide marked as paid.');
    }

    public function exportSalary(Request $request)
    {
        $month  = $request->month ?? now()->month;
        $year   = $request->year  ?? now()->year;
        $format = $request->format ?? 'pdf';
        $save   = $request->save == '1';
        $title  = $request->name ?? 'Salary Report ' . Carbon::create($year, $month)->format('F Y');

        $salaryRequest = SalaryRequest::with('items.tourGuide')->where('month', $month)->where('year', $year)->first();
        if (!$salaryRequest) return back()->with('error', 'No salary request found for this period. Generate one first.');

        return $this->generateAndExport(
            type: 'salary', title: $title, format: $format, save: $save,
            filters: ['month' => $month, 'year' => $year],
            pdfView: 'admin.reports.pdf.salary',
            pdfData: compact('salaryRequest', 'month', 'year', 'title'),
            excelSheetTitle: 'Salary Report',
            excelHeadings: ['Tour Guide', 'Tours Completed', 'Earnings', 'Paid'],
            excelRows: $salaryRequest->items->map(fn($i) => [$i->tourGuide->full_name ?? '—', $i->total_packages, '₱' . number_format($i->total_earnings, 2), $i->is_paid ? 'Yes' : 'No'])->toArray(),
        );
    }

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
        $report   = GeneratedReport::findOrFail($id);
        $supabase = new SupabaseStorageService();
        if ($report->file_url) $supabase->deleteReport($report->file_url);
        $report->delete();
        return back()->with('success', 'Report deleted.');
    }

    // ── Core Export Engine ────────────────────────────────────
    private function generateAndExport(
        string $type,
        string $title,
        string $format,
        bool   $save,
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

        if ($format === 'excel') {
            $export   = new SimpleExport($excelSheetTitle, $excelHeadings, $excelRows);
            $tempKey  = 'temp_' . Str::uuid() . '.xlsx';
            Excel::store($export, $tempKey, 'local');
            $tempPath = storage_path('app/' . $tempKey);
            $content  = file_get_contents($tempPath);
            @unlink($tempPath);
            $mimeType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } else {
            $pdf      = Pdf::loadView($pdfView, $pdfData)->setPaper('a4', 'portrait');
            $content  = $pdf->output();
            $mimeType = 'application/pdf';
        }

        if ($save) {
            $supabase = new SupabaseStorageService();
            $fileUrl  = $supabase->uploadToReports($content, $safeFileName, $mimeType);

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

        return response($content, 200, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }
}