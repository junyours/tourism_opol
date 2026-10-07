<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TourGuideBooking;
use App\Models\TourGuideRating;
use App\Models\SalaryRequest;
use App\Models\Package;
use App\Models\TouristAttraction;
use App\Support\AttractionRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;

class TourGuideController extends Controller
{

    // ── Shared: this ONE guide's real earnings for a period ──────
    // Matches the mobile app's own "Salary & Earnings" screen and the
    // admin Reports > Salary/Earnings page EXACTLY, so a guide's payroll
    // number can never disagree across the three places it's shown:
    //   - Salary: 20% of a PACKAGE's price (paid in full through the app).
    //   - Earning: a CUSTOM tour's itinerary charge (total_price minus its
    //     approved/completed add-on services' own cost — those belong to
    //     their providers, not the guide).
    // month=0/year=0 means "no filter on that field" (used for all-time).
    private function computeGuideEarningsBreakdown(string $guideId, int $month = 0, int $year = 0, bool $withDetails = false): array
    {
        $bookings = TourGuideBooking::where('tour_guide_id', $guideId)
            ->where('status', 'completed')
            ->whereIn('booking_type', ['package', 'custom'])
            ->when($month > 0, fn($q) => $q->whereMonth('booking_date', $month))
            ->when($year > 0, fn($q) => $q->whereYear('booking_date', $year))
            ->when($withDetails, fn($q) => $q->with(['tourist', 'package']))
            ->orderBy('booking_date')
            ->get();

        $salary = $earning = $inSystem = $onHand = 0.0;
        $packageSales = $salaryRemaining = $servicesTotal = 0.0;
        $packageCount = $customCount = 0;
        $rows = [];

        // What each custom booking actually IS (its places, day by day) —
        // looked up once for the whole set, not once per booking.
        $placeInfo = $withDetails ? $this->customBookingPlaces($bookings) : [];

        foreach ($bookings as $b) {
            // One calculation per booking — the monthly totals below are just
            // these same per-booking figures added up, so the totals and the
            // expandable detail can never disagree with each other.
            $d = $this->guideBookingBreakdown($b, $withDetails, $placeInfo[$b->id] ?? null);

            if ($b->booking_type === 'package') {
                $packageCount++;
                $salary          += $d['salary'];
                $salaryRemaining += $d['remaining'];
                $packageSales    += $d['total_price'];
            } else {
                $customCount++;
                $earning       += $d['earning'];
                $inSystem      += $d['in_system'];
                $onHand        += $d['on_hand'];
                $servicesTotal += $d['services_total'];
            }

            if ($withDetails) $rows[] = $d;
        }

        $result = [
            'tours_completed'   => $bookings->count(),
            'salary'            => round($salary, 2),
            'earning'           => round($earning, 2),
            'total'             => round($salary + $earning, 2),
            'package_sales'     => round($packageSales, 2),
            'salary_remaining'  => round($salaryRemaining, 2),
            'earning_in_system' => round($inSystem, 2),
            'earning_on_hand'   => round($onHand, 2),
            'services_total'    => round($servicesTotal, 2),
            'package_count'     => $packageCount,
            'custom_count'      => $customCount,
        ];
        if ($withDetails) $result['bookings'] = $rows;

        return $result;
    }

