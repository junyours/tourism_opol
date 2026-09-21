<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\SalaryRequest;
use App\Models\Package;
use App\Models\TouristAttraction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;

class TourGuideController extends Controller
{
    // ── Packages Page ─────────────────────────────────────────
    public function packages()
    {
        $packages = Package::with('creator')
            ->orderByDesc('created_at')
            ->get();

        $spots = TouristAttraction::where('is_archived', false)
            ->get(['id', 'name']);

        return view('admin.tourguides.packages', compact('packages', 'spots'));
    }

    public function storePackage(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255',
            'description'   => 'nullable|string',
            'price'         => 'required|numeric|min:0',
            'spot_ids'      => 'nullable|array',
            'spot_ids.*'    => 'exists:tourist_attractions,id',
            'inclusions'    => 'nullable|string',
            'duration_days' => 'required|integer|min:1',
            'max_pax'       => 'nullable|integer|min:1',
            // Manual, admin-controlled availability toggle — independent
            // of any attraction's own status (see Package::isAvailable()).
            // Optional here since a brand-new package should default to
            // active unless the admin explicitly unchecks it.
            'is_active'     => 'nullable|boolean',
            'image_url'     => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'images.*'      => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
        ]);

        try {
            $imageUrl = null;
            if ($request->hasFile('image_url')) {
                $imageUrl = $request->file('image_url')->store('packages', 'public');
            }

            $galleryImages = [];
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $file) {
                    if ($file->isValid()) {
                        $galleryImages[] = $file->store('packages/gallery', 'public');
                    }
                }
            }

            Package::create([
                'id'            => Str::uuid(),
                'name'          => $request->name,
                'description'   => $request->description,
                'price'         => $request->price,
                'image_url'     => $imageUrl,
                'images'        => !empty($galleryImages) ? $galleryImages : null,
                'spot_ids'      => $request->spot_ids ?? [],
                'inclusions'    => $request->inclusions,
                'duration_days' => $request->duration_days,
                'max_pax'       => $request->max_pax,
                'is_archived'   => false,
                // Defaults true when the field isn't sent at all (e.g. a
                // plain HTML checkbox that's simply absent when unchecked),
                // same convention as the attraction's own is_active default.
                'is_active'     => $request->has('is_active') ? $request->boolean('is_active') : true,
                'created_by'    => auth()->id(),
            ]);

            return response()->json(['success' => true, 'message' => 'Package created successfully.']);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to create package: ' . $e->getMessage()], 500);
        }
    }

    public function updatePackage(Request $request, $id)
    {
        $package = Package::findOrFail($id);

        $request->validate([
            'name'          => 'required|string|max:255',
            'description'   => 'nullable|string',
            'price'         => 'required|numeric|min:0',
            'spot_ids'      => 'nullable|array',
            'spot_ids.*'    => 'exists:tourist_attractions,id',
            'inclusions'    => 'nullable|string',
            'duration_days' => 'required|integer|min:1',
            'max_pax'       => 'nullable|integer|min:1',
            'is_active'     => 'nullable|boolean',
            'image_url'     => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'images.*'      => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
        ]);

        try {
            $imageUrl = $package->image_url;
            if ($request->hasFile('image_url')) {
                if ($imageUrl) Storage::disk('public')->delete($imageUrl);
                $imageUrl = $request->file('image_url')->store('packages', 'public');
            }

            $galleryImages = $package->images ?? [];
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $file) {
                    if ($file->isValid()) {
                        $galleryImages[] = $file->store('packages/gallery', 'public');
                    }
                }
            }

            $package->update([
                'name'          => $request->name,
                'description'   => $request->description,
                'price'         => $request->price,
                'image_url'     => $imageUrl,
                'images'        => !empty($galleryImages) ? $galleryImages : null,
                'spot_ids'      => $request->spot_ids ?? [],
                'inclusions'    => $request->inclusions,
                'duration_days' => $request->duration_days,
                'max_pax'       => $request->max_pax,
                // Unlike storePackage(), an absent field here means the
                // admin unchecked an existing toggle (an edit form always
                // submits every field it renders) — so on update we take
                // the absence itself as false, not as "leave unchanged".
                'is_active'     => $request->boolean('is_active'),
            ]);

            return response()->json(['success' => true, 'message' => 'Package updated successfully.']);

        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to update package: ' . $e->getMessage()], 500);
        }
    }

    public function archivePackage($id)
    {
        try {
            Package::findOrFail($id)->update(['is_archived' => true]);
            return redirect()->route('admin.tourguides.packages')
                ->with('success', 'Package archived successfully.');
        } catch (\Exception $e) {
            return redirect()->route('admin.tourguides.packages')
                ->with('error', 'Failed to archive package: ' . $e->getMessage());
        }
    }

    public function restorePackage($id)
    {
        try {
            Package::findOrFail($id)->update(['is_archived' => false]);
            return redirect()->route('admin.tourguides.packages')
                ->with('success', 'Package restored successfully.');
        } catch (\Exception $e) {
            return redirect()->route('admin.tourguides.packages')
                ->with('error', 'Failed to restore package: ' . $e->getMessage());
        }
    }

    // ── Tour Guides JSON (for modal) ──────────────────────────
    public function guidesJson()
    {
        $guides = User::where('role', 'tour_guide')
            ->where('is_archived', false)
            ->get()
            ->map(function ($guide) {
                $guide->total_bookings = TourGuideBooking::where('tour_guide_id', $guide->id)
                    ->where('status', 'completed')->count();

                $guide->pending_bookings = TourGuideBooking::where('tour_guide_id', $guide->id)
                    ->where('status', 'pending')->count();

                $guide->average_rating = round(
                    TourGuideRating::whereHas('booking', fn($q) =>
                        $q->where('tour_guide_id', $guide->id)
                    )->avg('rating') ?? 0, 1
                );

                $guide->this_month_earnings = TourGuideBooking::where('tour_guide_id', $guide->id)
                    ->where('status', 'completed')
                    ->whereMonth('booking_date', now()->month)
                    ->whereYear('booking_date', now()->year)
                    ->sum('total_price');

                return $guide;
            });

        return response()->json($guides);
    }

    // ── Guide Detail JSON (for modal) ─────────────────────────
    public function guideDetailJson($id)
    {
        $guide = User::where('role', 'tour_guide')->findOrFail($id);

        $ratings = TourGuideRating::whereHas('booking', fn($q) =>
                $q->where('tour_guide_id', $id)
            )
            ->with('tourist', 'booking.package')
            ->orderByDesc('created_at')
            ->get();

        $bookings = TourGuideBooking::where('tour_guide_id', $id)
            ->with(['tourist', 'package'])
            ->orderByDesc('booking_date')
            ->limit(20)
            ->get();

        $avgRating     = round($ratings->avg('rating') ?? 0, 1);
        $totalEarnings = TourGuideBooking::where('tour_guide_id', $id)
            ->where('status', 'completed')
            ->sum('total_price');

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

                $stat->is_paid    = $salaryItem?->is_paid ?? false;
                $stat->paid_at    = $salaryItem?->paid_at ?? null;
                $stat->month_name = Carbon::create($stat->year, $stat->month)->format('F Y');
                return $stat;
            });

        return response()->json([
            'guide'          => $guide,
            'avg_rating'     => $avgRating,
            'total_earnings' => $totalEarnings,
            'total_bookings' => $bookings->count(),
            'ratings'        => $ratings->take(10)->map(fn($r) => [
                'tourist_name' => $r->tourist->full_name ?? '—',
                'package_name' => $r->booking->package->name ?? '—',
                'rating'       => $r->rating,
                'comment'      => $r->comment,
                'created_at'   => Carbon::parse($r->created_at)->format('M d, Y'),
            ]),
            'bookings'       => $bookings->map(fn($b) => [
                'tourist_name' => $b->tourist->full_name ?? '—',
                'package_name' => $b->package->name ?? '—',
                'booking_date' => $b->booking_date?->format('M d, Y'),
                'group_size'   => $b->group_size,
                'total_price'  => $b->total_price,
                'status'       => $b->status,
            ]),
            'monthly_stats'  => $monthlyStats,
        ]);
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
                'total_bookings' => $bookings->count(),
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
                'total_bookings'    => $item['total_bookings'],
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
            ->update(['is_paid' => true, 'paid_at' => now()]);

        return back()->with('success', 'Tour guide marked as paid.');
    }

    // ── Ratings ───────────────────────────────────────────────
    public function ratings()
    {
        $ratings = TourGuideRating::with('tourist', 'booking.tourGuide')
            ->whereHas('booking')
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('admin.tourguides.ratings', compact('ratings'));
    }
}