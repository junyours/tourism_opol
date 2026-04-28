<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TouristAttraction;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Models\Amenity;
use App\Models\Activity;

class AdminSpotsController extends Controller
{
    // Helper method to convert relative paths to full URLs for web display
    private function getImageUrl($path)
    {
        if (!$path) return null;
        if (filter_var($path, FILTER_VALIDATE_URL)) return $path;
        return asset('storage/' . ltrim($path, '/'));
    }

    public function index(Request $request)
    {
        // Handle live visits AJAX polling
        if ($request->filled('live_visits') && $request->wantsJson()) {
            $totalVisits = DB::table('visit_history')->count();
            $spotVisits  = DB::table('visit_history')
                ->select('tourist_spot_id', DB::raw('COUNT(*) as count'))
                ->groupBy('tourist_spot_id')
                ->pluck('count', 'tourist_spot_id');

            return response()->json([
                'totalVisits' => $totalVisits,
                'spotVisits'  => $spotVisits,
            ]);
        }

        $query = TouristAttraction::with(['category', 'creator', 'barangay'])
            ->select('tourist_attractions.*')
            ->selectSub(
                DB::table('visit_history')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('tourist_spot_id', 'tourist_attractions.id'),
                'visits_count'
            )
            ->where('is_archived', false);

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('category')) {
            $query->where('category_id', $request->category);
        }

        if ($request->filled('barangay_id')) {
            $query->where('barangay_id', $request->barangay_id);
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $spots = $query->orderBy('created_at', 'desc')->paginate(15);

        foreach ($spots as $spot) {
            $spot->image_url = $this->getImageUrl($spot->image_url);
        }

        $categories = Category::where('type', 'tourist_spot')
            ->orderBy('name')
            ->get();

        $barangays = DB::table('barangays')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name']);

        $stats = [
            'total'    => TouristAttraction::where('is_archived', false)->count(),
            'approved' => TouristAttraction::where('is_archived', false)->where('status', 'approved')->count(),
            'pending'  => TouristAttraction::where('is_archived', false)->where('status', 'pending')->count(),
            'archived' => TouristAttraction::where('is_archived', true)->count(),
        ];

        $totalVisits   = DB::table('visit_history')->count();
        $averageRating = DB::table('reviews')->avg('rating') ?? 0;
        $totalReviews  = DB::table('reviews')->count();

        $mostPopularSpot = TouristAttraction::select('tourist_attractions.id', 'tourist_attractions.name')
            ->leftJoin('visit_history', 'tourist_attractions.id', '=', 'visit_history.tourist_spot_id')
            ->selectRaw('COUNT(visit_history.id) as visits_count')
            ->where('tourist_attractions.is_archived', false)
            ->groupBy('tourist_attractions.id', 'tourist_attractions.name')
            ->orderBy('visits_count', 'desc')
            ->first();

        $highestRatedSpot = TouristAttraction::select('tourist_attractions.id', 'tourist_attractions.name')
            ->leftJoin('reviews', 'tourist_attractions.id', '=', 'reviews.tourist_spot_id')
            ->selectRaw('AVG(reviews.rating) as average_rating')
            ->where('tourist_attractions.is_archived', false)
            ->groupBy('tourist_attractions.id', 'tourist_attractions.name')
            ->orderBy('average_rating', 'desc')
            ->first();

        return view('admin.spots.index', compact(
            'spots', 'categories', 'barangays', 'stats',
            'totalVisits', 'averageRating', 'mostPopularSpot', 'highestRatedSpot', 'totalReviews'
        ));
    }

    public function archived(Request $request)
    {
        if ($request->wantsJson() || $request->ajax()) {
            $archivedSpots = TouristAttraction::with(['category', 'barangay'])
                ->where('is_archived', true)
                ->orderBy('updated_at', 'desc')
                ->get()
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

        $query = TouristAttraction::with(['category', 'creator', 'barangay'])
            ->where('is_archived', true);

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        $spots = $query->orderBy('updated_at', 'desc')->paginate(15);

        return view('admin.spots.archived', compact('spots'));
    }

    public function create()
    {
        $categories = Category::where('type', 'tourist_spot')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $barangays = DB::table('barangays')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name']);

        $amenitiesList  = Amenity::active()->ordered()->get();
        $activitiesList = Activity::active()->ordered()->get();

        return view('admin.spots.create', compact('categories', 'barangays', 'amenitiesList', 'activitiesList'));
    }

    public function checkName(Request $request)
    {
        $exists = TouristAttraction::where('name', $request->name)
            ->where('is_archived', false)
            ->when(
                $request->filled('ignore_id'),
                fn ($q) => $q->where('id', '!=', $request->ignore_id)
            )
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    public function storeAmenity(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:amenities,name',
        ]);

        $amenity = Amenity::create([
            'name'          => $validated['name'],
            'display_order' => Amenity::max('display_order') + 1,
        ]);

        return response()->json(['success' => true, 'amenity' => $amenity]);
    }