    // ONE booking's real numbers:
    //   - Package: guide Salary = 20% of the package price; the other 80% is
    //     not part of the guide's pay ("remaining").
    //   - Custom: guide Earning = the itinerary charge (booking total minus
    //     its approved/completed add-on services, which belong to providers).
    //     Custom tours are only 20% paid through the app (the downpayment),
    //     so that Earning splits 20% In-System / 80% On-Hand (collected in
    //     person) — the same split the guide sees on their own phone.
    private function guideBookingBreakdown($b, bool $withDetails = false, ?array $placeInfo = null): array
    {
        $total = (float) $b->total_price;
        $d = ['id' => $b->id, 'booking_type' => $b->booking_type, 'total_price' => round($total, 2)];

        if ($withDetails) {
            $d += [
                'label'        => $this->bookingTypeLabel($b),
                'booking_date' => $b->booking_date ? \Carbon\Carbon::parse($b->booking_date)->format('M d, Y') : null,
                'end_date'     => $b->end_date ? \Carbon\Carbon::parse($b->end_date)->format('M d, Y') : null,
                'tourist_name' => $b->tourist->full_name ?? '—',
                'group_size'   => $b->group_size,
            ];
        }

        if ($b->booking_type === 'package') {
            $salary = round($total * 0.20, 2);
            return $d + [
                'salary'    => $salary,
                'remaining' => round($total - $salary, 2),
                'earning'   => 0.0,
            ];
        }

        // Custom tour
        $services = [];
        $servicesRaw = 0.0;
        $rows = \App\Models\BookingServiceStatus::where('booking_id', $b->id)
            ->whereIn('status', ['approved', 'completed'])
            ->get();
        foreach ($rows as $row) {
            $service = \App\Models\Service::find($row->service_id);
            if (!$service) continue;
            $cost = $this->guideEarningsServiceCost($service, $row);
            $servicesRaw += $cost;
            $services[] = ['name' => $service->name, 'amount' => round($cost, 2)];
        }

        $earning  = max(0, round($total - $servicesRaw, 2));
        $inSystem = round($earning * 0.20, 2);
        $onHand   = round($earning - $inSystem, 2);

        $days = 1;
        if ($b->end_date) {
            $days = (int) abs(\Carbon\Carbon::parse($b->booking_date)->startOfDay()->diffInDays(\Carbon\Carbon::parse($b->end_date)->startOfDay())) + 1;
        }

        $custom = $d + [
            'salary'         => 0.0,
            'earning'        => $earning,
            'services_total' => round($servicesRaw, 2),
            'services'       => $services,
            'days'           => $days,
            'rate_per_day'   => $days > 0 ? round($earning / $days, 2) : 0.0,
            'in_system'      => $inSystem,
            'on_hand'        => $onHand,
        ];

        // What this custom booking IS: the places it visits, day by day.
        if ($withDetails) {
            $custom['itinerary'] = $placeInfo['itinerary'] ?? [];
            $custom['places']    = $placeInfo['places'] ?? [];
        }

        return $custom;
    }

    // A custom booking has no package name, so on its own it can only say
    // "Custom Booking". This turns its saved itinerary (which stores only
    // attraction IDs) into the actual place names, day by day, so the panel
    // can show WHAT the booking is. One query covers every booking passed in.
    // Returns [bookingId => ['itinerary' => [{day,date,spots[]}], 'places' => [names]]].
    private function customBookingPlaces($bookings): array
    {
        $custom = [];
        foreach ($bookings as $b) {
            if ($b->booking_type === 'custom') $custom[] = $b;
        }
        if (!$custom) return [];

        $ids = [];
        foreach ($custom as $b) {
            foreach ($this->decodeJsonList($b->itinerary) as $day) {
                if (!is_array($day)) continue;
                foreach ($this->decodeJsonList($day['spot_ids'] ?? []) as $id) $ids[$id] = true;
            }
            foreach ($this->decodeJsonList($b->spot_ids) as $id) $ids[$id] = true;
        }
        $names = $ids
            ? \App\Models\TouristAttraction::whereIn('id', array_keys($ids))->pluck('name', 'id')->all()
            : [];
        $nameOf = fn($id) => $names[$id] ?? 'Unknown Spot';

        $out = [];
        foreach ($custom as $b) {
            $rawDays = array_values(array_filter($this->decodeJsonList($b->itinerary), 'is_array'));
            usort($rawDays, fn($a, $z) => strcmp((string) ($a['date'] ?? ''), (string) ($z['date'] ?? '')));

            $days = [];
            foreach ($rawDays as $i => $day) {
                $days[] = [
                    'day'   => $i + 1,
                    'date'  => !empty($day['date']) ? \Carbon\Carbon::parse($day['date'])->format('M d') : null,
                    'spots' => array_values(array_map($nameOf, $this->decodeJsonList($day['spot_ids'] ?? []))),
                ];
            }

            // Older custom bookings saved a flat list of places, not per-day.
            if (!$days) {
                $flat = array_values(array_map($nameOf, $this->decodeJsonList($b->spot_ids)));
                if ($flat) $days[] = ['day' => null, 'date' => null, 'spots' => $flat];
            }

            $places = [];
            foreach ($days as $day) {
                foreach ($day['spots'] as $n) $places[$n] = true;
            }
            $out[$b->id] = ['itinerary' => $days, 'places' => array_keys($places)];
        }
        return $out;
    }

