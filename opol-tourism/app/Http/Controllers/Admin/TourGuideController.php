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
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class TourGuideController extends Controller
{
    // Per-request lookup caches, so a screen that works out many guides /
    // months at once loads each booking's service rows and each service ONCE
    // instead of once per booking (this was the main source of slowness).
    private array $statusRowsCache = [];   // bookingId => Collection<BookingServiceStatus> (approved/completed)
    private array $serviceCache    = [];   // serviceId => Service|null
    private array $spotNameCache   = [];   // spotId    => name

    private static ?ImageManager $imgManager = null;

    private function imageManager(): ImageManager
    {
        return self::$imgManager ??= new ImageManager(new Driver());
    }

    // Saves an uploaded photo resized (max 1200 px wide, JPEG) instead of the
    // raw multi-MB original — these images are shown on phones, so a smaller
    // file means faster screens. Falls back to the plain upload on any problem.
    private function storeResizedImage($file, string $dir, int $width = 1200, int $quality = 75): string
    {
        try {
            $path = $dir . '/' . Str::uuid() . '.jpg';
            $img  = $this->imageManager()->read($file)->scaleDown(width: $width);
            Storage::disk('public')->put($path, $img->toJpeg($quality));
            return $path;
        } catch (\Throwable $e) {
            return $file->store($dir, 'public');
        }
    }

    // Load, in 2 queries, everything the custom-booking earnings maths needs
    // for a whole set of bookings.
    private function warmEarningsCaches($bookings): void
    {
        $customIds = [];
        foreach ($bookings as $b) {
            if ($b->booking_type === 'custom' && !array_key_exists($b->id, $this->statusRowsCache)) {
                $customIds[] = $b->id;
            }
        }
        if (!$customIds) return;

        $rows = \App\Models\BookingServiceStatus::whereIn('booking_id', $customIds)
            ->whereIn('status', ['approved', 'completed'])
            ->get()->groupBy('booking_id');

        $serviceIds = [];
        foreach ($customIds as $id) {
            $group = $rows->get($id, collect());
            $this->statusRowsCache[$id] = $group;
            foreach ($group as $r) {
                if (!array_key_exists($r->service_id, $this->serviceCache)) $serviceIds[$r->service_id] = true;
            }
        }
        if ($serviceIds) {
            $found = \App\Models\Service::whereIn('id', array_keys($serviceIds))->get()->keyBy('id');
            foreach (array_keys($serviceIds) as $sid) {
                $this->serviceCache[$sid] = $found->get($sid);
            }
        }
    }

    private function statusRowsFor(string $bookingId)
    {
        return $this->statusRowsCache[$bookingId] ??= \App\Models\BookingServiceStatus::where('booking_id', $bookingId)
            ->whereIn('status', ['approved', 'completed'])->get();
    }

    private function serviceFor($serviceId)
    {
        if (!array_key_exists($serviceId, $this->serviceCache)) {
            $this->serviceCache[$serviceId] = \App\Models\Service::find($serviceId);
        }
        return $this->serviceCache[$serviceId];
    }

    // ── Shared: this ONE guide's real earnings for a period ──────
    // Matches the mobile app's own "Salary & Earnings" screen and the
    // admin Reports > Salary/Earnings page EXACTLY, so a guide's payroll
    // number can never disagree across the three places it's shown:
    //   - Salary: 20% of a PACKAGE's price (paid in full through the app).
    //   - Earning: a CUSTOM tour's itinerary charge (total_price minus its
    //     approved/completed add-on services' own cost — those belong to
    //     their providers, not the guide).
    // month=0/year=0 means "no filter on that field" (used for all-time).
    private function computeGuideEarningsBreakdown(string $guideId, int $month = 0, int $year = 0, bool $withDetails = false, $prefetched = null): array
    {
        // $prefetched: the caller already loaded this guide's completed
        // package/custom bookings for exactly this period (sorted by date), so
        // no extra query is needed here.
        if ($prefetched !== null) {
            $bookings = $prefetched;
        } else {
            $q = TourGuideBooking::where('tour_guide_id', $guideId)
                ->where('status', 'completed')
                ->whereIn('booking_type', ['package', 'custom']);

            if ($month > 0 && $year > 0) {
                // A date range the index can use (YEAR()/MONTH() cannot).
                $start = Carbon::create($year, $month, 1)->startOfMonth();
                $q->whereBetween('booking_date', [$start->toDateTimeString(), $start->copy()->endOfMonth()->toDateTimeString()]);
            } else {
                $q->when($month > 0, fn($x) => $x->whereMonth('booking_date', $month))
                  ->when($year > 0, fn($x) => $x->whereYear('booking_date', $year));
            }

            $bookings = $q->when($withDetails, fn($x) => $x->with(['tourist', 'package']))
                ->orderBy('booking_date')
                ->get();
        }

        $this->warmEarningsCaches($bookings);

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
        $rows = $this->statusRowsFor($b->id);
        foreach ($rows as $row) {
            $service = $this->serviceFor($row->service_id);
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
        // Only look up names we have not already loaded during this request.
        $missing = array_values(array_filter(array_keys($ids), fn($id) => !array_key_exists($id, $this->spotNameCache)));
        if ($missing) {
            $found = \App\Models\TouristAttraction::whereIn('id', $missing)->pluck('name', 'id')->all();
            foreach ($missing as $id) $this->spotNameCache[$id] = $found[$id] ?? null;
        }
        $nameOf = fn($id) => $this->spotNameCache[$id] ?? 'Unknown Spot';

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
                $imageUrl = $this->storeResizedImage($request->file('image_url'), 'packages');
            }

            $galleryImages = [];
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $file) {
                    if ($file->isValid()) {
                        $galleryImages[] = $this->storeResizedImage($file, 'packages/gallery', 1000);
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
                $imageUrl = $this->storeResizedImage($request->file('image_url'), 'packages');
            }

            $galleryImages = $package->images ?? [];
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $file) {
                    if ($file->isValid()) {
                        $galleryImages[] = $this->storeResizedImage($file, 'packages/gallery', 1000);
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

        // The page of guides used to cost ~5 queries PER guide plus a per-booking
        // lookup inside the earnings maths. Everything below is now loaded once
        // for the whole page.
        $pageGuides = $paginated->items();
        $guideIds   = collect($pageGuides)->pluck('id')->all();

        $statusCounts = $guideIds
            ? TourGuideBooking::whereIn('tour_guide_id', $guideIds)
                ->whereIn('status', ['completed', 'pending'])
                ->selectRaw('tour_guide_id, status, COUNT(*) as c')
                ->groupBy('tour_guide_id', 'status')->get()
                ->groupBy('tour_guide_id')
            : collect();

        $ratingFk = (new TourGuideRating)->booking()->getForeignKeyName();
        $ratingAvgs = $guideIds
            ? TourGuideRating::query()
                ->join((new TourGuideBooking)->getTable() . ' as tgb', 'tgb.id', '=', (new TourGuideRating)->getTable() . '.' . $ratingFk)
                ->whereIn('tgb.tour_guide_id', $guideIds)
                ->groupBy('tgb.tour_guide_id')
                ->selectRaw('tgb.tour_guide_id as gid, AVG(' . (new TourGuideRating)->getTable() . '.rating) as avg_rating')
                ->pluck('avg_rating', 'gid')
            : collect();

        // This month's completed package/custom bookings for ALL guides on the page: one query.
        $monthStart = now()->startOfMonth();
        $monthBookings = $guideIds
            ? TourGuideBooking::whereIn('tour_guide_id', $guideIds)
                ->where('status', 'completed')
                ->whereIn('booking_type', ['package', 'custom'])
                ->whereBetween('booking_date', [$monthStart->toDateTimeString(), $monthStart->copy()->endOfMonth()->toDateTimeString()])
                ->orderBy('booking_date')->get()
                ->groupBy('tour_guide_id')
            : collect();
        $this->warmEarningsCaches($monthBookings->flatten(1));

        $guides = collect($pageGuides)->map(function ($guide) use ($statusCounts, $ratingAvgs, $monthBookings) {
            $sc = $statusCounts->get($guide->id, collect());
            $guide->total_bookings   = (int) ($sc->firstWhere('status', 'completed')->c ?? 0);
            $guide->pending_bookings = (int) ($sc->firstWhere('status', 'pending')->c ?? 0);
            $guide->average_rating   = round((float) ($ratingAvgs[$guide->id] ?? 0), 1);

            // FIX: was a raw SUM(total_price) — the WHOLE booking amount, not the
            // guide's actual cut. Replaced with the same 20%-package /
            // custom-itinerary-split formula the mobile app and admin Reports
            // page both use, so this figure can never disagree with either.
            $breakdown = $this->computeGuideEarningsBreakdown(
                $guide->id, now()->month, now()->year, false, $monthBookings->get($guide->id, collect())
            );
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

        $ratingFk = (new TourGuideRating)->booking()->getForeignKeyName();
        $ratingTbl = (new TourGuideRating)->getTable();
        $avgRating = round((float) (TourGuideRating::query()
            ->join((new TourGuideBooking)->getTable() . ' as tgb', 'tgb.id', '=', $ratingTbl . '.' . $ratingFk)
            ->where('tgb.tour_guide_id', $id)
            ->avg($ratingTbl . '.rating') ?? 0), 1);

        $totalBookings = TourGuideBooking::where('tour_guide_id', $id)->count();

        // Every completed package/custom tour this guide has ever done, loaded
        // ONCE (with the tourist and package the detail rows show). The all-time
        // totals and each month's breakdown below are all worked out from this
        // one list in memory. Before, each of up to 12 months re-queried the
        // bookings and then looked up every booking's services one by one.
        $allDone = TourGuideBooking::where('tour_guide_id', $id)
            ->where('status', 'completed')
            ->whereIn('booking_type', ['package', 'custom'])
            ->with(['tourist', 'package'])
            ->orderBy('booking_date')
            ->get();

        $allTimeBreakdown  = $this->computeGuideEarningsBreakdown($id, 0, 0, false, $allDone);
        $totalEarnings     = $allTimeBreakdown['total'];
        $totalSalary       = $allTimeBreakdown['salary'];
        $totalEarningOnly  = $allTimeBreakdown['earning'];

        // Group by (year, month), newest first, keep the latest 12 — same as before.
        $byPeriod = $allDone->groupBy(fn($b) => Carbon::parse($b->booking_date)->format('Y-m'))
            ->sortKeysDesc()->take(12);

        // Salary-paid flags for all those months in ONE query (was one per month).
        $salaryItems = DB::table('salary_request_items as si')
            ->join('salary_requests as sr', 'si.salary_request_id', '=', 'sr.id')
            ->where('si.tour_guide_id', $id)
            ->select('sr.year', 'sr.month', 'si.is_paid', 'si.paid_at')
            ->get()
            ->keyBy(fn($r) => sprintf('%04d-%02d', $r->year, $r->month));

        $monthlyStats = $byPeriod->map(function ($bookings, $key) use ($id, $salaryItems) {
            [$year, $month] = array_map('intval', explode('-', $key));
            $breakdown  = $this->computeGuideEarningsBreakdown($id, $month, $year, true, $bookings->values());
            $salaryItem = $salaryItems->get($key);

            return (object) [
                'year'           => $year,
                'month'          => $month,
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
                'month_name'     => Carbon::create($year, $month)->format('F Y'),
            ];
        })->values();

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

        // All guides' completed bookings for the month in ONE query, instead of
        // one query per guide (plus per-booking service lookups).
        $start = Carbon::create($request->year, $request->month, 1)->startOfMonth();
        $monthBookings = TourGuideBooking::whereIn('tour_guide_id', $guides->pluck('id')->all())
            ->where('status', 'completed')
            ->whereIn('booking_type', ['package', 'custom'])
            ->whereBetween('booking_date', [$start->toDateTimeString(), $start->copy()->endOfMonth()->toDateTimeString()])
            ->orderBy('booking_date')->get()->groupBy('tour_guide_id');

        foreach ($guides as $guide) {
            // FIX: was $bookings->sum('total_price') — the whole booking
            // amount, not the guide's actual 20%/itinerary cut. This is the
            // number admins actually pay guides against, so it's the most
            // important place this was wrong.
            $breakdown = $this->computeGuideEarningsBreakdown(
                $guide->id, (int) $request->month, (int) $request->year, false, $monthBookings->get($guide->id, collect())
            );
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
        $query = TourGuideRating::with('tourist', 'booking.tourGuide', 'booking.package')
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