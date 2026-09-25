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
    public function guidesJson(Request $request)
    {
        $query = User::where('role', 'tour_guide')->where('is_archived', false);

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('full_name', 'LIKE', "%{$term}%")
                  ->orWhere('email', 'LIKE', "%{$term}%");
            });
        }

        $paginated = $query->orderBy('full_name')->paginate(10);

        $guides = collect($paginated->items())->map(function ($guide) {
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

        return response()->json([
            'data'         => $guides,
            'current_page' => $paginated->currentPage(),
            'last_page'    => $paginated->lastPage(),
            'total'        => $paginated->total(),
        ]);
    }

    // ── Guide Detail JSON (for modal) ─────────────────────────
    public function guideDetailJson($id)
    {
        $guide = User::where('role', 'tour_guide')->findOrFail($id);

        $avgRating = round(
            TourGuideRating::whereHas('booking', fn($q) => $q->where('tour_guide_id', $id))->avg('rating') ?? 0,
            1
        );

        $totalEarnings = TourGuideBooking::where('tour_guide_id', $id)
            ->where('status', 'completed')
            ->sum('total_price');

        // FIX: previously counted the already-limit(20) bookings
        // collection instead of the real total — any guide with more
        // than 20 bookings showed a wrong (capped-at-20) stat here.
        $totalBookings = TourGuideBooking::where('tour_guide_id', $id)->count();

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

        // ratings/bookings are no longer included here — see
        // guideRatingsJson()/guideBookingsJson() below, which now serve
        // them paginated + searchable via their own dedicated requests.
        return response()->json([
            'guide'          => $guide,
            'avg_rating'     => $avgRating,
            'total_earnings' => $totalEarnings,
            'total_bookings' => $totalBookings,
            'monthly_stats'  => $monthlyStats,
        ]);
    }

    // ── Guide Ratings JSON (paginated + searchable, for the modal) ──
    public function guideRatingsJson(Request $request, $id)
    {
        $query = TourGuideRating::whereHas('booking', fn($q) => $q->where('tour_guide_id', $id))
            ->with('tourist', 'booking.package');

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('comment', 'LIKE', "%{$term}%")
                  ->orWhereHas('tourist', fn($tq) => $tq->where('full_name', 'LIKE', "%{$term}%"));
            });
        }

        $ratings = $query->orderByDesc('created_at')->paginate(5);

        return response()->json([
            'data' => collect($ratings->items())->map(fn($r) => [
                'id'           => $r->id,
                'tourist_name' => $r->tourist->full_name ?? '—',
                'package_name' => $r->booking->package->name ?? '—',
                'rating'       => $r->rating,
                'comment'      => $r->comment,
                'created_at'   => Carbon::parse($r->created_at)->format('M d, Y'),
            ]),
            'current_page' => $ratings->currentPage(),
            'last_page'    => $ratings->lastPage(),
            'total'        => $ratings->total(),
        ]);
    }

    // ── Guide Bookings JSON (paginated + searchable, for the modal) ──
    public function guideBookingsJson(Request $request, $id)
    {
        $query = TourGuideBooking::where('tour_guide_id', $id)->with(['tourist', 'package']);

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->whereHas('tourist', fn($tq) => $tq->where('full_name', 'LIKE', "%{$term}%"))
                  ->orWhereHas('package', fn($pq) => $pq->where('name', 'LIKE', "%{$term}%"));
            });
        }

        $bookings = $query->orderByDesc('booking_date')->paginate(5);

        return response()->json([
            'data' => collect($bookings->items())->map(fn($b) => [
                'tourist_name' => $b->tourist->full_name ?? '—',
                'package_name' => $b->package->name ?? '—',
                'booking_date' => $b->booking_date?->format('M d, Y'),
                'group_size'   => $b->group_size,
                'total_price'  => $b->total_price,
                'status'       => $b->status,
            ]),
            'current_page' => $bookings->currentPage(),
            'last_page'    => $bookings->lastPage(),
            'total'        => $bookings->total(),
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
    public function ratings(Request $request)
    {
        $query = TourGuideRating::with('tourist', 'booking.tourGuide')
            ->whereHas('booking');

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('comment', 'LIKE', "%{$term}%")
                  ->orWhereHas('tourist', fn($tq) => $tq->where('full_name', 'LIKE', "%{$term}%"))
                  ->orWhereHas('booking.tourGuide', fn($gq) => $gq->where('full_name', 'LIKE', "%{$term}%"));
            });
        }

        $ratings = $query
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.tourguides.ratings', compact('ratings'));
    }

    // ── DELETE /admin/tour-guides/ratings/{id} ─────────────────
    // Removes a single tour guide rating — lets admin take down an
    // offensive or vulgar review. Same reasoning as
    // ListingController::destroyServiceReview(): a plain delete()
    // rather than a soft-archive, since nothing else referencing
    // TourGuideRating anywhere in this codebase shows it carrying
    // is_archived/deleted_at columns. delete() still respects
    // SoftDeletes automatically if the model does use that trait, so
    // this is safe either way.
    public function destroyRating(Request $request, $id)
    {
        $rating = TourGuideRating::find($id);

        if (!$rating) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Rating not found.'], 404);
            }
            return back()->with('error', 'Rating not found.');
        }

        $rating->delete();

        // FIX: this endpoint is now called two ways — a plain form
        // submit from the standalone ratings.blade.php page (expects a
        // redirect back with a flash message), and fetch() from the
        // guide detail modal in packages.blade.php (expects JSON, same
        // as ListingController::destroyServiceReview()). Returning
        // back() unconditionally meant the modal's fetch() call
        // received a redirect instead of JSON, which its own
        // redirect-following then turned into a second, invalid DELETE
        // request against the current page's own URL.
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Rating deleted successfully.']);
        }

        return back()->with('success', 'Rating deleted successfully.');
    }
}