    // These columns are JSON — an Eloquent model may already hand back an
    // array, or the raw JSON text. Either way, give back a plain array.
    private function decodeJsonList($value): array
    {
        if (is_string($value)) $value = json_decode($value, true);
        return is_array($value) ? $value : [];
    }

    // What to show in the "Booking Type" column: the package's own name for a
    // package booking (unchanged from before), "Custom Booking" for a custom
    // tour — which has no package, so this used to show a blank dash.
    private function bookingTypeLabel($b): string
    {
        return match ($b->booking_type) {
            'custom'       => 'Custom Booking',
            'service_only' => 'Service Booking',
            default        => $b->package->name ?? '—',
        };
    }

    // Same formula as GuideApiController::guideEarningsServiceCost() and
    // ReportController::reportGuideServiceCost() — is_transport is derived
    // from the SERVICE's own base_fare/price_per_km, never read off the
    // row itself (booking_service_statuses has no such column).
    private function guideEarningsServiceCost($service, $row): float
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

    // ── Packages Page ─────────────────────────────────────────
    public function packages()
    {
        $packages = Package::with('creator')
            ->orderByDesc('created_at')
            ->get();

        // Only attractions a tourist could actually visit today (approved,
        // active, not archived) can be picked — a package built on a closed
        // or removed attraction would be unbookable the moment it is saved.
        $spots = AttractionRules::usableQuery()->orderBy('name')->get(['id', 'name']);

        // Attractions already inside a package that have since been closed,
        // archived or un-approved, so the list can warn the admin instead of
        // the package silently turning unbookable.
        $allIds = $packages->flatMap(fn($p) => $this->decodeJsonList($p->spot_ids))->unique()->values()->all();
        $bad    = AttractionRules::problemsFor($allIds);
        $packageSpotIssues = $packages->mapWithKeys(fn($p) => [
            $p->id => collect($this->decodeJsonList($p->spot_ids))
                ->filter(fn($id) => isset($bad[$id]))
                ->map(fn($id) => $bad[$id]['message'])
                ->values()->all(),
        ]);

        return view('admin.tourguides.packages', compact('packages', 'spots', 'packageSpotIssues'));
    }

