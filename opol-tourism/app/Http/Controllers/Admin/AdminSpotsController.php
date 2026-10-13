<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TouristAttraction;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Models\Amenity;
use App\Models\Activity;

class AdminSpotsController extends Controller
{
    private static ?bool $hasCountryCol = null;

    private function hasCountryColumn(): bool
    {
        return self::$hasCountryCol ??= Cache::rememberForever(
            'schema:visit_history.country',
            fn () => Schema::hasColumn('visit_history', 'country')
        );
    }

    private function imageManager(): ImageManager
    {
        static $m = null;
        return $m ??= new ImageManager(new Driver());
    }

    // Dropdown lists change rarely; cache briefly and bust on write.
    private function barangayOptions()
    {
        return Cache::remember('opts:barangays', 600, fn () =>
            DB::table('barangays')->where('is_active', true)->orderBy('display_order')->get(['id', 'name']));
    }

    private function spotCategories(bool $activeOnly)
    {
        return Cache::remember('opts:spot-cats:' . (int) $activeOnly, 600, fn () =>
            Category::where('type', 'tourist_spot')
                ->when($activeOnly, fn ($q) => $q->where('is_active', true))
                ->orderBy('name')->get());
    }

    private function amenityOptions()
    {
        return Cache::remember('opts:amenities', 300, fn () => Amenity::active()->ordered()->get());
    }

    private function activityOptions()
    {
        return Cache::remember('opts:activities', 300, fn () => Activity::active()->ordered()->get());
    }

    private function flushSpotCache(): void
    {
        Cache::forget('spots:index_summary');
        Cache::forget('spots:live_visits');
    }

    private function getImageUrl($path)
    {
        if (!$path) return null;
        if (filter_var($path, FILTER_VALIDATE_URL)) return $path;
        return asset('storage/' . ltrim($path, '/'));
    }

    private function toStoragePath(?string $url): ?string
    {
        if (!$url) return null;
        if (!str_starts_with($url, 'http')) return ltrim($url, '/');
        $storageUrl = rtrim(asset('storage'), '/') . '/';
        if (str_starts_with($url, $storageUrl)) {
            return substr($url, strlen($storageUrl));
        }
        return ltrim(parse_url($url, PHP_URL_PATH), '/storage/');
    }

    public function index(Request $request)
    {
        if ($request->filled('live_visits') && $request->wantsJson()) {
            // Polled every 30 s per open tab: cache 15 s so many tabs = one query.
            return response()->json(Cache::remember('spots:live_visits', 15, function () {
                $spotVisits = DB::table('visit_history')
                    ->select('tourist_spot_id', DB::raw('COUNT(*) as count'))
                    ->groupBy('tourist_spot_id')
                    ->pluck('count', 'tourist_spot_id');
                return ['totalVisits' => (int) $spotVisits->sum(), 'spotVisits' => $spotVisits];
            }));
        }

        $query = TouristAttraction::with(['category', 'creator', 'barangay'])
            ->select('tourist_attractions.*')
            ->selectSub(
                DB::table('visit_history')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('tourist_spot_id', 'tourist_attractions.id'),
                'visits_count'
            )
            ->selectSub(
                DB::table('reviews')
                    ->selectRaw('AVG(rating)')
                    ->whereColumn('tourist_spot_id', 'tourist_attractions.id'),
                'rating_avg'
            )
            ->where('is_archived', false);

        if ($request->filled('search'))      $query->search($request->search);
        if ($request->filled('category'))    $query->where('category_id', $request->category);
        if ($request->filled('barangay_id')) $query->where('barangay_id', $request->barangay_id);
        if ($request->filled('status')) {
            if ($request->status === 'active')       $query->where('is_active', true);
            elseif ($request->status === 'inactive') $query->where('is_active', false);
        }

        $spots = $query->orderBy('created_at', 'desc')->paginate(15);
        foreach ($spots as $spot) {
            $spot->image_url = $this->getImageUrl($spot->image_url);
        }

        $categories = Category::where('type', 'tourist_spot')->orderBy('name')->get();
        $barangays  = $this->barangayOptions();

        // Header cards: identical for every filter/page, so cache 60 s.
        $summary = Cache::remember('spots:index_summary', 60, function () {
            // 4 counts -> 1 query
            $c = TouristAttraction::selectRaw(
                "SUM(is_archived = 0) as total,
                 SUM(is_archived = 0 AND status = 'approved') as approved,
                 SUM(is_archived = 0 AND status = 'pending') as pending,
                 SUM(is_archived = 1) as archived"
            )->first();

            // visits / avg rating / review count -> 1 query on reviews, 1 on visits
            $r = DB::table('reviews')->selectRaw('COUNT(*) as n, AVG(rating) as a')->first();

            // Top spot by visits: aggregate visit_history once, take the top row,
            // instead of joining every spot to every visit.
            $topVisit = DB::table('visit_history as vh')
                ->join('tourist_attractions as t', 't.id', '=', 'vh.tourist_spot_id')
                ->where('t.is_archived', false)
                ->groupBy('t.id', 't.name')
                ->orderByRaw('COUNT(*) DESC')
                ->select('t.id', 't.name', DB::raw('COUNT(*) as visits_count'))
                ->first();

            $topRated = DB::table('reviews as rv')
                ->join('tourist_attractions as t', 't.id', '=', 'rv.tourist_spot_id')
                ->where('t.is_archived', false)
                ->groupBy('t.id', 't.name')
                ->orderByRaw('AVG(rv.rating) DESC')
                ->select('t.id', 't.name', DB::raw('AVG(rv.rating) as average_rating'))
                ->first();

            return [
                'stats' => [
                    'total'    => (int) $c->total,
                    'approved' => (int) $c->approved,
                    'pending'  => (int) $c->pending,
                    'archived' => (int) $c->archived,
                ],
                'totalVisits'      => DB::table('visit_history')->count(),
                'totalReviews'     => (int) $r->n,
                'averageRating'    => (float) ($r->a ?? 0),
                'mostPopularSpot'  => $topVisit,
                'highestRatedSpot' => $topRated,
            ];
        });

        $stats            = $summary['stats'];
        $totalReviews     = $summary['totalReviews'];
        $averageRating    = $summary['averageRating'];
        $mostPopularSpot  = $summary['mostPopularSpot'];
        $highestRatedSpot = $summary['highestRatedSpot'];
        $totalVisits      = $summary['totalVisits'];

        return view('admin.spots.index', compact(
            'spots', 'categories', 'barangays', 'stats',
            'totalVisits', 'averageRating', 'mostPopularSpot', 'highestRatedSpot', 'totalReviews'
        ));
    }