    public function storeActivity(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:activities,name',
        ]);

        $activity = Activity::create([
            'name'          => $validated['name'],
            'display_order' => Activity::max('display_order') + 1,
        ]);

        return response()->json(['success' => true, 'activity' => $activity]);
    }

    /**
     * Archive a spot.
     * Returns JSON when called via fetch/AJAX, redirect otherwise.
     */
    public function archive(Request $request, $id)
    {
        try {
            $spot = TouristAttraction::where('is_archived', false)->findOrFail($id);
            $spot->archive();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Tourist spot archived successfully!',
                ]);
            }

            return redirect()->route('admin.spots.index')
                ->with('success', 'Tourist spot archived successfully!');

        } catch (\Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to archive spot. Please try again.',
                ], 500);
            }

            return redirect()->route('admin.spots.index')
                ->with('error', 'Failed to archive spot.');
        }
    }

    /**
     * Restore an archived spot.
     * Returns JSON when called via fetch/AJAX, redirect otherwise.
     */
    public function restore(Request $request, $id)
    {
        try {
            $spot = TouristAttraction::where('is_archived', true)->findOrFail($id);
            $spot->restore();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Spot restored successfully!',
                ]);
            }

            return redirect()->route('admin.spots.index')
                ->with('success', 'Tourist spot restored successfully!');

        } catch (\Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to restore spot. Please try again.',
                ], 500);
            }

            return redirect()->route('admin.spots.index')
                ->with('error', 'Failed to restore spot.');
        }
    }

    public function forceDelete($id)
    {
        $spot = TouristAttraction::where('is_archived', true)->findOrFail($id);

        if ($spot->image_url) {
            Storage::disk('public')->delete($spot->image_url);
        }

        if ($spot->images && is_array($spot->images)) {
            foreach ($spot->images as $imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
        }

        $spot->forceDelete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'Spot permanently deleted']);
        }

        return redirect()->route('admin.spots.archived')
            ->with('success', 'Tourist spot permanently deleted!');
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
        ], [
            'name.unique' => 'A tourist spot with this name already exists. Please choose a different name.',
        ]);

        $validated['id']           = Str::uuid();
        $validated['created_by']   = Auth::id();
        $validated['slug']         = Str::slug($validated['name']);
        $validated['qr_code_data'] = 'SPOT-' . $validated['id'];

        if ($request->hasFile('featured_image')) {
            $featuredImage    = $request->file('featured_image');
            $featuredFileName = 'spots/' . $validated['id'] . '/featured.jpg';

            $manager      = new ImageManager(new Driver());
            $img          = $manager->read($featuredImage);
            $img->scale(width: 1000);

            $imageContent = $img->toJpeg(60);
            $path         = Storage::disk('public')->put($featuredFileName, $imageContent);

            if ($path) {
                $validated['image_url'] = $featuredFileName;
            } else {
                return back()
                    ->withErrors(['featured_image' => 'Failed to upload featured image.'])
                    ->withInput();
            }
        }

        $galleryPaths = [];
        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $index => $galleryImage) {
                $galleryFileName = 'spots/' . $validated['id'] . '/gallery_' . ($index + 1) . '.jpg';

                $manager = new ImageManager(new Driver());
                $img     = $manager->read($galleryImage);
                $img->scale(width: 800);

                $path = Storage::disk('public')->put($galleryFileName, $img->toJpeg(65));

                if ($path) {
                    $galleryPaths[] = $galleryFileName;
                }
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

        if (!isset($validated['is_active'])) {
            $validated['is_active'] = true;
        }

        $spot = TouristAttraction::create($validated);
        $this->generateQRCode($spot);

        $message = $validated['status'] === 'approved'
            ? 'Tourist spot "' . $spot->name . '" created and approved successfully! QR code has been generated. Spot is now visible to tourists.'
            : 'Tourist spot "' . $spot->name . '" created successfully! It will be visible to tourists after admin approval.';

        return redirect()->route('admin.spots.index')->with('success', $message);
    }

    public function show($id)
    {
        $spot = TouristAttraction::with(['category', 'creator', 'approver', 'barangay'])
            ->findOrFail($id);

        $spot->image_url = $this->getImageUrl($spot->image_url);
        if ($spot->images) {
            $spot->images = collect($spot->images)
                ->map(fn ($img) => $this->getImageUrl($img))
                ->toArray();
        }

        $stats = [
            'total_visits'    => DB::table('visit_history')->where('tourist_spot_id', $spot->id)->count(),
            'unique_visitors' => DB::table('visit_history')->where('tourist_spot_id', $spot->id)->distinct('tourist_id')->count('tourist_id'),
            'total_reviews'   => DB::table('reviews')->where('tourist_spot_id', $spot->id)->count(),
            'average_rating'  => DB::table('reviews')->where('tourist_spot_id', $spot->id)->avg('rating') ?? 0,
        ];

        $recentVisits = DB::table('visit_history')
            ->join('profiles', 'visit_history.tourist_id', '=', 'profiles.id')
            ->where('visit_history.tourist_spot_id', $spot->id)
            ->select('visit_history.*', 'profiles.full_name')
            ->orderBy('visit_history.visited_at', 'desc')
            ->limit(10)
            ->get();

        return view('admin.spots.show', compact('spot', 'stats', 'recentVisits'));
    }

    public function edit($id)
    {
        $spot = TouristAttraction::with(['amenities', 'activities'])->findOrFail($id);

        $spot->image_url = $this->getImageUrl($spot->image_url);
        if ($spot->images) {
            $spot->images = collect($spot->images)
                ->map(fn ($img) => $this->getImageUrl($img))
                ->toArray();
        }

        $categories = Category::where('type', 'tourist_spot')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $barangays = DB::table('barangays')
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name']);

        $amenitiesList  = Amenity::active()->ordered()->get();
        $activitiesList = Activity::active()->ordered()->get();

        return view('admin.spots.edit', compact('spot', 'categories', 'barangays', 'amenitiesList', 'activitiesList'));
    }

    public function update(Request $request, $id)
    {
        $spot = TouristAttraction::findOrFail($id);

        $validated = $request->validate([
            'name'                => 'required|string|max:255|unique:tourist_attractions,name,' . $id,
            'description'         => 'required|string',
            'category_id'         => 'required|integer|exists:categories,id',
            'barangay_id'         => 'required|integer|exists:barangays,id',
            'address'             => 'required|string',
            'latitude'            => 'nullable|numeric',
            'longitude'           => 'nullable|numeric',
            'contact_person'      => 'nullable|string|max:255',
            'contact_phone'       => 'nullable|string|max:50',
            'contact_email'       => 'nullable|email',
            'entrance_fee'        => 'nullable|numeric|min:0',
            'amenities'           => 'nullable|array',
            'activities'          => 'nullable|array',
            'operating_hours'     => 'nullable|array',
            'status'              => 'required|in:pending,approved,rejected',
            'is_active'           => 'boolean',
            'featured_image'      => 'nullable|image|mimes:jpeg,jpg,png|max:51200',
            'gallery_images.*'    => 'nullable|image|mimes:jpeg,jpg,png|max:20480',
            'remove_gallery'      => 'nullable|array',
            'keep_featured_image' => 'nullable|boolean',
        ], [
            'name.unique' => 'A tourist spot with this name already exists. Please choose a different name.',
        ]);

        if ($request->hasFile('featured_image')) {
            if ($spot->image_url) {
                Storage::disk('public')->delete($spot->image_url);
            }

            $featuredImage    = $request->file('featured_image');
            $featuredFileName = 'spots/' . $spot->id . '/featured.jpg';

            $manager      = new ImageManager(new Driver());
            $img          = $manager->read($featuredImage);
            $img->scale(width: 1000);

            $imageContent = $img->toJpeg(60);
            $path         = Storage::disk('public')->put($featuredFileName, $imageContent);

            if ($path) {
                $validated['image_url'] = $featuredFileName;
            } else {
                return back()
                    ->withErrors(['featured_image' => 'Failed to upload featured image.'])
                    ->withInput();
            }
        }

        $existingImages = $spot->images ?? [];

        if ($request->has('remove_gallery') && is_array($request->remove_gallery)) {
            foreach ($request->remove_gallery as $removeIndex) {
                if (isset($existingImages[$removeIndex])) {
                    Storage::disk('public')->delete($existingImages[$removeIndex]);
                    unset($existingImages[$removeIndex]);
                }
            }
            $existingImages = array_values($existingImages);
        }

        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $index => $galleryImage) {
                $galleryFileName = 'spots/' . $spot->id . '/gallery_' . time() . '_' . ($index + 1) . '.jpg';

                $manager = new ImageManager(new Driver());
                $img     = $manager->read($galleryImage);
                $img->scale(width: 800);

                $path = Storage::disk('public')->put($galleryFileName, $img->toJpeg(65));

                if ($path) {
                    $existingImages[] = $galleryFileName;
                }
            }
        }

        $validated['images'] = $existingImages;

        if ($spot->name !== $validated['name']) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        if ($validated['status'] === 'approved' && $spot->status !== 'approved') {
            $validated['approved_by'] = Auth::id();
            $validated['approved_at'] = now();
        }

        if (!isset($validated['is_active'])) {
            $validated['is_active'] = false;
        }

        $spot->update($validated);

        return redirect()->route('admin.spots.show', $spot->id)
            ->with('success', 'Tourist spot "' . $spot->name . '" updated successfully!');
    }

    private function generateQRCode($spot)
    {
        try {
            $qrContent = QrCode::format('svg')
                ->size(300)
                ->margin(1)
                ->errorCorrection('H')
                ->generate($spot->qr_code_data);

            $dataUri = 'data:image/svg+xml;base64,' . base64_encode($qrContent);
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

        return redirect()->route('admin.spots.show', $spot->id)
            ->with('success', 'QR code regenerated successfully!');
    }
}