    public function storePackage(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255',
            'description'   => 'nullable|string',
            'price'         => 'required|numeric|min:0',
            'spot_ids'      => 'required|array|min:1',
            'spot_ids.*'    => 'distinct|exists:tourist_attractions,id',
            'inclusions'    => 'nullable|string',
            'duration_days' => 'required|integer|min:1',
            'max_pax'       => 'nullable|integer|min:1',
            'is_active'     => 'nullable|boolean',
            'image_url'     => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'images.*'      => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
        ], [
            'spot_ids.required' => 'A package needs at least one attraction. Select one or more.',
            'spot_ids.min'      => 'A package needs at least one attraction. Select one or more.',
        ]);

        // Every picked attraction must be usable right now.
        $problems = AttractionRules::problemsFor($request->spot_ids);
        if ($problems) {
            return response()->json([
                'success' => false,
                'message' => AttractionRules::summary($problems),
                'errors'  => ['spot_ids' => array_column($problems, 'message')],
            ], 422);
        }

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
            'spot_ids'      => 'required|array|min:1',
            'spot_ids.*'    => 'distinct|exists:tourist_attractions,id',
            'inclusions'    => 'nullable|string',
            'duration_days' => 'required|integer|min:1',
            'max_pax'       => 'nullable|integer|min:1',
            'is_active'     => 'nullable|boolean',
            'image_url'     => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'images.*'      => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
        ], [
            'spot_ids.required' => 'A package needs at least one attraction. Select one or more.',
            'spot_ids.min'      => 'A package needs at least one attraction. Select one or more.',
        ]);

        // Attractions the package already had are kept even if they have
        // since closed (so the quick Active/Inactive toggle still works);
        // anything NEWLY added must be usable, and at least one usable
        // attraction must remain.
        $existing = $this->decodeJsonList($package->spot_ids);
        $problems = AttractionRules::problemsFor($request->spot_ids);
        $newBad   = array_diff_key($problems, array_flip($existing));
        if ($newBad) {
            return response()->json([
                'success' => false,
                'message' => AttractionRules::summary($newBad),
                'errors'  => ['spot_ids' => array_column($newBad, 'message')],
            ], 422);
        }
        // Switching a package OFF is always allowed, even when all of its
        // attractions are closed — only an ACTIVE package needs a usable one.
        if ($request->boolean('is_active') && count(array_diff($request->spot_ids, array_keys($problems))) < 1) {
            return response()->json([
                'success' => false,
                'message' => 'A package needs at least one available attraction.',
                'errors'  => ['spot_ids' => ['A package needs at least one available attraction. Every attraction selected is currently closed or removed.']],
            ], 422);
        }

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

            // FIX: was a raw SUM(total_price) — the WHOLE booking amount, not the
            // guide's actual cut. Replaced with the same 20%-package /
            // custom-itinerary-split formula the mobile app and admin Reports
            // page both use, so this figure can never disagree with either.
            $breakdown = $this->computeGuideEarningsBreakdown($guide->id, now()->month, now()->year);
            $guide->this_month_salary   = $breakdown['salary'];
            $guide->this_month_earning  = $breakdown['earning'];
            $guide->this_month_earnings = $breakdown['total'];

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

        // FIX: was a raw SUM(total_price) — see computeGuideEarningsBreakdown()
        // docblock for why that overstates a guide's real cut.
        $allTimeBreakdown  = $this->computeGuideEarningsBreakdown($id, 0, 0);
        $totalEarnings     = $allTimeBreakdown['total'];
        $totalSalary       = $allTimeBreakdown['salary'];
        $totalEarningOnly  = $allTimeBreakdown['earning'];

        // FIX: previously counted the already-limit(20) bookings
        // collection instead of the real total — any guide with more
        // than 20 bookings showed a wrong (capped-at-20) stat here.
        $totalBookings = TourGuideBooking::where('tour_guide_id', $id)->count();

        // Which (year, month) pairs actually have a completed package/custom
        // tour — the corrected breakdown is computed separately, per period,
        // for each one (a raw GROUP BY SUM can't apply the itinerary-minus-
        // services formula, which needs its own per-booking service lookup).
        $periods = TourGuideBooking::where('tour_guide_id', $id)
            ->where('status', 'completed')
            ->whereIn('booking_type', ['package', 'custom'])
            ->selectRaw('YEAR(booking_date) as year, MONTH(booking_date) as month')
            ->groupByRaw('YEAR(booking_date), MONTH(booking_date)')
            ->orderByRaw('YEAR(booking_date) DESC, MONTH(booking_date) DESC')
            ->limit(12)
            ->get();

        $monthlyStats = $periods->map(function ($p) use ($id) {
            $breakdown = $this->computeGuideEarningsBreakdown($id, (int) $p->month, (int) $p->year, true);

            $salaryItem = DB::table('salary_request_items as si')
                ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
                ->where('si.tour_guide_id', $id)
                ->where('sr.month', $p->month)
                ->where('sr.year', $p->year)
                ->select('si.is_paid', 'si.paid_at')
                ->first();

            return (object) [
                'year'           => $p->year,
                'month'          => $p->month,
                'total_bookings' => $breakdown['tours_completed'],
                'salary'         => $breakdown['salary'],
                'earning'        => $breakdown['earning'],
                'total_earnings' => $breakdown['total'],
                'package_sales'     => $breakdown['package_sales'],
                'salary_remaining'  => $breakdown['salary_remaining'],
                'earning_in_system' => $breakdown['earning_in_system'],
                'earning_on_hand'   => $breakdown['earning_on_hand'],
                'services_total'    => $breakdown['services_total'],
                'package_count'     => $breakdown['package_count'],
                'custom_count'      => $breakdown['custom_count'],
                'bookings'          => $breakdown['bookings'],
                'is_paid'        => $salaryItem?->is_paid ?? false,
                'paid_at'        => $salaryItem?->paid_at ?? null,
                'month_name'     => Carbon::create($p->year, $p->month)->format('F Y'),
            ];
        });

        // ratings/bookings are no longer included here — see
        // guideRatingsJson()/guideBookingsJson() below, which now serve
        // them paginated + searchable via their own dedicated requests.
        return response()->json([
            'guide'          => $guide,
            'avg_rating'     => $avgRating,
            'total_earnings' => $totalEarnings,
            'total_salary'   => $totalSalary,
            'total_earning'  => $totalEarningOnly,
            // Everything the all-time Earnings Summary card shows
            'all_time'       => $allTimeBreakdown,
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
                'package_name' => $this->bookingTypeLabel($r->booking),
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
                // A custom tour has no package to match against, so searching
                // "custom" would otherwise never find it.
                if (strlen($term) >= 3 && stripos('custom booking', $term) !== false) {
                    $q->orWhere('booking_type', 'custom');
                }
            });
        }

        $bookings = $query->orderByDesc('booking_date')->paginate(5);

        // For custom bookings: the place names, so the table can say what
        // the booking is instead of just "Custom Booking".
        $placeInfo = $this->customBookingPlaces($bookings->items());

        return response()->json([
            'data' => collect($bookings->items())->map(fn($b) => [
                'tourist_name' => $b->tourist->full_name ?? '—',
                'places'       => $placeInfo[$b->id]['places'] ?? [],
                'package_name' => $b->package->name ?? '—',
                // 'Custom Booking' for a custom tour (it has no package, so
                // package_name above is just a dash for those).
                'booking_type' => $b->booking_type,
                'booking_label' => $this->bookingTypeLabel($b),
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
            // FIX: was $bookings->sum('total_price') — the whole booking
            // amount, not the guide's actual 20%/itinerary cut. This is the
            // number admins actually pay guides against, so it's the most
            // important place this was wrong.
            $breakdown = $this->computeGuideEarningsBreakdown($guide->id, $request->month, $request->year);
            if ($breakdown['tours_completed'] === 0) continue;

            $total += $breakdown['total'];

            $items[] = [
                'guide'          => $guide,
                'total_bookings' => $breakdown['tours_completed'],
                'total_earnings' => $breakdown['total'],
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
            // FIX: this insert wrote to 'total_bookings', but the real column
            // (per the actual database schema) is named 'total_packages' —
            // this would throw "Unknown column 'total_bookings'" the moment
            // this ran. Pre-existing bug, unrelated to the earnings-formula
            // fix above; just never triggered because Generate Salary
            // Request had apparently never been run against this schema yet.
            DB::table('salary_request_items')->insert([
                'id'                => Str::uuid(),
                'salary_request_id' => $salaryRequest->id,
                'tour_guide_id'     => $item['guide']->id,
                'total_packages'    => $item['total_bookings'],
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