    public function archived(Request $request)
    {
        if ($request->wantsJson() || $request->ajax()) {
            $archivedSpots = TouristAttraction::with(['category', 'barangay'])
                ->where('is_archived', true)->orderBy('updated_at', 'desc')->get()
                ->map(function ($spot) {
                    return [
                        'id'          => $spot->id,
                        'name'        => $spot->name,
                        'image_url'   => $this->getImageUrl($spot->image_url),
                        'barangay'    => $spot->barangay?->name ?? 'N/A',
                        'category'    => $spot->category->name ?? 'N/A',
                        'archived_at' => $spot->updated_at ? $spot->updated_at->format('M d, Y') : 'N/A',
                    ];
                });
            return response()->json(['success' => true, 'spots' => $archivedSpots]);
        }

        $query = TouristAttraction::with(['category', 'creator', 'barangay'])->where('is_archived', true);
        if ($request->filled('search')) $query->search($request->search);
        $spots = $query->orderBy('updated_at', 'desc')->paginate(15);
        return view('admin.spots.archived', compact('spots'));
    }

    public function create()
    {
        $categories     = $this->spotCategories(true);
        $barangays      = $this->barangayOptions();
        $amenitiesList  = $this->amenityOptions();
        $activitiesList = $this->activityOptions();
        // Needed by the location-picker map on this form (search / click / drag pin)
        $mapboxToken    = config('services.mapbox.token', env('MAPBOX_TOKEN', ''));
        return view('admin.spots.create', compact('categories', 'barangays', 'amenitiesList', 'activitiesList', 'mapboxToken'));
    }

    public function checkName(Request $request)
    {
        $exists = TouristAttraction::where('name', $request->name)
            ->where('is_archived', false)
            ->when($request->filled('ignore_id'), fn ($q) => $q->where('id', '!=', $request->ignore_id))
            ->exists();
        return response()->json(['exists' => $exists]);
    }

    public function storeAmenity(Request $request)
    {
        $validated = $request->validate(['name' => 'required|string|max:100|unique:amenities,name']);
        $amenity   = Amenity::create(['name' => $validated['name'], 'display_order' => Amenity::max('display_order') + 1]);
        Cache::forget('opts:amenities');
        return response()->json(['success' => true, 'amenity' => $amenity]);
    }

    public function storeActivity(Request $request)
    {
        $validated = $request->validate(['name' => 'required|string|max:100|unique:activities,name']);
        $activity  = Activity::create(['name' => $validated['name'], 'display_order' => Activity::max('display_order') + 1]);
        Cache::forget('opts:activities');
        return response()->json(['success' => true, 'activity' => $activity]);
    }

