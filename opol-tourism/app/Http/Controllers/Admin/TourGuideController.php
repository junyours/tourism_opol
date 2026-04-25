<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TourPackage;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\SalaryRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class TourGuideController extends Controller
{
    // ── Index — list all tour guides ──────────────────────────
    public function index()
    {
        $guides = User::where('role', 'tour_guide')
            ->where('is_archived', false)
            ->get()
            ->map(function ($guide) {
                $guide->total_packages = TourPackage::where('tour_guide_id', $guide->id)
                    ->where('is_archived', false)->count();

                $guide->total_bookings = TourGuideBooking::where('tour_guide_id', $guide->id)
                    ->where('status', 'completed')->count();

                $guide->average_rating = TourGuideRating::whereHas('booking', fn($q) =>
                    $q->where('tour_guide_id', $guide->id)
                )->avg('rating') ?? 0;

                $guide->this_month_earnings = TourGuideBooking::where('tour_guide_id', $guide->id)
                    ->where('status', 'completed')
                    ->whereMonth('booking_date', now()->month)
                    ->whereYear('booking_date', now()->year)
                    ->sum('total_price');

                return $guide;
            });

        $totalGuides   = $guides->count();
        $totalEarnings = TourGuideBooking::where('status', 'completed')
            ->whereMonth('booking_date', now()->month)
            ->whereYear('booking_date', now()->year)
            ->sum('total_price');

        $totalBookings = TourGuideBooking::where('status', 'completed')
            ->whereMonth('booking_date', now()->month)
            ->whereYear('booking_date', now()->year)
            ->count();

        return view('admin.tourguides.index', compact('guides', 'totalGuides', 'totalEarnings', 'totalBookings'));
    }

    // ── Show single tour guide detail ─────────────────────────
    public function show($id)
    {
        $guide    = User::where('role', 'tour_guide')->findOrFail($id);
        $packages = TourPackage::where('tour_guide_id', $id)->where('is_archived', false)->get();

        $ratings = TourGuideRating::whereHas('booking', fn($q) =>
                $q->where('tour_guide_id', $id)
            )
            ->with('tourist', 'booking.package')
            ->orderByDesc('created_at')
            ->get();

        $bookings = TourGuideBooking::where('tour_guide_id', $id)
            ->with('package', 'tourist')
            ->orderByDesc('booking_date')->paginate(10);

        $avgRating     = $ratings->avg('rating') ?? 0;
        $totalEarnings = TourGuideBooking::where('tour_guide_id', $id)
            ->where('status', 'completed')->sum('total_price');

        // ✅ MySQL fix: YEAR()/MONTH() instead of EXTRACT()
        $monthlyStats = TourGuideBooking::where('tour_guide_id', $id)
            ->where('status', 'completed')
            ->selectRaw('YEAR(booking_date) as year, MONTH(booking_date) as month, COUNT(*) as total_bookings, SUM(total_price) as total_earnings')
            ->groupByRaw('YEAR(booking_date), MONTH(booking_date)')
            ->orderByRaw('YEAR(booking_date) DESC, MONTH(booking_date) DESC')
            ->limit(12)
            ->get()
            ->map(function ($stat) use ($id) {
                $salaryItem = DB::table('salary_request_items as si')
                    ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
                    ->where('si.tour_guide_id', $id)
                    ->where('sr.month', $stat->month)
                    ->where('sr.year', $stat->year)
                    ->select('si.is_paid', 'si.paid_at')
                    ->first();

                $stat->is_paid = $salaryItem?->is_paid ?? false;
                $stat->paid_at = $salaryItem?->paid_at ?? null;
                return $stat;
            });

        return view('admin.tourguides.show', compact(
            'guide', 'packages', 'ratings', 'bookings', 'avgRating', 'totalEarnings', 'monthlyStats'
        ));
    }

    // ── Packages ──────────────────────────────────────────────
    public function packages()
    {
        $packages = TourPackage::with('tourGuide')
            ->where('is_archived', false)
            ->orderByDesc('created_at')->get();

        $guides = User::where('role', 'tour_guide')->where('is_active', true)->get();

        $spots = DB::table('tourist_attractions as ta')
            ->join('barangays as b', 'ta.barangay_id', '=', 'b.id')
            ->where('ta.status', 'approved')
            ->orderBy('ta.name')
            ->get(['ta.id', 'ta.name', 'b.name as barangay']);

        return view('admin.tourguides.packages', compact('packages', 'guides', 'spots'));
    }

    public function storePackage(Request $request)
    {
        $request->validate([
            'tour_guide_id'  => 'nullable|exists:profiles,id',
            'name'           => 'required|string|max:255',
            'price'          => 'required|numeric|min:0',
            'duration_hours' => 'nullable|integer|min:1',
            'max_group_size' => 'nullable|integer|min:1',
        ]);

        TourPackage::create([
            'id'             => Str::uuid(),
            'tour_guide_id'  => $request->tour_guide_id ?: null,
            'created_by'     => auth()->id(),
            'name'           => $request->name,
            'description'    => $request->description,
            'spots_included' => $request->spots_included ?? [],
            'duration_hours' => $request->duration_hours,
            'price'          => $request->price,
            'max_group_size' => $request->max_group_size ?? 10,
            'meeting_point'  => $request->meeting_point,
            'is_active'      => true,
            'is_archived'    => false,
        ]);

        return back()->with('success', 'Package created successfully.');
    }

    public function updatePackage(Request $request, $id)
    {
        $package = TourPackage::findOrFail($id);
        $package->update([
            'name'           => $request->name,
            'description'    => $request->description,
            'price'          => $request->price,
            'duration_hours' => $request->duration_hours,
            'max_group_size' => $request->max_group_size,
            'meeting_point'  => $request->meeting_point,
            'tour_guide_id'  => $request->tour_guide_id ?: null,
            'spots_included' => $request->spots_included ?? [],
            'is_active'      => $request->has('is_active'),
        ]);

        return back()->with('success', 'Package updated successfully.');
    }

    public function archivePackage($id)
    {
        TourPackage::findOrFail($id)->update(['is_archived' => true]);
        return back()->with('success', 'Package archived.');
    }

    // ── Salary Requests ───────────────────────────────────────
    public function salary()
    {
        $requests = SalaryRequest::with('items.tourGuide')
            ->orderByDesc('year')->orderByDesc('month')->get();

        $guides = User::where('role', 'tour_guide')->where('is_active', true)->get();

        return view('admin.tourguides.salary', compact('requests', 'guides'));
    }

    public function generateSalary(Request $request)
    {
        $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year'  => 'required|integer|min:2020',
        ]);

        $existing = SalaryRequest::where('month', $request->month)
            ->where('year', $request->year)->first();

        if ($existing) {
            return back()->with('error', 'Salary request for this month already exists.');
        }

        $guides = User::where('role', 'tour_guide')->where('is_active', true)->get();
        $items  = [];
        $total  = 0;

        foreach ($guides as $guide) {
            $bookings = TourGuideBooking::where('tour_guide_id', $guide->id)
                ->where('status', 'completed')
                ->whereMonth('booking_date', $request->month)
                ->whereYear('booking_date', $request->year)
                ->get();

            if ($bookings->isEmpty()) continue;

            $earnings = $bookings->sum('total_price');
            $total   += $earnings;

            $items[] = [
                'guide'          => $guide,
                'total_packages' => $bookings->count(),
                'total_earnings' => $earnings,
            ];
        }

        $salaryRequest = SalaryRequest::create([
            'id'           => Str::uuid(),
            'month'        => $request->month,
            'year'         => $request->year,
            'total_guides' => count($items),
            'total_amount' => $total,
            'status'       => 'draft',
            'created_by'   => auth()->id(),
            'notes'        => $request->notes,
        ]);

        foreach ($items as $item) {
            DB::table('salary_request_items')->insert([
                'id'                => Str::uuid(),
                'salary_request_id' => $salaryRequest->id,
                'tour_guide_id'     => $item['guide']->id,
                'total_packages'    => $item['total_packages'],
                'total_earnings'    => $item['total_earnings'],
                'is_paid'           => false,
                'created_at'        => now(),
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
        DB::table('salary_request_items')
            ->where('id', $itemId)
            ->update([
                'is_paid'    => true,
                'paid_at'    => now(),
            ]);

        return back()->with('success', 'Tour guide marked as paid.');
    }

    // ── Ratings ───────────────────────────────────────────────
    public function ratings()
    {
        $ratings = TourGuideRating::with('tourist', 'booking.package', 'booking.tourGuide')
            ->whereHas('booking')
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('admin.tourguides.ratings', compact('ratings'));
    }
}