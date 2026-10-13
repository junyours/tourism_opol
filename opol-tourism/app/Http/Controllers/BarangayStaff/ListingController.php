<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Product;
use App\Models\Category;
use App\Models\User;
use App\Support\UnavailableNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ListingController extends Controller
{
    // ── Helpers ───────────────────────────────────────────────────────────────

    private function getBarangayId(): ?int
    {
        // The staff user IS the profiles row, so its own barangay_id is the
        // answer. The profile relation / raw profiles lookup are only a
        // fallback (they used to run first, costing 1–2 queries per call).
        $user = Auth::user();

        return $user->barangay_id
            ?? $user->profile?->barangay_id
            ?? DB::table('profiles')->where('id', $user->id)->value('barangay_id')
            ?? null;
    }

    private function uploadImage(Request $request, string $folder, string $field = 'image'): ?string
    {
        $file = $request->file($field);

        if (!$file || !$file->isValid()) {
            return null;
        }

        return $file->storeAs($folder, Str::uuid() . '.' . $file->getClientOriginalExtension(), 'public');
    }

    private function deleteGalleryImages(?array $images): void
    {
        foreach ($images ?? [] as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    private function productValidationRules(): array
    {
        return [
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'category_id'    => 'required|integer|exists:categories,id',
            'price'          => 'required|numeric|min:0',
            'unit'           => 'nullable|string|max:50',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone'  => 'nullable|string|max:50',
            'contact_email'  => 'nullable|email',
        ];
    }

    // ── Index ─────────────────────────────────────────────────────────────────

    public function index()
    {
        $barangayId = $this->getBarangayId();

        if (!$barangayId) {
            return redirect()->route('barangay.dashboard')
                ->with('error', 'You are not assigned to any barangay.');
        }

        // Only the columns the page prints; categories/barangays as id+name.
        $services = Service::with('category:id,name')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->latest()->get();

        $products = Product::with(['category:id,name', 'barangay:id,name'])
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->latest()->get();

        $archivedServices = Service::with('category:id,name')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', true)
            ->latest('updated_at')->get();

        $archivedProducts = Product::with('category:id,name')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', true)
            ->latest('updated_at')->get();

        $productCategories = Category::where('is_active', true)->where('type', 'product')
            ->orderBy('name')->get(['id', 'name']);
        $serviceCategories = Category::where('is_active', true)->where('type', 'service')
            ->orderBy('name')->get(['id', 'name']);

        $archivedServiceCount  = $archivedServices->count();
        $archivedProductCount  = $archivedProducts->count();
        $archivedProviderCount = User::where('role', 'local_provider')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', true)
            ->count();

        return view('barangay-staff.listings.index', compact(
            'services', 'products',
            'archivedServices', 'archivedProducts',
            'productCategories', 'serviceCategories',
            'archivedServiceCount', 'archivedProductCount',
            'archivedProviderCount',
        ));
    }

    // ── Services ──────────────────────────────────────────────────────────────

    public function updateService(Request $request, $id)
    {
        $request->validate([
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        Service::findOrFail($id)->update([
            'latitude'  => $request->latitude  ?: null,
            'longitude' => $request->longitude ?: null,
        ]);

        return redirect()->route('barangay.listings.index', ['tab' => 'services'])
            ->with('success', 'Service location updated successfully!');
    }

    public function toggleService($id)
    {
        $service   = Service::findOrFail($id);
        $newStatus = !$service->is_active;
        $service->update(['is_active' => $newStatus]);

        if (!$newStatus) {
            UnavailableNotifier::forService((string) $service->id);
        }

        return redirect()->route('barangay.listings.index', ['tab' => 'services'])
            ->with('success', 'Service ' . ($newStatus ? 'activated' : 'deactivated') . ' successfully!');
    }

    public function destroyService($id)
    {
        $service = Service::findOrFail($id);
        $service->update(['is_archived' => true]);

        UnavailableNotifier::forService((string) $service->id);

        return redirect()->route('barangay.listings.index', ['tab' => 'services'])
            ->with('success', 'Service archived successfully!');
    }

    public function restoreService($id)
    {
        Service::findOrFail($id)->update(['is_archived' => false]);

        return redirect()->route('barangay.listings.index', ['tab' => 'services'])
            ->with('success', 'Service restored successfully!');
    }

    public function forceDeleteService($id)
    {
        $service = Service::findOrFail($id);

        // Told BEFORE the delete, while the name and its bookings can still be found.
        UnavailableNotifier::forService((string) $service->id);

        if ($service->image_url) {
            Storage::disk('public')->delete($service->image_url);
        }

        $service->delete();

        return redirect()->route('barangay.listings.index', ['tab' => 'services'])
            ->with('success', 'Service permanently deleted!');
    }

    // ── Service Detail (ratings/reviews + recent bookings) ──────────────────
    // Mirrors AdminSpotsController::show()'s structure and AJAX-partial-reload
    // pattern for the reviews list, adapted from the attraction reviews table
    // (tourist_spot_id, title, images, is_archived/deleted_at soft-delete) to
    // this app's actual service rating system: ServiceRating (service_id,
    // booking_id, rating, comment, is_anonymous, anonymous_name — no
    // title/images columns, no soft-delete columns), and bookings via
    // TourGuideBooking's services JSON array (see
    // ProviderApiController::bookingsForProviderQuery() for the same
    // whereJsonContains pattern, there scoped to a provider's own services —
    // here unscoped, since barangay staff can view any service in their
    // barangay, not just one provider's).
    public function showService(Request $request, $id)
    {
        $barangayId = $this->getBarangayId();

        $service = Service::with(['category:id,name', 'barangay:id,name', 'provider:id,full_name'])
            ->where('barangay_id', $barangayId)
            ->findOrFail($id);

        // ── Recent bookings — searchable + paginated.
        $bookingsQuery = \App\Models\TourGuideBooking::with('tourist:id,full_name')
            ->whereJsonContains('services', $service->id);

        $bookingSearch = $request->filled('bookings_search');
        if ($bookingSearch) {
            $term = $request->input('bookings_search');
            $bookingsQuery->whereHas('tourist', fn($q) => $q->where('full_name', 'LIKE', "%{$term}%"));
        }

        $bookings = $bookingsQuery
            ->orderByDesc('created_at')
            ->paginate(10, ['*'], 'bookings_page')
            ->withQueryString();

        // This service's own status inside each booking — ONE query for the
        // whole page (was one query per booking row).
        $statusByBooking = \App\Models\BookingServiceStatus::where('service_id', $service->id)
            ->whereIn('booking_id', $bookings->getCollection()->pluck('id'))
            ->pluck('status', 'booking_id');

        $bookings->getCollection()->transform(function ($booking) use ($statusByBooking) {
            $booking->service_status = $statusByBooking->get($booking->id) ?? $booking->status;
            return $booking;
        });

        // ── Reviews — count + average in ONE aggregate query.
        $agg = \App\Models\ServiceRating::where('service_id', $service->id)
            ->selectRaw('COUNT(*) AS c, AVG(rating) AS a')->first();

        $stats = [
            // Unsearched, the paginator total IS the booking count — skip a second JSON scan.
            'total_bookings' => $bookingSearch
                ? \App\Models\TourGuideBooking::whereJsonContains('services', $service->id)->count()
                : $bookings->total(),
            'total_reviews'  => (int) ($agg->c ?? 0),
            'average_rating' => (float) ($agg->a ?? 0),
        ];

        $reviewsQuery = \App\Models\ServiceRating::where('service_id', $service->id);

        if ($request->filled('reviews_search')) {
            $term = $request->input('reviews_search');
            $reviewsQuery->where(function ($q) use ($term) {
                $q->where('comment', 'LIKE', "%{$term}%")
                  ->orWhere('anonymous_name', 'LIKE', "%{$term}%");
            });
        }

        $reviews = $reviewsQuery
            ->orderBy('created_at', 'desc')
            ->paginate(10, ['*'], 'reviews_page')
            ->withQueryString();

        $bookingIds = $reviews->getCollection()->pluck('booking_id')->filter()->unique();
        $bookingTourists = $bookingIds->isEmpty()
            ? collect()
            : \App\Models\TourGuideBooking::with('tourist:id,full_name')
                ->whereIn('id', $bookingIds)
                ->get()
                ->keyBy('id');

        $reviews->getCollection()->transform(function ($review) use ($bookingTourists) {
            $booking = $bookingTourists->get($review->booking_id);
            $review->reviewer_name = $review->is_anonymous
                ? ($review->anonymous_name ?: 'Anonymous Traveler')
                : ($booking?->tourist?->full_name ?? 'Tourist');
            return $review;
        });

        // ── AJAX partial reload — each list refreshes independently.
        // The JS always sends an explicit ?partial=reviews or
        // ?partial=bookings so this can't be ambiguous (both lists can
        // carry their own search/page params on the same request URL
        // once either has been touched, e.g. after a delete refresh).
        if ($request->ajax() || $request->wantsJson()) {
            if ($request->input('partial') === 'bookings') {
                return response()->json([
                    'html'  => view('barangay-staff.listings._bookings_list', compact('bookings', 'service'))->render(),
                    'total' => $bookings->total(),
                ]);
            }
            return response()->json([
                'html'  => view('barangay-staff.listings._reviews_list', compact('reviews', 'service'))->render(),
                'total' => $reviews->total(),
            ]);
        }

        return view('barangay-staff.listings.show', compact('service', 'stats', 'bookings', 'reviews'));
    }

    // ── DELETE /barangay/listings/services/{id}/reviews/{reviewId} ──────────
    // Removes a single service rating — lets barangay staff take down an
    // offensive or vulgar review. Unlike AdminSpotsController::destroyReview()
    // (which soft-archives via is_archived/deleted_at columns the attraction
    // reviews table has), service_ratings has no such columns anywhere it's
    // referenced elsewhere in this codebase — this is a genuine, permanent
    // delete rather than a soft-archive.
    public function destroyServiceReview(Request $request, $id, $reviewId)
    {
        $review = \App\Models\ServiceRating::where('id', $reviewId)
            ->where('service_id', $id)
            ->first();

        if (!$review) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Review not found.'], 404);
            }
            return redirect()->route('barangay.services.show', $id)->with('error', 'Review not found.');
        }

        $review->delete();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Review deleted successfully.']);
        }
        return redirect()->route('barangay.services.show', $id)->with('success', 'Review deleted successfully.');
    }

    // ── Products ──────────────────────────────────────────────────────────────

    public function storeProduct(Request $request)
    {
        $request->validate(array_merge($this->productValidationRules(), [
            'stock_quantity'   => 'nullable|integer|min:0',
            'image'            => 'required|image|mimes:jpeg,jpg,png|max:2048',
            'gallery_images'   => 'nullable|array|max:9',
            'gallery_images.*' => 'image|mimes:jpeg,jpg,png|max:2048',
        ]));

        $barangayId = $this->getBarangayId();

        if (!$barangayId) {
            return redirect()->back()->with('error', 'You are not assigned to any barangay.');
        }

        $user = Auth::user();

        $galleryPaths = null;
        if ($request->hasFile('gallery_images')) {
            $galleryPaths = [];
            foreach ((array) $request->file('gallery_images') as $file) {
                if ($file && $file->isValid()) {
                    $galleryPaths[] = $file->storeAs(
                        'products/gallery',
                        Str::uuid() . '.' . $file->getClientOriginalExtension(),
                        'public'
                    );
                }
            }
            if (empty($galleryPaths)) {
                $galleryPaths = null;
            }
        }

        Product::create([
            'name'           => $request->name,
            'slug'           => Str::slug($request->name) . '-' . Str::random(6),
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price'          => $request->price,
            'unit'           => $request->unit,
            'stock_quantity' => $request->stock_quantity,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            'barangay_id'    => $barangayId,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $this->uploadImage($request, 'products'),
            'images'         => $galleryPaths,
            'status'         => 'approved',
            'is_active'      => true,
            'is_archived'    => false,
            'created_by'     => $user->id,
            'approved_by'    => $user->id,
            'approved_at'    => now(),
        ]);

        return redirect()->route('barangay.listings.index', ['tab' => 'products'])
            ->with('success', 'Product added successfully!');
    }

    public function updateProduct(Request $request, $id)
    {
        $request->validate($this->productValidationRules());

        $product = Product::findOrFail($id);

        // ── Parse slot_map ────────────────────────────────────────────────────
        $slotMap = [];
        if ($request->filled('slot_map')) {
            try {
                $decoded = json_decode($request->input('slot_map'), true);
                $slotMap = is_array($decoded) ? $decoded : [];
            } catch (\Exception $e) {
                $slotMap = [];
            }
        }

        // ── Upload new files indexed by fileIndex ─────────────────────────────
        $uploadedNewFiles = [];
        foreach ($request->allFiles() as $key => $file) {
            if (preg_match('/^new_file_(\d+)$/', $key, $m)) {
                $idx = (int) $m[1];
                if ($file && $file->isValid()) {
                    $uploadedNewFiles[$idx] = $file->storeAs(
                        'products',
                        Str::uuid() . '.' . $file->getClientOriginalExtension(),
                        'public'
                    );
                }
            }
        }

        // ── Resolve final ordered paths from slot_map ─────────────────────────
        $orderedPaths = [];
        foreach ($slotMap as $entry) {
            $kind = $entry['kind'] ?? null;

            if ($kind === 'existing') {
                $path = $entry['path'] ?? null;
                if ($path) {
                    $orderedPaths[] = $path;
                }
            } elseif ($kind === 'new') {
                $fileIndex = (int) ($entry['fileIndex'] ?? -1);
                if (isset($uploadedNewFiles[$fileIndex])) {
                    $orderedPaths[] = $uploadedNewFiles[$fileIndex];
                }
            }
        }

        // ── Delete old disk files no longer referenced ────────────────────────
        $allOldPaths = array_filter(array_merge(
            [$product->image_url],
            $product->images ?? []
        ));

        foreach ($allOldPaths as $oldPath) {
            if (!in_array($oldPath, $orderedPaths, true)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        // ── Split into featured + gallery ─────────────────────────────────────
        $featuredUrl  = $orderedPaths[0] ?? null;
        $galleryPaths = count($orderedPaths) > 1 ? array_values(array_slice($orderedPaths, 1)) : null;

        $product->update([
            'name'           => $request->name,
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price'          => $request->price,
            'unit'           => $request->unit,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $featuredUrl,
            'images'         => $galleryPaths,
        ]);

        return redirect()->route('barangay.listings.index', ['tab' => 'products'])
            ->with('success', 'Product updated successfully!');
    }

    public function toggleProduct($id)
    {
        $product   = Product::findOrFail($id);
        $newStatus = !$product->is_active;
        $product->update(['is_active' => $newStatus]);

        return redirect()->route('barangay.listings.index', ['tab' => 'products'])
            ->with('success', 'Product ' . ($newStatus ? 'activated' : 'deactivated') . ' successfully!');
    }

    public function destroyProduct($id)
    {
        Product::findOrFail($id)->update(['is_archived' => true]);

        return redirect()->route('barangay.listings.index', ['tab' => 'products'])
            ->with('success', 'Product archived successfully!');
    }

    public function restoreProduct($id)
    {
        Product::findOrFail($id)->update(['is_archived' => false]);

        return redirect()->route('barangay.listings.index', ['tab' => 'products'])
            ->with('success', 'Product restored successfully!');
    }

    public function forceDeleteProduct($id)
    {
        $product = Product::findOrFail($id);

        if ($product->image_url) {
            Storage::disk('public')->delete($product->image_url);
        }

        $this->deleteGalleryImages($product->images);

        $product->delete();

        return redirect()->route('barangay.listings.index', ['tab' => 'products'])
            ->with('success', 'Product permanently deleted!');
    }
}