    public function archive(Request $request, $id)
    {
        try {
            $spot = TouristAttraction::where('is_archived', false)->findOrFail($id);
            $spot->archive();
            $this->flushSpotCache();
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'message' => 'Tourist spot archived successfully!']);
            }
            return redirect()->route('admin.spots.index')->with('success', 'Tourist spot archived successfully!');
        } catch (\Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Failed to archive spot. Please try again.'], 500);
            }
            return redirect()->route('admin.spots.index')->with('error', 'Failed to archive spot.');
        }
    }

    public function restore(Request $request, $id)
    {
        try {
            $spot = TouristAttraction::where('is_archived', true)->findOrFail($id);
            $spot->restore();
            $this->flushSpotCache();
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'message' => 'Spot restored successfully!']);
            }
            return redirect()->route('admin.spots.index')->with('success', 'Tourist spot restored successfully!');
        } catch (\Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Failed to restore spot. Please try again.'], 500);
            }
            return redirect()->route('admin.spots.index')->with('error', 'Failed to restore spot.');
        }
    }

    public function forceDelete($id)
    {
        $spot = TouristAttraction::where('is_archived', true)->findOrFail($id);
        if ($spot->image_url) Storage::disk('public')->delete($this->toStoragePath($spot->image_url));
        if ($spot->images && is_array($spot->images)) {
            foreach ($spot->images as $imagePath) Storage::disk('public')->delete($this->toStoragePath($imagePath));
        }
        $spot->forceDelete();
        $this->flushSpotCache();
        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Spot permanently deleted']);
        }
        return redirect()->route('admin.spots.archived')->with('success', 'Tourist spot permanently deleted!');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'               => 'required|string|max:255|unique:tourist_attractions,name',
            'description'        => 'required|string',
            'category_id'        => 'required|integer|exists:categories,id',
            'barangay_id'        => 'required|integer|exists:barangays,id',
            'address'            => 'required|string',
            'latitude'           => 'nullable|numeric',
            'longitude'          => 'nullable|numeric',
            'contact_person'     => 'nullable|string|max:255',
            'contact_phone'      => 'nullable|string|max:50',
            'contact_email'      => 'nullable|email',
            'entrance_fee'       => 'nullable|numeric|min:0',
            'amenities'          => 'nullable|array',
            'activities'         => 'nullable|array',
            'operating_hours'    => 'nullable|array',
            'is_active'          => 'boolean',
            'featured_image'     => 'required|image|mimes:jpeg,jpg,png|max:51200',
            'gallery_images.*'   => 'nullable|image|mimes:jpeg,jpg,png|max:20480',
        ], ['name.unique' => 'A tourist spot with this name already exists. Please choose a different name.']);

        $validated['id']           = Str::uuid();
        $validated['created_by']   = Auth::id();
        $validated['slug']         = Str::slug($validated['name']);
        $validated['qr_code_data'] = 'SPOT-' . $validated['id'];

        if ($request->hasFile('featured_image')) {
            $featuredFileName = 'spots/' . $validated['id'] . '/featured.jpg';
            $manager          = $this->imageManager();
            $img              = $manager->read($request->file('featured_image'));
            $img->scale(width: 1000);
            $path = Storage::disk('public')->put($featuredFileName, $img->toJpeg(60));
            if ($path) {
                $validated['image_url'] = $featuredFileName;
            } else {
                return back()->withErrors(['featured_image' => 'Failed to upload featured image.'])->withInput();
            }
        }

        $galleryPaths = [];
        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $index => $galleryImage) {
                $galleryFileName = 'spots/' . $validated['id'] . '/gallery_' . ($index + 1) . '.jpg';
                $manager         = $this->imageManager();
                $img             = $manager->read($galleryImage);
                $img->scale(width: 800);
                $path = Storage::disk('public')->put($galleryFileName, $img->toJpeg(65));
                if ($path) $galleryPaths[] = $galleryFileName;
            }
        }
        $validated['images'] = $galleryPaths;

        if (Auth::user()->hasRole('admin') || Auth::user()->hasRole('staff')) {
            $validated['status']      = 'approved';
            $validated['approved_by'] = Auth::id();
            $validated['approved_at'] = now();
        } else {
            $validated['status']      = 'pending';
            $validated['approved_by'] = null;
            $validated['approved_at'] = null;
        }

        if (!isset($validated['is_active'])) $validated['is_active'] = true;

        $spot = TouristAttraction::create($validated);
        $this->flushSpotCache();
        $this->generateQRCode($spot);

        $message = $validated['status'] === 'approved'
            ? 'Tourist spot "' . $spot->name . '" created and approved successfully! QR code has been generated. Spot is now visible to tourists.'
            : 'Tourist spot "' . $spot->name . '" created successfully! It will be visible to tourists after admin approval.';

        return redirect()->route('admin.spots.index')->with('success', $message);
    }

    // ── Recent visit events for ONE spot ──────────────────────────
    // A MAIN event is a tourist's own check-in (solo, or a group they
    // scanned for). A GUESTS event is a batch of companions scanned by
    // someone who didn't check in themselves (others_only), or a batch
    // whose main row is missing. Companions are attached to their event
    // (same scanner + spot + visited_at), with sex, origin and country.
    private function recentVisitEvents(string $spotId, int $limit = 10)
    {
        $hasCountry = $this->hasCountryColumn();

        $main = DB::table('visit_history as vh')
            ->join('profiles as p', 'vh.tourist_id', '=', 'p.id')
            ->where('vh.tourist_spot_id', $spotId)
            ->whereNull('vh.companion_name')
            ->select(
                'vh.id',
                'p.full_name',
                'vh.visited_at',
                'vh.visit_type',
                'vh.origin',
                'vh.sex',
                $hasCountry ? 'vh.country' : DB::raw('NULL as country'),
                'vh.tourist_id as scan_key',
                DB::raw("'main' as kind")
            );

        $guests = DB::table('visit_history as vh')
            ->leftJoin('profiles as p', 'vh.scanned_by', '=', 'p.id')
            ->where('vh.tourist_spot_id', $spotId)
            ->whereNotNull('vh.companion_name')
            ->where(function ($w) {
                $w->where('vh.visit_type', 'others_only')
                  ->orWhereNotExists(function ($q) {
                      $q->select(DB::raw(1))
                        ->from('visit_history as m')
                        ->whereColumn('m.tourist_id', 'vh.scanned_by')
                        ->whereColumn('m.tourist_spot_id', 'vh.tourist_spot_id')
                        ->whereColumn('m.visited_at', 'vh.visited_at')
                        ->whereNull('m.companion_name');
                  });
            })
            ->groupBy('vh.visited_at', 'p.full_name', 'vh.scanned_by')
            ->select(
                DB::raw('MIN(vh.id) as id'),
                'p.full_name',
                'vh.visited_at',
                DB::raw("'others_only' as visit_type"),
                DB::raw('NULL as origin'),
                DB::raw('NULL as sex'),
                DB::raw('NULL as country'),
                'vh.scanned_by as scan_key',
                DB::raw("'guests' as kind")
            );

        $events = DB::query()
            ->fromSub($main->unionAll($guests), 'v')
            ->orderByDesc('visited_at')
            ->limit($limit)
            ->get();

        if ($events->isEmpty()) return $events;

        $cols = ['scanned_by', 'visited_at', 'companion_name', 'sex', 'origin'];
        if ($hasCountry) $cols[] = 'country';

        $rows = DB::table('visit_history')
            ->whereNotNull('companion_name')
            ->where('tourist_spot_id', $spotId)
            ->whereIn('scanned_by', $events->pluck('scan_key')->filter()->unique()->values()->all())
            ->whereIn('visited_at', $events->pluck('visited_at')->unique()->values()->all())
            ->orderBy('created_at')
            ->get($cols)
            ->groupBy(fn ($r) => $r->scanned_by . '|' . $r->visited_at);

        return $events->map(function ($e) use ($rows) {
            $e->companions = ($rows->get($e->scan_key . '|' . $e->visited_at) ?? collect())->values();
            return $e;
        });
    }

    public function show(Request $request, $id)
    {
        $spot = TouristAttraction::with(['category', 'creator', 'approver', 'barangay'])->findOrFail($id);
        $spot->image_url = $this->getImageUrl($spot->image_url);
        if ($spot->images) {
            $spot->images = collect($spot->images)->map(fn ($img) => $this->getImageUrl($img))->toArray();
        }

        // Both stats below now exclude archived/soft-deleted reviews so a
        // review an admin took down for being offensive doesn't keep
        // dragging the average or count around after it's gone.
        // 4 queries -> 2 (one per table). Skipped on AJAX review reloads,
        // which only need the review list.
        $isPartial = $request->ajax() || $request->wantsJson();
        $stats = $recentVisits = null;

        if (!$isPartial) {
            $v = DB::table('visit_history')->where('tourist_spot_id', $spot->id)
                ->selectRaw('COUNT(*) as total, COUNT(DISTINCT tourist_id) as uniq')->first();
            $rv = DB::table('reviews')->where('tourist_spot_id', $spot->id)
                ->where('is_archived', false)->whereNull('deleted_at')
                ->selectRaw('COUNT(*) as n, AVG(rating) as a')->first();

            $stats = [
                'total_visits'    => (int) $v->total,
                'unique_visitors' => (int) $v->uniq,
                'total_reviews'   => (int) $rv->n,
                'average_rating'  => (float) ($rv->a ?? 0),
            ];

            $recentVisits = $this->recentVisitEvents($spot->id, 10);
        }

        // Recent visitors — one row per check-in event (the person who
        // scanned), with the companions they checked in attached, same as
        // the dashboard's Recent Visits.
        // (recent visits are loaded above, only for full page loads)

        // Individual reviews for this spot — the stats above only ever
        // showed the count/average, never the actual review rows, so an
        // admin had no way to read what tourists wrote or remove an
        // offensive one. Joined against profiles on user_id (reviews has
        // no tourist_id column), for a display name — anonymous_name is
        // used instead further down in the view when is_anonymous is set.
        // Archived/soft-deleted reviews are excluded, same as the stats
        // above. Search matches comment/title/reviewer name; results are
        // paginated with their own page-name so this doesn't collide with
        // any other paginator on the page.
        $reviewsQuery = DB::table('reviews')
            ->join('profiles', 'reviews.user_id', '=', 'profiles.id')
            ->where('reviews.tourist_spot_id', $spot->id)
            ->where('reviews.is_archived', false)
            ->whereNull('reviews.deleted_at')
            ->select('reviews.*', 'profiles.full_name');

        if ($request->filled('reviews_search')) {
            $term = $request->input('reviews_search');
            $reviewsQuery->where(function ($q) use ($term) {
                $q->where('reviews.comment', 'LIKE', "%{$term}%")
                  ->orWhere('reviews.title', 'LIKE', "%{$term}%")
                  ->orWhere('reviews.anonymous_name', 'LIKE', "%{$term}%")
                  ->orWhere('profiles.full_name', 'LIKE', "%{$term}%");
            });
        }

        $reviews = $reviewsQuery
            ->orderBy('reviews.created_at', 'desc')
            ->paginate(10, ['*'], 'reviews_page')
            ->withQueryString();

        // Resolve each review's images JSON column into real URLs the
        // same way $spot->images already is above — raw DB::table rows
        // give back the column as a JSON string (or null), not an array,
        // and reviews.images may hold storage-relative paths rather than
        // full URLs, so this needs the same getImageUrl() treatment.
        $reviews->getCollection()->transform(function ($review) {
            $decoded = json_decode($review->images ?? '', true);
            $review->image_urls = is_array($decoded)
                ? array_values(array_map(fn ($img) => $this->getImageUrl($img), $decoded))
                : [];
            return $review;
        });

        // ── AJAX partial reload for the reviews list ────────────────────
        // The search box / clear button / pagination links in the view all
        // fire a fetch() with an X-Requested-With header (or Accept: json)
        // instead of a normal navigation, so we only need to re-render the
        // review list fragment + updated total, not the whole page. This
        // keeps the rest of the page (slideshow, stats, QR code, etc.)
        // untouched and avoids a full reload on every search keystroke/page click.
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'html'  => view('admin.spots._reviews_list', compact('reviews', 'spot'))->render(),
                'total' => $reviews->total(),
            ]);
        }

        return view('admin.spots.show', compact('spot', 'stats', 'recentVisits', 'reviews'));
    }

    // ── DELETE /admin/spots/{id}/reviews/{reviewId} ────────────
    // Removes a single review — used by admins/staff to take down
    // offensive or vulgar reviews. Reviews already carry is_archived +
    // deleted_at columns (the same pair TouristAttraction::archive()
    // uses), so this soft-archives rather than hard-deleting: the row
    // stays for audit purposes but drops out of every query above
    // immediately. If a true permanent delete is ever wanted, this is
    // the place to swap the update() below for delete().
    public function destroyReview(Request $request, $id, $reviewId)
    {
        $updated = DB::table('reviews')
            ->where('id', $reviewId)
            ->where('tourist_spot_id', $id)
            ->update(['is_archived' => true, 'deleted_at' => now()]);

        if (!$updated) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Review not found.'], 404);
            }
            return redirect()->route('admin.spots.show', $id)->with('error', 'Review not found.');
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Review deleted successfully.']);
        }
        return redirect()->route('admin.spots.show', $id)->with('success', 'Review deleted successfully.');
    }

    public function edit($id)
    {
        $spot = TouristAttraction::with(['amenities', 'activities'])->findOrFail($id);
        $spot->image_url = $this->getImageUrl($spot->image_url);
        if ($spot->images) {
            $spot->images = collect($spot->images)->map(fn ($img) => $this->getImageUrl($img))->toArray();
        }

        $categories     = $this->spotCategories(true);
        $barangays      = $this->barangayOptions();
        $amenitiesList  = $this->amenityOptions();
        $activitiesList = $this->activityOptions();
        // Needed by the location-picker map on this form (search / click / drag pin)
        $mapboxToken    = config('services.mapbox.token', env('MAPBOX_TOKEN', ''));

        return view('admin.spots.edit', compact('spot', 'categories', 'barangays', 'amenitiesList', 'activitiesList', 'mapboxToken'));
    }

    public function update(Request $request, $id)
    {
        $spot = TouristAttraction::findOrFail($id);

        $validated = $request->validate([
            'name'                        => 'required|string|max:255|unique:tourist_attractions,name,' . $id,
            'description'                 => 'required|string',
            'category_id'                 => 'required|integer|exists:categories,id',
            'barangay_id'                 => 'required|integer|exists:barangays,id',
            'address'                     => 'required|string',
            'latitude'                    => 'nullable|numeric',
            'longitude'                   => 'nullable|numeric',
            'contact_person'              => 'nullable|string|max:255',
            'contact_phone'               => 'nullable|string|max:50',
            'contact_email'               => 'nullable|email',
            'entrance_fee'                => 'nullable|numeric|min:0',
            'amenities'                   => 'nullable|array',
            'activities'                  => 'nullable|array',
            'operating_hours'             => 'nullable|array',
            'status'                      => 'required|in:pending,approved,rejected',
            'is_active'                   => 'boolean',
            // FIX: required specifically when the spot is being switched to
            // inactive — previously there was no server-side enforcement at
            // all, so a request bypassing the JS modal (or the modal simply
            // failing to load) could silently deactivate a spot with zero
            // explanation left behind anywhere. The client-side modal in
            // spots_edit.blade.php already requires this before ever
            // submitting, but the backend is the actual source of truth —
            // it shouldn't trust the frontend alone for something tourists
            // and other admins will read as an explanation.
            'inactive_reason'             => 'nullable|string|max:1000|required_if:is_active,0',
            'featured_image'              => 'nullable|image|mimes:jpeg,jpg,png|max:51200',
            'gallery_images.*'            => 'nullable|image|mimes:jpeg,jpg,png|max:20480',
            'remove_gallery'              => 'nullable|array',
            'keep_featured_image'         => 'nullable|string',
            'featured_from_gallery_index' => 'nullable|string',
            'demote_featured_to_gallery'  => 'nullable|string',
            'demoted_featured_path'       => 'nullable|string',
        ], [
            'name.unique' => 'A tourist spot with this name already exists. Please choose a different name.',
            'inactive_reason.required_if' => 'Please provide a reason for marking this spot inactive.',
        ]);

        // ── Re-read raw storage paths from DB ─────────────────────────────────
        // edit() converts paths to full URLs for the view; we need raw paths here.
        $currentFeatured = $this->toStoragePath(
            $spot->getRawOriginal('image_url') ?? $spot->image_url
        );

        $rawImagesJson  = $spot->getRawOriginal('images');
        $existingImages = $rawImagesJson
            ? json_decode($rawImagesJson, true)
            : ($spot->images ?? []);
        // Normalise to storage paths (strip any accidentally-stored full URLs)
        $existingImages = array_values(array_map(fn($p) => $this->toStoragePath($p), $existingImages));

        // ── Parse control flags from JS ────────────────────────────────────────
        //
        // featured_from_gallery_index can be "0" (first gallery image promoted).
        // PHP's filled() returns false for "0", so we check has() + !== '' instead.
        $featFromGalleryRaw    = $request->input('featured_from_gallery_index', '');
        $hasGalleryPromotion   = $request->has('featured_from_gallery_index')
                                 && $featFromGalleryRaw !== ''
                                 && $featFromGalleryRaw !== null;

        $demoteFeaturedToGallery = (string) $request->input('demote_featured_to_gallery') === '1';

        // The storage path of the old featured image being demoted to gallery.
        // Sent by JS as demoted_featured_path; we validate it matches the DB path
        // to prevent path-injection attacks.
        $demotedFeaturedPath = null;
        if ($demoteFeaturedToGallery) {
            $sentPath = (string) $request->input('demoted_featured_path', '');
            // Only trust it if it matches the actual current featured path.
            // The JS always sends the path it read from the Blade-rendered data.
            if ($sentPath !== '' && $sentPath === $currentFeatured) {
                $demotedFeaturedPath = $sentPath;
            } else {
                // Fallback: use the DB value directly (safe default)
                $demotedFeaturedPath = $currentFeatured;
            }
        }

        // ──────────────────────────────────────────────────────────────────────
        // BRANCH 1: New featured image file uploaded
        //
        // Triggered when JS sends a file via featured_image input.
        // Two sub-cases:
        //   1a. User clicked "Change" → old featured is discarded (demoteFeaturedToGallery=false)
        //   1b. User swapped a NEW gallery image to featured → old featured must be
        //       copied into the gallery (demoteFeaturedToGallery=true)
        // ──────────────────────────────────────────────────────────────────────
        if ($request->hasFile('featured_image')) {

            $featuredFileName = 'spots/' . $spot->id . '/featured.jpg';
            $manager = $this->imageManager();
            $img     = $manager->read($request->file('featured_image'));
            $img->scale(width: 1000);
            $stored  = Storage::disk('public')->put($featuredFileName, $img->toJpeg(60));

            if (!$stored) {
                return back()->withErrors(['featured_image' => 'Failed to upload featured image.'])->withInput();
            }

            if ($currentFeatured && Storage::disk('public')->exists($currentFeatured)) {
                if ($demoteFeaturedToGallery && $demotedFeaturedPath) {
                    // ── Sub-case 1b: TRUE SWAP ────────────────────────────────
                    // The old featured becomes a gallery image. We do NOT delete it;
                    // instead we rename/move it to a new gallery path and track it.
                    // We DON'T use array_unshift here to avoid shifting origIndexes.
                    // Instead we append it and let gallery_order[] position it.
                    $demotedGalleryPath = 'spots/' . $spot->id . '/gallery_' . time() . '_demoted.jpg';
                    Storage::disk('public')->move($currentFeatured, $demotedGalleryPath);
                    // Add to existingImages so gallery_order[] processing can find it
                    // using the '__demoted__' sentinel. We store it at a known key.
                    // We'll resolve it during gallery_order processing below.
                    // Mark in a variable for use in the ordering loop.
                    $demotedGalleryPath = $demotedGalleryPath; // already set
                } else {
                    // ── Sub-case 1a: DIRECT REPLACE ──────────────────────────
                    // User clicked "Change" — old featured is simply discarded.
                    Storage::disk('public')->delete($currentFeatured);
                    $demotedGalleryPath = null;
                }
            } else {
                $demotedGalleryPath = null;
            }

            $validated['image_url'] = $featuredFileName;

        // ──────────────────────────────────────────────────────────────────────
        // BRANCH 2: Promote an existing gallery image to featured (TRUE SWAP)
        //
        // Triggered when JS sends featured_from_gallery_index (can be "0").
        // The promoted image is already on disk; we:
        //   1. Re-encode it to featured.jpg
        //   2. Move the old featured into the slot vacated by the promoted image
        //   3. Remove the original promoted gallery file
        // ──────────────────────────────────────────────────────────────────────
        } elseif ($hasGalleryPromotion && (string) $request->input('keep_featured_image') === '0') {

            $galleryIdx = (int) $featFromGalleryRaw;
            $demotedGalleryPath = null; // branch 2 handles its own demotion inline

            if (isset($existingImages[$galleryIdx])) {
                $promotedPath   = $existingImages[$galleryIdx];
                $ts             = time();
                $spotDir        = 'spots/' . $spot->id;
                $promotedExists = Storage::disk('public')->exists($promotedPath);

                if ($promotedExists) {
                    // Step 1: re-encode promoted image → temp featured file
                    $newFeaturedTmp = $spotDir . '/featured_new_' . $ts . '.jpg';
                    $manager = $this->imageManager();
                    $img     = $manager->read(Storage::disk('public')->get($promotedPath));
                    $img->scale(width: 1000);
                    Storage::disk('public')->put($newFeaturedTmp, $img->toJpeg(60));

                    // Step 2: move old featured into the slot vacated by promoted image
                    if ($currentFeatured && Storage::disk('public')->exists($currentFeatured)) {
                        $demotedInlineGalleryPath = $spotDir . '/gallery_' . $ts . '_demoted.jpg';
                        Storage::disk('public')->move($currentFeatured, $demotedInlineGalleryPath);
                        // Replace the promoted slot with the demoted featured path
                        $existingImages[$galleryIdx] = $demotedInlineGalleryPath;
                    } else {
                        // No old featured — just remove the promoted slot
                        unset($existingImages[$galleryIdx]);
                    }
                    $existingImages = array_values($existingImages);

                    // Step 3: delete original promoted gallery file
                    Storage::disk('public')->delete($promotedPath);

                    // Step 4: rename temp → canonical featured.jpg
                    $finalFeatured = $spotDir . '/featured.jpg';
                    Storage::disk('public')->move($newFeaturedTmp, $finalFeatured);

                    $validated['image_url'] = $finalFeatured;
                }
            }

        // ──────────────────────────────────────────────────────────────────────
        // BRANCH 3: Keep existing featured image unchanged
        // ──────────────────────────────────────────────────────────────────────
        } else {
            $demotedGalleryPath = null;
            // $validated['image_url'] not set → DB value preserved by update() below
        }

        // ── Remove gallery images marked for deletion ──────────────────────────
        if ($request->has('remove_gallery') && is_array($request->remove_gallery)) {
            foreach ($request->remove_gallery as $removeIndex) {
                $ri = (int) $removeIndex;
                if (isset($existingImages[$ri])) {
                    Storage::disk('public')->delete($existingImages[$ri]);
                    unset($existingImages[$ri]);
                }
            }
            $existingImages = array_values($existingImages);
        }

        // ── Build a lookup map: origIndex → current storage path ───────────────
        // After removals, existingImages is a re-indexed array. We need to map
        // the original JS origIndex values back to paths without off-by-one errors
        // caused by any array_unshift or unset operations above.
        //
        // Strategy: the JS sends origIndex values that correspond to the array
        // positions BEFORE any mutations in this request. We captured $existingImages
        // from the DB at the top, then only removed items via remove_gallery.
        // Branch 2 may have replaced one slot in-place. We rebuild the lookup
        // from the original DB snapshot, applying only removals and branch-2 swap.
        //
        // Rebuild original-index → current path map:
        $rawImagesOriginal = $rawImagesJson
            ? array_values(array_map(fn($p) => $this->toStoragePath($p), json_decode($rawImagesJson, true)))
            : [];

        $removeIndexes = [];
        if ($request->has('remove_gallery') && is_array($request->remove_gallery)) {
            $removeIndexes = array_map('intval', $request->remove_gallery);
        }

        // origIndex → resolved current path (accounting for branch-2 slot swap)
        $origIndexToPath = [];
        foreach ($rawImagesOriginal as $origIdx => $origPath) {
            if (in_array($origIdx, $removeIndexes, true)) continue; // was deleted
            if ($hasGalleryPromotion && (int)$featFromGalleryRaw === $origIdx) {
                // This slot was promoted; branch 2 replaced it with the demoted featured.
                // $existingImages already has the updated path for this slot.
                // Find it by scanning (it was set to $demotedInlineGalleryPath).
                // We rely on $existingImages being correctly set by branch 2.
                // Map via the current $existingImages array at the same index.
                // Since branch 2 did array_values after unset, the index shifted.
                // The safest approach: look for the demoted path in $existingImages.
                // (If no old featured existed, the slot was removed, so skip.)
                // We store the branch-2 demoted path in $existingImages already.
                // Just scan $existingImages for a '_demoted.jpg' that wasn't in the original.
                foreach ($existingImages as $ep) {
                    if (!in_array($ep, $rawImagesOriginal) && str_contains($ep, '_demoted.jpg')) {
                        $origIndexToPath[$origIdx] = $ep;
                        break;
                    }
                }
            } else {
                $origIndexToPath[$origIdx] = $origPath;
            }
        }

        // ── Apply gallery_order[] to build final ordered gallery array ─────────
        //
        // gallery_order[] contains one entry per gallery slot in visual order:
        //   integer string  → origIndex of a kept existing gallery image
        //   "__demoted__"   → slot for the old featured image demoted by branch 1
        //   "__new__"       → placeholder for new file uploads (appended after)
        //
        // We iterate the order array and build $finalGallery in the user's
        // desired order. New uploads are collected separately and appended at the end.
        if ($request->has('gallery_order')) {
            $orderSlots  = (array) $request->input('gallery_order');
            $finalGallery = [];

            foreach ($orderSlots as $slot) {
                $slot = (string) $slot;

                if ($slot === '__demoted__') {
                    // Insert the demoted featured image (branch 1b only).
                    // $demotedGalleryPath was set during branch 1b processing.
                    if ($demotedGalleryPath && Storage::disk('public')->exists($demotedGalleryPath)) {
                        $finalGallery[] = $demotedGalleryPath;
                    }

                } elseif ($slot === '__new__') {
                    // Skip — new uploads appended below after this loop.
                    continue;

                } else {
                    // Existing gallery image by origIndex.
                    $origIdx = (int) $slot;
                    if (isset($origIndexToPath[$origIdx])) {
                        $finalGallery[] = $origIndexToPath[$origIdx];
                    }
                }
            }

            // Safety net: append any existing paths not yet included
            // (handles edge cases where JS didn't emit a slot for them)
            foreach ($existingImages as $ep) {
                if (!in_array($ep, $finalGallery)) {
                    $finalGallery[] = $ep;
                }
            }
            // Also include the demoted path if branch 1b ran but __demoted__ was
            // missing from gallery_order[] (should never happen, but defensive)
            if ($demotedGalleryPath && !in_array($demotedGalleryPath, $finalGallery)) {
                $finalGallery[] = $demotedGalleryPath;
            }

            $existingImages = $finalGallery;

        } else {
            // No gallery_order sent — if branch 1b ran, append demoted at the end
            if ($demotedGalleryPath && !in_array($demotedGalleryPath, $existingImages)) {
                $existingImages[] = $demotedGalleryPath;
            }
        }

        // ── Add new gallery uploads ────────────────────────────────────────────
        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $index => $galleryImage) {
                $galleryFileName = 'spots/' . $spot->id . '/gallery_' . time() . '_' . ($index + 1) . '.jpg';
                $manager = $this->imageManager();
                $img     = $manager->read($galleryImage);
                $img->scale(width: 800);
                $stored  = Storage::disk('public')->put($galleryFileName, $img->toJpeg(65));
                if ($stored) $existingImages[] = $galleryFileName;
            }
        }

        $validated['images'] = array_values($existingImages);

        if ($spot->name !== $validated['name']) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        if ($validated['status'] === 'approved' && $spot->status !== 'approved') {
            $validated['approved_by'] = Auth::id();
            $validated['approved_at'] = now();
        }

        if (!isset($validated['is_active'])) $validated['is_active'] = false;

        // FIX: previously nothing cleared inactive_reason on reactivation at
        // all — a spot could go Active again while still carrying a stale
        // "Under maintenance" reason from months ago, which would then
        // incorrectly resurface if it were ever deactivated again without
        // the admin realizing the old text was still sitting there. The
        // reason only makes sense while the spot is actually inactive.
        if ($validated['is_active']) {
            $validated['inactive_reason'] = null;
        }

        // Strip UI-only control fields before saving to DB
        unset(
            $validated['keep_featured_image'],
            $validated['featured_from_gallery_index'],
            $validated['demote_featured_to_gallery'],
            $validated['demoted_featured_path'],
            $validated['remove_gallery']
        );

        $spot->update($validated);
        $this->flushSpotCache();

        return redirect()->route('admin.spots.show', $spot->id)
            ->with('success', 'Tourist spot "' . $spot->name . '" updated successfully!');
    }

    private function generateQRCode($spot)
    {
        try {
            $qrContent = QrCode::format('svg')->size(300)->margin(1)->errorCorrection('H')->generate($spot->qr_code_data);
            $dataUri   = 'data:image/svg+xml;base64,' . base64_encode($qrContent);
            $spot->update(['qr_code_url' => $dataUri]);
            return true;
        } catch (\Exception $e) {
            \Log::error('QR Code generation failed: ' . $e->getMessage());
            return false;
        }
    }

    public function regenerateQR($id)
    {
        $spot = TouristAttraction::findOrFail($id);
        $this->generateQRCode($spot);
        return redirect()->route('admin.spots.show', $spot->id)->with('success', 'QR code regenerated successfully!');
    }

    // ── POST /admin/spots/{id}/blocked-dates ──────────────────
    // Adds either a one-off specific date or a recurring weekday block —
    // this is what actually makes a date unbookable system-wide for this
    // attraction, and (via Package::isAvailableOnDate()) for any package
    // that includes it. A reason is always required, same enforcement
    // pattern as the whole-attraction is_active toggle.
    //
    // blocked_dates is a JSON column, not a relationship, so this reads
    // the whole array, appends the new entry, and saves it back — rather
    // than a DB-level unique constraint (no longer available without a
    // real table), duplicate checking happens here in PHP.
    public function storeBlockedDate(Request $request, $id)
    {
        $spot = TouristAttraction::findOrFail($id);

        $validated = $request->validate([
            'type'         => 'required|in:specific_date,recurring_weekday',
            'blocked_date' => 'required_if:type,specific_date|nullable|date|after_or_equal:today',
            'weekday'      => 'required_if:type,recurring_weekday|nullable|integer|min:0|max:6',
            'reason'       => 'required|string|max:1000',
        ], [
            'reason.required' => 'Please provide a reason for blocking this date.',
        ]);

        $blocks = $spot->blocked_dates ?? [];

        $exists = collect($blocks)->contains(function ($b) use ($validated) {
            if (($b['type'] ?? null) !== $validated['type']) return false;
            return $validated['type'] === 'specific_date'
                ? ($b['blocked_date'] ?? null) === $validated['blocked_date']
                : (int) ($b['weekday'] ?? -1) === (int) $validated['weekday'];
        });

        if ($exists) {
            return response()->json(['success' => false, 'message' => 'This date is already blocked.'], 422);
        }

        $newBlock = [
            'id'           => (string) Str::uuid(),
            'type'         => $validated['type'],
            'blocked_date' => $validated['type'] === 'specific_date' ? $validated['blocked_date'] : null,
            'weekday'      => $validated['type'] === 'recurring_weekday' ? (int) $validated['weekday'] : null,
            'reason'       => $validated['reason'],
            'created_by'   => Auth::id(),
            'created_at'   => now()->toIso8601String(),
        ];

        $blocks[] = $newBlock;
        $spot->update(['blocked_dates' => $blocks]);

        return response()->json([
            'success' => true,
            'message' => 'Date blocked successfully.',
            'block'   => [
                'id'           => $newBlock['id'],
                'type'         => $newBlock['type'],
                // Raw 'YYYY-MM-DD' string, same shape as the initial
                // page-load data (straight from the blocked_dates JSON
                // column) — the JS matches this directly against
                // calendar cell date strings and parses it as a real
                // date; a human-readable format here breaks both without
                // a page refresh to mask it.
                'blocked_date' => $newBlock['blocked_date'],
                'weekday'      => $newBlock['weekday'],
                'reason'       => $newBlock['reason'],
            ],
        ]);
    }

    // ── DELETE /admin/spots/{id}/blocked-dates/{blockedDateId} ────────
    public function destroyBlockedDate($id, $blockedDateId)
    {
        $spot = TouristAttraction::findOrFail($id);
        $blocks = $spot->blocked_dates ?? [];

        $filtered = array_values(array_filter($blocks, fn ($b) => ($b['id'] ?? null) !== $blockedDateId));

        if (count($filtered) === count($blocks)) {
            return response()->json(['success' => false, 'message' => 'Block not found.'], 404);
        }

        $spot->update(['blocked_dates' => $filtered]);

        return response()->json(['success' => true, 'message' => 'Block removed successfully.']);
    }
}