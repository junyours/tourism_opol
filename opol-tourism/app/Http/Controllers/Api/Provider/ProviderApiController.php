<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceRating;
use App\Models\BookingServiceStatus;
use App\Models\Category;
use App\Models\Barangay;
use App\Models\ServiceAvailability;
use App\Support\UnavailableNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProviderApiController extends Controller
{
    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveBarangayId(Request $request): ?int
    {
        if ($request->filled('barangay_id')) {
            return (int) $request->barangay_id;
        }

        if ($request->filled('barangay')) {
            $barangay = Barangay::where('name', $request->barangay)->first();
            if ($barangay) return $barangay->id;
        }

        $user = Auth::user();

        if (!empty($user->barangay_id)) {
            return (int) $user->barangay_id;
        }

        $fromProfile = DB::table('profiles')
            ->where('user_id', $user->id)
            ->value('barangay_id')
            ?? DB::table('profiles')
                ->where('id', $user->id)
                ->value('barangay_id');

        return $fromProfile ? (int) $fromProfile : null;
    }

    private function handleImage(Request $request, string $folder, ?string $existing = null, string $field = 'image_url'): ?string
    {
        if ($request->hasFile($field) && $request->file($field)->isValid()) {
            if ($existing && !str_starts_with($existing, 'http')) {
                Storage::disk('public')->delete($existing);
            }
            return $request->file($field)->store($folder, 'public');
        }

        if (!$request->filled($field)) {
            return $existing;
        }

        $imageData = $request->$field;

        if (str_starts_with($imageData, 'data:image')) {
            if ($existing && !str_starts_with($existing, 'http')) {
                Storage::disk('public')->delete($existing);
            }
            return $this->saveBase64Image($imageData, $folder);
        }

        if (str_starts_with($imageData, 'http')) {
            return $existing;
        }

        return $imageData;
    }

    private function saveBase64Image(string $base64, string $folder): string
    {
        $data     = preg_replace('/^data:image\/\w+;base64,/', '', $base64);
        $decoded  = base64_decode($data);
        $filename = Str::uuid() . '.jpg';
        $path     = $folder . '/' . $filename;
        Storage::disk('public')->put($path, $decoded);
        return $path;
    }

    private function buildUrl(?string $url): ?string
    {
        if (!$url) return null;
        if (str_starts_with($url, 'http')) return $url;
        return request()->getSchemeAndHttpHost() . '/storage/' . $url;
    }

    private function decodeOperatingHours(Request $request, ?array $existing = null): ?array
    {
        if (!$request->has('operating_hours')) {
            return $existing;
        }

        $raw = $request->operating_hours;

        if (!$raw) {
            return null;
        }

        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $existing;
    }

    private function cleanGalleryImages(array $images): array
    {
        return array_values(
            array_filter($images, fn($img) => is_string($img) && trim($img) !== '')
        );
    }

    /**
     * @param object|false|null $ratingAgg pre-fetched aggregate row (false = no ratings);
     *        null = look it up (single-service calls).
     */
    private function formatService(Service $service, $ratingAgg = null): array
    {
        $galleryImages = collect($service->images ?? [])
            ->filter(fn($img) => is_string($img) && trim($img) !== '')
            ->map(fn($img) => $this->buildUrl($img))
            ->filter()
            ->values()
            ->toArray();

        // Lets the provider see feedback on their own service — same
        // aggregate query as the tourist-facing ServiceApiController.
        if ($ratingAgg === null) {
            $ratingAgg = ServiceRating::where('service_id', $service->id)
                ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as review_count')
                ->first();
        }

        return [
            'id'              => $service->id,
            'name'            => $service->name,
            'description'     => $service->description,
            'barangay_id'     => $service->barangay_id,
            'barangay'        => $service->barangay?->name,
            'category_id'     => $service->category_id,
            'category'        => $service->category?->name,
            'price'           => $service->price,
            'base_fare'       => $service->base_fare,
            'price_per_km'    => $service->price_per_km,
            'max_passengers'  => $service->max_passengers,
            'vehicle_type'                 => $service->vehicle_type,
            'license_image'                => $this->buildUrl($service->license_image),
            'license_expiry'               => $service->license_expiry?->toDateString(),
            'vehicle_registration_image'   => $this->buildUrl($service->vehicle_registration_image),
            'vehicle_registration_expiry'  => $service->vehicle_registration_expiry?->toDateString(),
            'unit'            => $service->unit,
            'provider_name'   => $service->provider_name,
            'address'         => $service->address,
            'latitude'        => $service->latitude,
            'longitude'       => $service->longitude,
            'image_url'       => $this->buildUrl($service->image_url),
            'images'          => $galleryImages,
            'contact_person'  => $service->contact_person,
            'contact_phone'   => $service->contact_phone,
            'contact_email'   => $service->contact_email,
            'operating_hours' => $service->operating_hours,
            'status'          => $service->status,
            'rejection_reason'=> $service->rejection_reason,
            'is_active'       => $service->is_active,
            'is_archived'     => $service->is_archived,
            'available_until' => $service->available_until,
            'created_at'      => $service->created_at?->toDateTimeString(),
            'archived_at'     => $service->is_archived
                                    ? $service->updated_at?->toDateTimeString()
                                    : null,
            'average_rating'  => ($ratingAgg && $ratingAgg->avg_rating !== null) ? round((float) $ratingAgg->avg_rating, 1) : null,
            'review_count'    => (int) ($ratingAgg->review_count ?? 0),
        ];
    }

    private function formatUser($user): array
    {
        return [
            'id'          => $user->id,
            'full_name'   => $user->full_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'bio'         => $user->bio,
            'avatar_url'  => $user->avatar_url,
            'barangay_id' => $user->barangay_id,
            'role'        => $user->role,
        ];
    }

    // ── Profile ───────────────────────────────────────────────────────────────

    public function updateProfile(Request $request)
    {
        $request->validate([
            'full_name' => 'required|string|max:255',
            'phone'     => 'nullable|string|max:20',
            'bio'       => 'nullable|string|max:500',
        ]);

        $user = Auth::user();
        $user->update([
            'full_name' => $request->full_name,
            'phone'     => $request->phone,
            'bio'       => $request->bio,
        ]);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user'    => $this->formatUser($user->fresh()),
        ]);
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096',
        ]);

        $user = Auth::user();

        if ($user->avatar_url && !str_starts_with($user->avatar_url, 'http')) {
            Storage::disk('public')->delete($user->avatar_url);
        } elseif ($user->avatar_url && str_contains($user->avatar_url, '/storage/avatars/')) {
            $old = str_replace(url('storage') . '/', '', $user->avatar_url);
            Storage::disk('public')->delete($old);
        }

        $path    = $request->file('avatar')->store('avatars', 'public');
        $fullUrl = url('storage/' . $path);

        $user->update(['avatar_url' => $fullUrl]);

        return response()->json([
            'message'    => 'Avatar updated.',
            'avatar_url' => $fullUrl,
            'user'       => $this->formatUser($user->fresh()),
        ]);
    }

    // ── Stats ─────────────────────────────────────────────────────────────────

    public function stats()
    {
        $user = Auth::user();

        // One query for the three service counts instead of three.
        $svcCounts = Service::where('created_by', $user->id)->where('is_archived', false)
            ->selectRaw("COUNT(*) AS total, COALESCE(SUM(status = 'pending'), 0) AS pending, COALESCE(SUM(status = 'approved'), 0) AS approved")
            ->first();
        $services = (int) ($svcCounts->total ?? 0);
        $pending  = (int) ($svcCounts->pending ?? 0);
        $approved = (int) ($svcCounts->approved ?? 0);

        // Bookings are counted EXACTLY the way the Bookings tab lists them (the same
        // two helpers myBookings() uses), so the dashboard and that tab can't disagree.
        // This used to look at service-only bookings alone, which left out Custom
        // Tours whose add-on services need this provider's approval.
        $myServiceIds  = $this->myServiceIds($user);
        $bookingsQuery = empty($myServiceIds) ? null : $this->bookingsForProviderQuery($myServiceIds);
        $totalBookings = $bookingsQuery ? (clone $bookingsQuery)->count() : 0;
        $newBookings   = $bookingsQuery ? (clone $bookingsQuery)->whereDate('created_at', today())->count() : 0;

        // The requests that are waiting on THIS provider right now — what the
        // dashboard's "new booking" notification is built from.
        [$pendingRequests, $requests] = $this->pendingRequestsFor($myServiceIds);

        return response()->json([
            'services'         => $services,
            'pending'          => $pending,      // services still waiting for admin approval
            'approved'         => $approved,
            'bookings'         => $totalBookings,
            'new_bookings'     => $newBookings,  // bookings created today
            'pending_requests' => $pendingRequests,
            'requests'         => $requests,     // newest first, up to 10
        ]);
    }

    // Booking requests with one of this provider's own services still 'pending' — i.e.
    // waiting for THEIR yes or no. Same rule as the Bookings tab's "Needs Action":
    //   - the provider's own row is pending (a booking that's only waiting on ANOTHER
    //     provider's service doesn't count), and
    //   - the booking itself is still alive: pending, or (custom tours) accepted by the
    //     guide — a rejected / cancelled / expired one has nothing left to answer.
    // Returns [total waiting, the newest 10 as a short list].
    private function pendingRequestsFor(array $myServiceIds): array
    {
        if (empty($myServiceIds)) return [0, []];

        $rowsByBooking = [];
        $serviceIds    = [];
        foreach (BookingServiceStatus::whereIn('service_id', $myServiceIds)->where('status', 'pending')->get() as $row) {
            $rowsByBooking[$row->booking_id][] = $row;
            $serviceIds[$row->service_id] = true;
        }
        if (!$rowsByBooking) return [0, []];

        $names = Service::whereIn('id', array_keys($serviceIds))->pluck('name', 'id')->all();

        $bookings = \App\Models\TourGuideBooking::whereIn('id', array_keys($rowsByBooking))
            ->whereIn('booking_type', ['service_only', 'custom'])
            ->whereIn('status', ['pending', 'accepted'])
            ->with('tourist')
            ->orderByDesc('created_at')
            ->get();

        $list = [];
        foreach ($bookings as $b) {
            $mine     = $rowsByBooking[$b->id] ?? [];
            $isCustom = $b->booking_type === 'custom';

            // The same 12-hour clocks the auto-cancel / auto-reject commands run on:
            // a custom tour's service from its own row's last update, a service-only
            // booking from when it was made.
            $respondBy = null;
            if ($isCustom) {
                foreach ($mine as $row) {
                    $t = \Carbon\Carbon::parse($row->updated_at)->addHours(12);
                    if ($respondBy === null || $t->getTimestamp() < $respondBy->getTimestamp()) $respondBy = $t;
                }
            } elseif ($b->created_at) {
                $respondBy = \Carbon\Carbon::parse($b->created_at)->addHours(12);
            }

            // The date that matters to THIS provider: for a custom tour, the EARLIEST of
            // their own pending services' dates (what needs answering first) — not the
            // whole tour's date range; otherwise the booking's own date.
            $when = $b->booking_date;
            if ($isCustom) {
                $dates = [];
                foreach ($mine as $row) {
                    $d = $row->service_check_in ?? $row->service_date;
                    if ($d) $dates[] = \Carbon\Carbon::parse($d)->toDateString();
                }
                if ($dates) { sort($dates); $when = $dates[0]; }
            }

            $list[] = [
                'id'            => $b->id,
                'booking_type'  => $b->booking_type,
                'tourist_name'  => $b->tourist?->full_name,
                'service_names' => array_values(array_map(fn($r) => $names[$r->service_id] ?? 'Service', $mine)),
                'booking_date'  => $when ? \Carbon\Carbon::parse($when)->toDateString() : null,
                'created_at'    => $b->created_at ? \Carbon\Carbon::parse($b->created_at)->toIso8601String() : null,
                'respond_by'    => $respondBy?->toIso8601String(),
            ];
        }

        return [count($list), array_slice($list, 0, 10)];
    }

    // ── Categories ────────────────────────────────────────────────────────────

    public function categories(Request $request)
    {
        $query = Category::where('is_active', true);

        try {
            $query->where('is_archived', false);
        } catch (\Exception $e) {}

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        return response()->json($query->orderBy('name')->get(['id', 'name', 'type']));
    }

    // ── Services ──────────────────────────────────────────────────────────────

    public function myServices()
    {
        $user = Auth::user();

        $services = Service::with(['category', 'barangay'])
            ->where('created_by', $user->id)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $this->formatServiceList($services),
        ]);
    }

    public function archivedServices()
    {
        $user = Auth::user();

        $services = Service::with(['category', 'barangay'])
            ->where('created_by', $user->id)
            ->where('is_archived', true)
            ->orderBy('updated_at', 'desc')
            ->get();

        return response()->json([
            'data' => $this->formatServiceList($services),
        ]);
    }

    // ONE grouped rating query for the whole list instead of one per service.
    private function formatServiceList($services)
    {
        $aggs = ServiceRating::whereIn('service_id', $services->pluck('id'))
            ->selectRaw('service_id, AVG(rating) as avg_rating, COUNT(*) as review_count')
            ->groupBy('service_id')
            ->get()
            ->keyBy('service_id');

        return $services->map(fn($s) => $this->formatService($s, $aggs->get($s->id) ?? false))->values();
    }

    public function storeService(Request $request)
    {
        $isTransport = (int) $request->category_id === Service::TRANSPORTATION_CATEGORY_ID;

        $request->validate([
            'name'          => 'required|string|max:255',
            'latitude'      => 'required|numeric',
            'longitude'     => 'required|numeric',
            'category_id'   => 'nullable|integer|exists:categories,id',
            'price'         => 'nullable|numeric|min:0',
            // Only meaningful for transportation-category services —
            // left optional here rather than conditionally required on
            // category_id, since the mobile form itself controls when
            // these fields are actually shown/collected.
            'base_fare'     => 'nullable|numeric|min:0',
            'price_per_km'  => 'nullable|numeric|min:0',
            // Capped at 10 — no real passenger vehicle in this context
            // carries more, and without an upper bound a stray typo
            // (e.g. a phone number accidentally entered here) can
            // produce a value too large for the column's integer type,
            // causing a raw SQL error instead of a clean validation
            // message.
            'max_passengers'=> 'nullable|integer|min:1|max:10',
            'contact_email' => 'nullable|email',
            // Vehicle type + credentials — required specifically when
            // category_id is transportation, never for any other
            // category. An already-expired license/registration is
            // rejected outright (after:today) rather than accepted and
            // silently flagged, since it's not something a barangay
            // reviewer should have to catch manually.
            'vehicle_type'                 => 'required_if:category_id,' . Service::TRANSPORTATION_CATEGORY_ID . '|nullable|in:motorcycle,tricycle,van,jeep',
            'license_image'                => 'required_if:category_id,' . Service::TRANSPORTATION_CATEGORY_ID,
            'license_expiry'               => 'required_if:category_id,' . Service::TRANSPORTATION_CATEGORY_ID . '|nullable|date|after:today',
            'vehicle_registration_image'   => 'required_if:category_id,' . Service::TRANSPORTATION_CATEGORY_ID,
            'vehicle_registration_expiry'  => 'required_if:category_id,' . Service::TRANSPORTATION_CATEGORY_ID . '|nullable|date|after:today',
        ]);

        $user           = Auth::user();
        $barangayId     = $this->resolveBarangayId($request);
        $imageUrl       = $this->handleImage($request, 'services');
        $operatingHours = $this->decodeOperatingHours($request);

        // Same upload handling as the main service photo, reused via the
        // now-generalized handleImage() — separate storage folder since
        // these are verification documents, not service gallery photos.
        $licenseImage      = $isTransport ? $this->handleImage($request, 'services/credentials', null, 'license_image') : null;
        $vehicleRegImage   = $isTransport ? $this->handleImage($request, 'services/credentials', null, 'vehicle_registration_image') : null;

        $galleryImages = [];

        if ($request->hasFile('images')) {
            foreach ((array) $request->file('images') as $file) {
                if ($file && $file->isValid()) {
                    $galleryImages[] = $file->store('services/gallery', 'public');
                }
            }
        }

        if ($request->has('images') && is_array($request->images)) {
            foreach ($request->images as $img) {
                if (!$img || !is_string($img)) continue;
                if (str_starts_with($img, 'data:image')) {
                    $galleryImages[] = $this->saveBase64Image($img, 'services/gallery');
                } elseif (!str_starts_with($img, 'http')) {
                    $galleryImages[] = $img;
                }
            }
        }

        $galleryImages = $this->cleanGalleryImages($galleryImages);

        $service = Service::create([
            'name'            => $request->name,
            'slug'            => Str::slug($request->name) . '-' . Str::random(6),
            'description'     => $request->description,
            'category_id'     => $request->category_id,
            'price'           => $request->price      ?? 0,
            'base_fare'       => $request->base_fare,
            'price_per_km'    => $request->price_per_km,
            'max_passengers'  => $request->max_passengers,
            'vehicle_type'                 => $isTransport ? $request->vehicle_type : null,
            'license_image'                => $licenseImage,
            'license_expiry'               => $isTransport ? $request->license_expiry : null,
            'vehicle_registration_image'   => $vehicleRegImage,
            'vehicle_registration_expiry'  => $isTransport ? $request->vehicle_registration_expiry : null,
            'unit'            => $request->unit,
            'provider_name'   => $request->provider_name,
            // The authenticated provider creating this service IS its
            // real provider — no reason to leave this unset and rely on
            // a separate admin linking step for services created from
            // here on. This was previously omitted entirely, which is
            // why every service (not just old ones) has been coming out
            // with provider_id still null.
            'provider_id'     => $user->id,
            'barangay_id'     => $barangayId,
            'address'         => $request->address,
            'latitude'        => $request->latitude,
            'longitude'       => $request->longitude,
            'image_url'       => $imageUrl,
            'images'          => empty($galleryImages) ? null : $galleryImages,
            'contact_person'  => $request->contact_person,
            'contact_phone'   => $request->contact_phone,
            'contact_email'   => $request->contact_email,
            'operating_hours' => $operatingHours,
            // FIX: every new service previously went straight to
            // 'approved' with no review at all. Transport services now
            // start 'pending' instead — their vehicle/credential
            // documents genuinely need a barangay to actually look at
            // them before this service can accept bookings. Every other
            // category keeps the existing auto-approve behavior
            // completely unchanged.
            'status'          => $isTransport ? 'pending' : 'approved',
            'is_active'       => true,
            'is_archived'     => false,
            'created_by'      => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => $isTransport
                ? 'Service submitted — your vehicle and credentials are now pending barangay approval.'
                : 'Service submitted successfully.',
            'data'    => $this->formatService($service->load(['category', 'barangay'])),
        ], 201);
    }

    public function showService($id)
    {
        $user    = Auth::user();
        $service = Service::with(['category', 'barangay'])
            ->where('id', $id)
            ->where('created_by', $user->id)
            ->firstOrFail();

        return response()->json($this->formatService($service));
    }

    public function updateService(Request $request, $id)
    {
        $user    = Auth::user();
        $service = Service::where('id', $id)
            ->where('created_by', $user->id)
            ->firstOrFail();

        // Whichever category the service ends up as after this update —
        // its own current one unless the request is actually changing it.
        $effectiveCategoryId = $request->filled('category_id') ? (int) $request->category_id : (int) $service->category_id;
        $isTransport = $effectiveCategoryId === Service::TRANSPORTATION_CATEGORY_ID;

        $request->validate([
            'name'          => 'sometimes|required|string|max:255',
            'latitude'      => 'sometimes|required|numeric',
            'longitude'     => 'sometimes|required|numeric',
            'category_id'   => 'nullable|integer|exists:categories,id',
            'price'         => 'nullable|numeric|min:0',
            'base_fare'     => 'nullable|numeric|min:0',
            'price_per_km'  => 'nullable|numeric|min:0',
            'max_passengers'=> 'nullable|integer|min:1|max:10',
            'contact_email' => 'nullable|email',
            // Same required_if pattern as storeService() — only enforced
            // when the service is (or is becoming) transportation. An
            // existing transport service that already has valid
            // credentials on file isn't forced to re-upload them on
            // every unrelated edit (see $credentialsChanged below) —
            // this validation only fires when the request actually
            // includes these fields.
            'vehicle_type'                 => 'nullable|in:motorcycle,tricycle,van,jeep',
            'license_expiry'               => 'nullable|date|after:today',
            'vehicle_registration_expiry'  => 'nullable|date|after:today',
        ]);

        $barangayId = $service->barangay_id;
        if ($request->filled('barangay') || $request->filled('barangay_id')) {
            $barangayId = $this->resolveBarangayId($request);
        }

        $operatingHours = $this->decodeOperatingHours($request, $service->operating_hours);

        $oldImageUrl      = $service->image_url;
        $oldGallery       = $service->images ?? [];
        $allExistingPaths = array_values(array_filter(
            array_merge([$oldImageUrl], $oldGallery),
            fn($p) => is_string($p) && $p !== ''
        ));

        if ($request->hasFile('image_url') && $request->file('image_url')->isValid()) {
            $imageUrl = $request->file('image_url')->store('services', 'public');
        } elseif ($request->filled('featured_image_url')) {
            $sentUrl      = $request->featured_image_url;
            $resolvedPath = collect($allExistingPaths)->first(
                fn($path) => str_ends_with($sentUrl, ltrim($path, '/'))
            );
            $imageUrl = $resolvedPath ?? $oldImageUrl;
        } else {
            $imageUrl = $oldImageUrl;
        }

        $hasNewFiles = $request->hasFile('images');
        $hasExisting = $request->has('existing_images');
        $hasDemoted  = $request->filled('demoted_image_url');

        $galleryImages = $oldGallery;

        if ($hasNewFiles || $hasExisting || $hasDemoted) {
            $galleryImages = [];

            if ($hasDemoted) {
                $demotedUrl  = $request->demoted_image_url;
                $demotedPath = collect($allExistingPaths)->first(
                    fn($path) => str_ends_with($demotedUrl, ltrim($path, '/'))
                );
                if ($demotedPath) {
                    $galleryImages[] = $demotedPath;
                }
            }

            if ($hasExisting && is_array($request->existing_images)) {
                foreach ($request->existing_images as $img) {
                    if (!$img || !is_string($img)) continue;
                    $match = collect($allExistingPaths)->first(
                        fn($path) => str_ends_with($img, ltrim($path, '/'))
                    );
                    if ($match) {
                        $galleryImages[] = $match;
                    }
                }
            }

            if ($hasNewFiles) {
                foreach ((array) $request->file('images') as $file) {
                    if ($file && $file->isValid()) {
                        $galleryImages[] = $file->store('services/gallery', 'public');
                    }
                }
            }

            $galleryImages = $this->cleanGalleryImages($galleryImages);
        }

        if ($request->hasFile('image_url') && $oldImageUrl && !str_starts_with($oldImageUrl, 'http')) {
            if (!in_array($oldImageUrl, $galleryImages, true)) {
                Storage::disk('public')->delete($oldImageUrl);
            }
        }

        // Credential documents — only ever touched when this is (or is
        // becoming) a transportation service. handleImage() preserves
        // the existing file when the request doesn't actually include a
        // new one, same behavior as the main service photo above.
        $licenseImage    = $isTransport ? $this->handleImage($request, 'services/credentials', $service->license_image, 'license_image') : $service->license_image;
        $vehicleRegImage = $isTransport ? $this->handleImage($request, 'services/credentials', $service->vehicle_registration_image, 'vehicle_registration_image') : $service->vehicle_registration_image;

        // Detects whether THIS specific request actually changed any of
        // the 5 vehicle/credential fields — an unrelated edit (price,
        // description, gallery photos) to an already-approved transport
        // service should NOT force it back through barangay review; only
        // a genuine change to the credentials themselves should. Image
        // changes are detected by comparing the resolved path against
        // what was already on file, since handleImage() already
        // collapses "no new file sent" down to the existing value.
        $credentialsChanged = $isTransport && (
            ($request->filled('vehicle_type') && $request->vehicle_type !== $service->vehicle_type) ||
            ($request->filled('license_expiry') && (string) $request->license_expiry !== (string) $service->license_expiry) ||
            ($request->filled('vehicle_registration_expiry') && (string) $request->vehicle_registration_expiry !== (string) $service->vehicle_registration_expiry) ||
            $licenseImage !== $service->license_image ||
            $vehicleRegImage !== $service->vehicle_registration_image
        );

        $updateData = [
            'name'            => $request->name           ?? $service->name,
            'description'     => $request->description    ?? $service->description,
            'category_id'     => $request->category_id    ?? $service->category_id,
            'barangay_id'     => $barangayId,
            'price'           => $request->price          ?? $service->price,
            'base_fare'       => $request->base_fare      ?? $service->base_fare,
            'price_per_km'    => $request->price_per_km   ?? $service->price_per_km,
            'max_passengers'  => $request->max_passengers ?? $service->max_passengers,
            'vehicle_type'                 => $isTransport ? ($request->vehicle_type ?? $service->vehicle_type) : null,
            'license_image'                => $isTransport ? $licenseImage : null,
            'license_expiry'               => $isTransport ? ($request->license_expiry ?? $service->license_expiry) : null,
            'vehicle_registration_image'   => $isTransport ? $vehicleRegImage : null,
            'vehicle_registration_expiry'  => $isTransport ? ($request->vehicle_registration_expiry ?? $service->vehicle_registration_expiry) : null,
            'unit'            => $request->unit            ?? $service->unit,
            'provider_name'   => $request->provider_name  ?? $service->provider_name,
            'address'         => $request->address         ?? $service->address,
            'latitude'        => $request->latitude        ?? $service->latitude,
            'longitude'       => $request->longitude       ?? $service->longitude,
            'image_url'       => $imageUrl,
            'images'          => empty($galleryImages) ? null : $galleryImages,
            'contact_person'  => $request->contact_person ?? $service->contact_person,
            'contact_phone'   => $request->contact_phone  ?? $service->contact_phone,
            'contact_email'   => $request->contact_email  ?? $service->contact_email,
            'operating_hours' => $operatingHours,
        ];

        // FIX: credential changes on an already-live transport service
        // previously had no effect on its approval status at all — a
        // provider could swap in a fake or already-expired license photo
        // and the service would just keep running, since nothing ever
        // sent it back to a barangay for review. Only actually resets
        // status when $credentialsChanged is true (see above) — every
        // other kind of edit leaves the service's current status
        // untouched.
        if ($credentialsChanged) {
            $updateData['status'] = 'pending';
        }

        if ($request->has('is_active')) {
            $updateData['is_active']       = $request->is_active;
            $updateData['available_until'] = $request->available_until ?? null;
        }

        $service->update($updateData);

        // Switched off, or sent back for approval: tourists with an unpaid booking are told now.
        if ($credentialsChanged || ($request->has('is_active') && !filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN))) {
            UnavailableNotifier::forService((string) $service->id);
        }

        return response()->json([
            'success' => true,
            'message' => $credentialsChanged
                ? 'Service updated — your new credentials are now pending barangay approval.'
                : 'Service updated successfully.',
            'data'    => $this->formatService($service->fresh(['category', 'barangay'])),
        ]);
    }

    public function archiveService($id)
    {
        $user    = Auth::user();
        $service = Service::where('id', $id)
            ->where('created_by', $user->id)
            ->firstOrFail();

        $service->update([
            'is_archived' => true,
            'is_active'   => false,
            'updated_at'  => now(),
        ]);

        UnavailableNotifier::forService((string) $service->id);

        return response()->json([
            'success' => true,
            'message' => 'Service archived.',
        ]);
    }

    public function restoreService($id)
    {
        $user    = Auth::user();
        $service = Service::where('id', $id)
            ->where('created_by', $user->id)
            ->firstOrFail();

        $service->update([
            'is_archived'     => false,
            'is_active'       => true,
            'available_until' => null,
            'updated_at'      => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Service restored.',
            'data'    => $this->formatService($service->fresh(['category', 'barangay'])),
        ]);
    }

    public function deleteService($id)
    {
        $user    = Auth::user();
        $service = Service::where('id', $id)
            ->where('created_by', $user->id)
            ->firstOrFail();

        if ($service->image_url && !str_starts_with($service->image_url, 'http')) {
            Storage::disk('public')->delete($service->image_url);
        }

        foreach ($service->images ?? [] as $path) {
            if ($path && is_string($path) && !str_starts_with($path, 'http')) {
                Storage::disk('public')->delete($path);
            }
        }

        // Told BEFORE the delete, while the service name and its bookings can still be found.
        UnavailableNotifier::forService((string) $service->id);

        $service->delete();

        return response()->json([
            'success' => true,
            'message' => 'Service deleted.',
        ]);
    }

    // ── Bookings ──────────────────────────────────────────────────────────────
    // Previously read/wrote a 'provider_bookings' table that doesn't exist
    // anywhere in the actual database — every call to either of these two
    // methods would have crashed outright. Rebuilt to work against the real
    // table (tour_guide_bookings), matching where service_only bookings are
    // actually created (see ServiceOnlyBookingController). A provider has no
    // direct foreign key on that table — ownership is derived by checking
    // whether the booking's services JSON array contains any service this
    // provider owns (services.provider_id).
    private function myServiceIds($user): array
    {
        return Service::where('provider_id', $user->id)->pluck('id')->all();
    }

    private function bookingsForProviderQuery(array $myServiceIds)
    {
        // service_only bookings, plus Custom Tours (whose add-on
        // services also need their own provider's approval). A custom
        // tour drops out of the provider's list once the guide has
        // rejected it or it was cancelled — there's nothing left to
        // approve.
        $query = \App\Models\TourGuideBooking::where(function ($q) {
            $q->where('booking_type', 'service_only')
              ->orWhere(function ($q2) {
                  $q2->where('booking_type', 'custom')->whereNotIn('status', ['rejected', 'cancelled']);
              });
        });

        // No services of their own = nothing to see. (An empty group of
        // OR-clauses below would otherwise add no condition at all.)
        if (empty($myServiceIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($myServiceIds) {
            foreach ($myServiceIds as $sid) {
                $q->orWhereJsonContains('services', $sid);
            }
        });
    }

    // Per-service details for a CUSTOM tour, keyed by service id. A
    // custom tour keeps each add-on service's own date/time/route on its
    // BookingServiceStatus row (there's no single booking-level date or
    // route like service_only has), and its total also contains the
    // itinerary charge — so service_only's "total minus the others"
    // amount would be wrong here. Same cost formulas as
    // CustomBookingController::store().
    // Everything the booking formatters need for MANY bookings at once, in 4
    // queries total (statuses, services, ratings) instead of ~5-6 per booking.
    private function preloadForBookings($bookings): array
    {
        $bookings   = collect($bookings);
        $bookingIds = $bookings->pluck('id')->all();

        $rows    = BookingServiceStatus::whereIn('booking_id', $bookingIds)->get()->groupBy('booking_id');
        $ratings = ServiceRating::whereIn('booking_id', $bookingIds)->get()->groupBy('booking_id');

        $serviceIds = $bookings->flatMap(fn($b) => $b->services ?? [])
            ->merge($rows->flatten(1)->pluck('service_id'))
            ->filter()->unique()->values()->all();
        $services = Service::whereIn('id', $serviceIds)->get()->keyBy('id');

        return compact('rows', 'ratings', 'services');
    }

    private function customServiceInfo(\App\Models\TourGuideBooking $b, ?array $pre = null): array
    {
        $rows     = $pre ? ($pre['rows']->get($b->id) ?? collect()) : BookingServiceStatus::where('booking_id', $b->id)->get();
        $services = $pre ? $pre['services'] : Service::whereIn('id', $rows->pluck('service_id'))->get()->keyBy('id');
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

            $out[$s->id] = [
                'amount'       => round((float) $amount, 2),
                'base_fare'    => $s->base_fare,
                'price_per_km' => $s->price_per_km,
                'price'        => $s->price,
                'nights'       => $nights,
                'date'         => $toDate($row->service_date),
                'time'         => $row->service_time ? substr($row->service_time, 0, 5) : null,
                'check_in'     => $checkIn,
                'check_out'    => $checkOut,
                // Same JSON shape service_only stores in meeting_point, so
                // the existing "View Route" button can read it as-is.
                'route_json'   => $row->service_meeting_point,
            ];
        }
        return $out;
    }

    // Tells the tourist about a provider's decision on one of their
    // custom-tour services, and — once the guide has accepted AND this
    // was the last outstanding service — that it's now time to pay.
    private function notifyTouristOfServiceDecision(\App\Models\TourGuideBooking $booking, string $serviceId, string $status, ?string $reason): void
    {
        $name     = Service::find($serviceId)?->name ?? 'A service';
        $approved = $status === 'approved';

        $insert = function (string $title, string $message) use ($booking) {
            \Illuminate\Support\Facades\DB::table('notifications')->insert([
                'id'           => (string) \Illuminate\Support\Str::uuid(),
                'user_id'      => $booking->tourist_id,
                'title'        => $title,
                'message'      => $message,
                'type'         => 'booking',
                'related_type' => 'booking',
                'related_id'   => $booking->id,
                'is_read'      => false,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        };

        if ($approved) {
            $insert('✅ Service approved', "{$name} was approved by its provider.");
        } else {
            $insert('❌ Service declined', "{$name} was declined by its provider" . ($reason ? ": {$reason}" : '.') . ' Open your booking to remove it or cancel.');
        }

        if ($approved && $booking->status === 'accepted'
            && !BookingServiceStatus::where('booking_id', $booking->id)->where('status', '!=', 'approved')->exists()) {
            $insert('💳 Ready to pay', 'Your guide and every provider have approved your custom tour. You can now pay the 20% downpayment.');
        }
    }

    // Same exact calculation TouristBookingApiController's own
    // computeServiceOnlyAmounts uses — copied rather than shared across
    // controllers, but kept byte-for-byte identical so a service's
    // amount never differs between what the tourist and the provider
    // each see for the same booking.
    private function computeServiceOnlyAmounts(\App\Models\TourGuideBooking $b, ?array $pre = null)
    {
        $services = $pre
            ? collect($b->services ?? [])->map(fn($sid) => $pre['services']->get($sid))->filter()->unique('id')->values()
            : Service::whereIn('id', $b->services ?? [])
                ->get(['id', 'name', 'price', 'base_fare', 'price_per_km', 'category_id']);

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

            return [
                'id'           => $s->id,
                'name'         => $s->name,
                'price'        => $s->price,
                'base_fare'    => $s->base_fare,
                'price_per_km' => $s->price_per_km,
                'category_id'  => $s->category_id,
                'amount'       => round($amount, 2),
                'nights'       => $isAccommodation ? $nights : null,
            ];
        })->keyBy('id');
    }

    private function formatProviderBooking(\App\Models\TourGuideBooking $booking, array $myServiceIds = [], ?array $pre = null): array
    {
        // The booking only stores service IDs (in the services JSON
        // array) — resolving them to actual names here, since a
        // provider looking at their booking list needs to know WHICH
        // of their services this is actually for, not just a raw ID.
        $serviceIds   = $booking->services ?? [];
        $serviceNames = $pre
            ? collect($serviceIds)->map(fn($sid) => $pre['services']->get($sid)?->name)->filter()->values()->all()
            : Service::whereIn('id', $serviceIds)->pluck('name')->all();

        // Per-service approve/reject status — a combined booking can
        // include services from OTHER providers too, so this shows
        // every service's own status, not just this provider's.
        $serviceStatusRows = $pre ? ($pre['rows']->get($booking->id) ?? collect()) : BookingServiceStatus::where('booking_id', $booking->id)->get();
        $customInfo  = $booking->booking_type === 'custom' ? $this->customServiceInfo($booking, $pre) : null;
        $amountsById = $customInfo !== null ? collect() : $this->computeServiceOnlyAmounts($booking, $pre);
        // Keyed by service_id — the SPECIFIC rating the tourist left for
        // THIS booking, not the service's overall average_rating (a
        // separate, broader aggregate across every booking of that
        // service). A provider looking at one booking wants to know
        // what THIS tourist said about THIS transaction.
        $myRatings = $pre
            ? ($pre['ratings']->get($booking->id) ?? collect())->keyBy('service_id')
            : ServiceRating::where('booking_id', $booking->id)->get()->keyBy('service_id');

        $serviceStatuses = $serviceStatusRows->map(function ($row) use ($amountsById, $booking, $myRatings, $customInfo, $pre) {
            $service = $pre ? $pre['services']->get($row->service_id) : Service::find($row->service_id);
            $isCustom = $customInfo !== null;
            $amountInfo = $isCustom ? ($customInfo[$row->service_id] ?? null) : $amountsById->get($row->service_id);
            $isTransport = $service && ($service->base_fare !== null || $service->price_per_km !== null);
            $rating = $myRatings->get($row->service_id);
            return [
                'service_id'       => $row->service_id,
                'service_name'     => $service?->name ?? 'Service',
                'status'           => $row->status,
                'rejection_reason' => $row->rejection_reason,
                // Same detection rule used throughout the mobile app
                // (base_fare/price_per_km set = transportation) — lets
                // the provider's bookings list filter by service type.
                'is_transport'     => $isTransport,
                'was_resubmitted'  => (bool) $row->was_resubmitted,
                // The specific rating for THIS booking — null while the
                // tourist hasn't rated it yet (shows "Waiting for
                // Review" on the provider's side once the booking is
                // completed), populated once they have.
                'my_rating'        => $rating ? [
                    'rating'       => $rating->rating,
                    'comment'      => $rating->comment,
                    'is_anonymous' => $rating->is_anonymous,
                ] : null,
                // Pricing breakdown for THIS service specifically —
                // lets the mobile UI show each service's own full
                // details (its exact charged amount, its own rate
                // structure) inside its own card, rather than only a
                // shared, generic breakdown that mixes every service
                // in the booking together.
                'amount'           => $amountInfo['amount'] ?? null,
                'base_fare'        => $amountInfo['base_fare'] ?? null,
                'price_per_km'     => $amountInfo['price_per_km'] ?? null,
                'price'            => $amountInfo['price'] ?? null,
                'nights'           => $amountInfo['nights'] ?? null,
                // Only the date info relevant to THIS service's own
                // type — transport uses its own scheduled ride date/
                // time, accommodation uses the stay's check-in/out —
                // rather than the mobile UI needing to guess which of
                // the booking's several date fields applies to which
                // service.
                'transport_date'   => $isTransport ? ($isCustom ? ($amountInfo['date'] ?? null) : ($booking->transport_date ?? $booking->booking_date)) : null,
                'start_time'       => $isTransport ? ($isCustom ? ($amountInfo['time'] ?? null) : $booking->start_time) : null,
                'check_in'         => !$isTransport ? ($isCustom ? ($amountInfo['check_in'] ?? ($amountInfo['date'] ?? null)) : $booking->booking_date) : null,
                'check_out'        => !$isTransport ? ($isCustom ? ($amountInfo['check_out'] ?? null) : $booking->end_date) : null,
                // Custom tour: when THIS service's 12-hour window ends (still pending
                // only) — the same clock the auto-reject command uses (its updated_at).
                'respond_by'       => ($isCustom && $row->status === 'pending')
                    ? \Carbon\Carbon::parse($row->updated_at)->addHours(12)->toIso8601String()
                    : null,
                // Custom tour: the provider can mark THIS service completed now — the tour
                // is paid, the service approved, and its own date has started. The app
                // shows its Mark Completed button from this; the server re-checks it.
                'can_complete'     => $isCustom && $booking->status === 'paid' && $row->status === 'approved'
                    && self::customServiceDateStarted($row),
                // Approved and paid but its date hasn't started: the day it becomes
                // completable, so the app can say WHY there's no button yet instead of
                // leaving the provider guessing. (A stay counts from its check-out day,
                // which can be a day after the guide is able to complete the tour.)
                'complete_from'    => ($isCustom && $booking->status === 'paid' && $row->status === 'approved'
                    && !self::customServiceDateStarted($row))
                    ? \Carbon\Carbon::parse($row->service_check_out ?? $row->service_check_in ?? $row->service_date)->format('M d, Y')
                    : null,
            ];
        });

        // Convenience field: THIS provider's own status/reason for
        // their own service(s) in this booking — what the Approve/
        // Reject buttons should actually gate on, since the booking's
        // overall status can still be 'pending' while this provider
        // has already made their own decision (waiting on a different
        // provider's service instead).
        $myRows = $serviceStatusRows->whereIn('service_id', $myServiceIds);
        $myStatus = $myRows->isNotEmpty()
            ? ($myRows->contains('status', 'rejected') ? 'rejected' : ($myRows->every(fn($r) => $r->status === 'approved') ? 'approved' : 'pending'))
            : null;
        $myRejectionReason = $myRows->firstWhere('status', 'rejected')?->rejection_reason;

        // Filtered view of service_statuses above, restricted to just
        // THIS provider's own service(s) in the booking — lets the
        // mobile UI render each of the provider's own services as its
        // own actionable section (its own Approve/Reject buttons),
        // rather than one shared action for the whole booking. Needed
        // specifically for the case where a single provider owns
        // MULTIPLE services within one combined booking (e.g. they
        // offer both the transport and the accommodation together) —
        // without this, there'd be no way to tell which service_statuses
        // entries are even this provider's to act on.
        $myServiceStatuses = $serviceStatuses->whereIn('service_id', $myServiceIds)->values();

        // Custom: the provider's own screen reads booking-level dates,
        // route and total, so those are re-pointed at THIS provider's
        // own service(s) — not the tour's date range, the guide's meeting
        // point text, or the whole tour's total.
        $customBooking = [];
        if ($customInfo !== null) {
            $myInfo = collect($customInfo)->only($myServiceIds);
            $tId    = $myServiceStatuses->firstWhere('is_transport', true)['service_id'] ?? null;
            $oId    = $myServiceStatuses->firstWhere('is_transport', false)['service_id'] ?? null;
            $tInfo  = $tId ? ($customInfo[$tId] ?? null) : null;
            $oInfo  = $oId ? ($customInfo[$oId] ?? null) : null;
            $customBooking = [
                'booking_date'    => $oInfo ? ($oInfo['check_in'] ?? $oInfo['date']) : ($tInfo['date'] ?? $booking->booking_date),
                'end_date'        => $oInfo ? ($oInfo['check_out'] ?? null) : null,
                'transport_date'  => $tInfo['date'] ?? null,
                'start_time'      => $tInfo['time'] ?? null,
                'ride_group_size' => $tInfo ? $booking->group_size : null,
                'meeting_point'   => $tInfo['route_json'] ?? null,
                'total_price'     => round((float) $myInfo->sum('amount'), 2),
                // The soonest deadline among the provider's own pending services
                'respond_by'      => $myServiceStatuses->pluck('respond_by')->filter()->sort()->first(),
            ];
        }

        $result = [
            'id'             => $booking->id,
            'tourist_name'   => $booking->tourist?->full_name,
            'tourist_email'  => $booking->tourist?->email,
            'tourist_phone'  => $booking->tourist?->phone,
            'service_names'  => $serviceNames,
            'service_statuses' => $serviceStatuses,
            'my_status'      => $myStatus,
            'my_rejection_reason' => $myRejectionReason,
            'my_service_statuses' => $myServiceStatuses,
            'booking_date'   => $booking->booking_date,
            // Only meaningful for accommodation — null for everything
            // else, exactly matching how this column is used
            // elsewhere. Without this, a provider reviewing an
            // accommodation booking would have no way to see the
            // check-out date at all, only check-in.
            'end_date'       => $booking->end_date,
            // Only meaningful for a combined booking with
            // transportation — when the ride happens on a different
            // day than check-in.
            'transport_date' => $booking->transport_date,
            'start_time'     => $booking->start_time,
            'group_size'     => $booking->group_size,
            // Only meaningful for a combined booking with
            // transportation — how many are actually riding, separate
            // from group_size (how many are staying).
            'ride_group_size' => $booking->ride_group_size,
            'notes'          => $booking->notes,
            // Reuses this existing column (confirmed unused for
            // service_only bookings) to carry the route's pickup/
            // destination coordinates as a JSON string — see the
            // "View Route" button in ProviderBookingsScreen.tsx that
            // parses this.
            'meeting_point'  => $booking->meeting_point,
            'total_price'    => (float) $booking->total_price,
            'status'         => $booking->status,
            'booking_type'   => $booking->booking_type,
            'created_at'     => $booking->created_at?->toDateTimeString(),
            'updated_at'     => $booking->updated_at?->toDateTimeString(),
            // The latest of the booking's own update and THIS provider's own service
            // rows (a resubmit only touches the row) — what "latest activity first" sorts on.
            'last_activity_at' => collect([$booking->updated_at, $serviceStatusRows->whereIn('service_id', $myServiceIds)->max('updated_at')])
                ->filter()->sortDesc()->first()?->toDateTimeString(),
        ];

        return array_merge($result, $customBooking);
    }

    // ── GET /api/provider/earnings ─────────────────────────────
    // This provider's own earning across every booking their service was
    // ever part of (custom-tour add-on OR a plain service_only booking) —
    // both use the same 20% downpayment / 80% on-hand payment model, so
    // the same split applies to both alike. Grouped by the month the
    // booking was PAID, matching the guide's own earnings endpoint.
    public function earnings(Request $request)
    {
        $user = Auth::user();
        $myServiceIds = $this->myServiceIds($user);

        $blank = fn() => [
            'custom_count' => 0,  'custom_total' => 0.0,  'custom_in_system' => 0.0,  'custom_on_hand' => 0.0,
            'service_count' => 0, 'service_total' => 0.0, 'service_in_system' => 0.0, 'service_on_hand' => 0.0,
        ];
        $empty = fn() => response()->json(['months' => [], 'totals' => $this->providerEarningsBlock($blank())]);

        if (empty($myServiceIds)) return $empty();

        // This provider's own rows across every booking, approved/completed
        // only (a still-pending or rejected row was never actually earned).
        $rowsByBooking = [];
        foreach (BookingServiceStatus::whereIn('service_id', $myServiceIds)
                     ->whereIn('status', ['approved', 'completed'])->get() as $row) {
            $rowsByBooking[$row->booking_id][] = $row;
        }
        if (!$rowsByBooking) return $empty();

        $bookings = \App\Models\TourGuideBooking::whereIn('id', array_keys($rowsByBooking))
            ->whereIn('booking_type', ['custom', 'service_only'])
            ->whereNotNull('paid_at')
            ->whereIn('status', ['paid', 'completed'])
            ->orderBy('booking_date')
            ->get();

        $serviceNames = Service::whereIn('id', $myServiceIds)->pluck('name', 'id')->all();
        $pre = $this->preloadForBookings($bookings);

        $add = function (array &$acc, string $kind, float $amount, float $inSystem, float $onHand) {
            $acc[$kind . '_count']++;
            $acc[$kind . '_total']     += $amount;
            $acc[$kind . '_in_system'] += $inSystem;
            $acc[$kind . '_on_hand']   += $onHand;
        };

        $months = [];
        $totals = $blank();

        foreach ($bookings as $b) {
            // This provider's own slice of the booking. 'amount' is never a real
            // column on booking_service_statuses — it only ever existed as a
            // computed value inside formatProviderBooking()'s own response array,
            // so it is worked out with the SAME per-service cost formulas that
            // screen uses (customServiceInfo() for custom tours,
            // computeServiceOnlyAmounts() for service-only). That keeps this
            // figure from ever drifting from the provider's own booking detail.
            $amountsById = $b->booking_type === 'custom'
                ? $this->customServiceInfo($b, $pre)
                : $this->computeServiceOnlyAmounts($b, $pre);

            $myAmount = 0.0;
            $mine = [];
            foreach ($rowsByBooking[$b->id] ?? [] as $row) {
                $amt = (float) ($amountsById[$row->service_id]['amount'] ?? 0);
                $myAmount += $amt;
                if ($amt > 0) $mine[] = ['name' => $serviceNames[$row->service_id] ?? 'Service', 'amount' => round($amt, 2)];
            }
            if ($myAmount <= 0) continue;

            $inSystem = round($myAmount * 0.20, 2);
            $onHand   = round($myAmount - $inSystem, 2);
            $kind     = $b->booking_type === 'custom' ? 'custom' : 'service';

            $monthKey = \Carbon\Carbon::parse($b->paid_at)->format('Y-m');
            $months[$monthKey] ??= ['month' => $monthKey, 'bookings' => []] + $blank();

            $add($months[$monthKey], $kind, $myAmount, $inSystem, $onHand);
            $add($totals, $kind, $myAmount, $inSystem, $onHand);

            $months[$monthKey]['bookings'][] = [
                'id'           => $b->id,
                'booking_type' => $b->booking_type,
                'label'        => $kind === 'custom' ? 'Custom Booking' : 'Service Booking',
                'booking_date' => $b->booking_date ? \Carbon\Carbon::parse($b->booking_date)->format('M d, Y') : null,
                'end_date'     => $b->end_date ? \Carbon\Carbon::parse($b->end_date)->format('M d, Y') : null,
                'services'     => $mine,
                'amount'       => round($myAmount, 2),
                'in_system'    => $inSystem,
                'on_hand'      => $onHand,
            ];
        }

        $list = array_values($months);
        usort($list, fn($x, $y) => strcmp($y['month'], $x['month']));

        return response()->json([
            'months' => array_map(fn($m) => [
                'month'       => $m['month'],
                'month_label' => \Carbon\Carbon::parse($m['month'] . '-01')->format('F Y'),
                'bookings'    => $m['bookings'],
            ] + $this->providerEarningsBlock($m), $list),
            'totals' => $this->providerEarningsBlock($totals),
        ]);
    }

    // The figures shown for one month or for everything — same keys either way.
    // The first three are what the screen always showed; the rest split them by
    // booking type (a service on a Custom Booking vs a plain Service Booking).
    private function providerEarningsBlock(array $a): array
    {
        return [
            'earning_total'     => round($a['custom_total'] + $a['service_total'], 2),
            'earning_in_system' => round($a['custom_in_system'] + $a['service_in_system'], 2),
            'earning_on_hand'   => round($a['custom_on_hand'] + $a['service_on_hand'], 2),
            'custom_count'      => $a['custom_count'],
            'custom_total'      => round($a['custom_total'], 2),
            'custom_in_system'  => round($a['custom_in_system'], 2),
            'custom_on_hand'    => round($a['custom_on_hand'], 2),
            'service_count'     => $a['service_count'],
            'service_total'     => round($a['service_total'], 2),
            'service_in_system' => round($a['service_in_system'], 2),
            'service_on_hand'   => round($a['service_on_hand'], 2),
        ];
    }

    public function myBookings()
    {
        $user = Auth::user();
        $myServiceIds = $this->myServiceIds($user);

        if (empty($myServiceIds)) {
            return response()->json(['data' => []]);
        }

        $bookings = $this->bookingsForProviderQuery($myServiceIds)
            ->with('tourist')
            ->orderByDesc('created_at')
            ->get();

        $pre = $this->preloadForBookings($bookings);

        return response()->json([
            'data' => $bookings->map(fn($b) => $this->formatProviderBooking($b, $myServiceIds, $pre)),
        ]);
    }

    public function updateBookingStatus(Request $request, $id)
    {
        // 'approved'/'rejected'/'completed' — confirmed against the real
        // tourist-facing screens (TouristBookingScreen.tsx /
        // BookingDetailScreen.tsx), which specifically watch for
        // 'approved' to show the payment step. An earlier pass here
        // used 'accepted' instead, based on TourGuideBookingController's
        // own convention — that assumption was wrong for this flow.
        $request->validate([
            'status' => 'required|in:approved,rejected,completed',
            // Only meaningful (and only required) when rejecting — the
            // tourist needs to know what to fix before they can
            // resubmit or decide to remove this service instead.
            'rejection_reason' => 'nullable|string|max:500',
            // Required for approved/rejected — see the FIX note below
            // for why this can no longer be inferred automatically.
            'service_id' => 'nullable|string',
        ]);

        $user = Auth::user();
        $myServiceIds = $this->myServiceIds($user);

        $booking = $this->bookingsForProviderQuery($myServiceIds)
            ->where('id', $id)
            ->firstOrFail();

        // Enforces the same rule the mobile UI already gates the button
        // on (ProviderBookingsScreen.tsx's canComplete check) — but that
        // alone is just a UI convenience, not a real safeguard, since a
        // direct API call could otherwise mark a booking 'completed'
        // before any payment at all. The 20% downpayment must already
        // be paid — the remaining 80% happens in person, in cash, and
        // is trusted to have occurred at the moment the provider marks
        // the booking complete, so 'completed' genuinely shouldn't be
        // reachable from 'pending' or 'approved' directly.
        // A custom tour is made of parts — the guide and each service — that are
        // completed one by one; the tour itself completes when the LAST part does.
        // A provider completes their OWN service(s) here, never the whole tour.
        // (This used to refuse every provider completion on a custom tour, which left
        // the services with nobody able to complete them once the guide had.)
        $isCustomCompletion = $booking->booking_type === 'custom' && $request->status === 'completed';
        if ($isCustomCompletion) {
            $error = $this->completeOwnCustomServices($booking, $request->service_id, $myServiceIds);
            if ($error) {
                return response()->json(['message' => $error], 422);
            }
        }

        if ($request->status === 'completed' && !$isCustomCompletion && $booking->status !== 'paid') {
            return response()->json([
                'message' => 'This booking cannot be marked complete until the tourist has paid the downpayment.',
            ], 422);
        }

        // Matches Package's own rule — completion only becomes possible
        // once the tour/service date has actually started, not before.
        // Uses end_date when present (accommodation's checkout day) so
        // a multi-night stay isn't markable complete on check-in day —
        // falls back to booking_date for anything single-day (a plain
        // transport ride, or a service with no end_date at all).
        if ($request->status === 'completed' && !$isCustomCompletion) {
            $serviceDate = $booking->end_date ?? $booking->booking_date;
            if ($serviceDate && \Carbon\Carbon::parse($serviceDate)->isFuture()) {
                return response()->json([
                    'message' => 'This booking cannot be marked complete until its scheduled date has started.',
                ], 422);
            }
        }

        if ($isCustomCompletion) {
            // Already done above: only this provider's own service rows were completed,
            // and the tour's overall status was recomputed from all of its parts.
        } elseif ($request->status === 'completed') {
            // Completion is a whole-booking concept (payment and the
            // service date both apply to the booking as a whole), so
            // this alone still writes directly to the booking's own
            // status — nothing per-service to reconcile here.
            $booking->update(['status' => 'completed']);
        } else {
            // FIX: previously updated ALL of this provider's own
            // service rows in the booking at once — correct for the
            // different-providers case (each only ever has one service
            // here anyway), but wrong when the SAME provider owns
            // multiple services within one combined booking (e.g. they
            // offer both the transport and the accommodation booked
            // together). That provider had no way to approve one and
            // reject the other — both moved together as a unit. Now
            // requires a specific service_id and acts on only that one
            // row, so each of a provider's own services in a booking
            // can genuinely be decided on independently.
            if (!$request->service_id) {
                return response()->json([
                    'message' => 'A specific service_id is required to approve or reject.',
                ], 422);
            }

            $bookingServiceIds = collect($booking->services ?? []);
            if (!$bookingServiceIds->contains($request->service_id) || !in_array($request->service_id, $myServiceIds)) {
                return response()->json([
                    'message' => 'This service is not part of this booking, or is not yours.',
                ], 422);
            }

            BookingServiceStatus::where('booking_id', $booking->id)
                ->where('service_id', $request->service_id)
                ->update([
                    'status'           => $request->status,
                    'rejection_reason' => $request->status === 'rejected' ? ($request->rejection_reason ?? null) : null,
                    // The provider has now seen and acted on whatever
                    // triggered this resubmission — clear the flag so
                    // it stops surfacing under "Needs Action".
                    'was_resubmitted'  => false,
                ]);

            if ($booking->booking_type === 'service_only') {
                $this->recomputeOverallStatus($booking->id);
            } else {
                // Custom: the booking's own status belongs to the GUIDE
                // (pending -> accepted -> paid). Rolling the services up
                // into it here would overwrite that. A provider's decision
                // lives on its own service row; the tourist just gets told.
                $this->notifyTouristOfServiceDecision($booking, $request->service_id, $request->status, $request->rejection_reason);
                // A service being rejected can be the last part still standing
                // — recompute the tour's overall status from all its parts.
                (new \App\Http\Controllers\Api\CustomBookingController())->syncCustomStatus($booking);
            }
        }

        return response()->json([
            'message' => 'Booking status updated.',
            'data'    => $this->formatProviderBooking($booking->fresh(), $myServiceIds),
        ]);
    }

    // Has this custom-tour service's own date started? A stay counts from its
    // CHECK-OUT day (so a multi-night stay isn't completable on check-in day); a ride
    // or a plain add-on from its date. Same rule as service_only's completion.
    private static function customServiceDateStarted($row): bool
    {
        $d = $row->service_check_out ?? $row->service_check_in ?? $row->service_date;
        return !$d || \Carbon\Carbon::parse($d)->startOfDay()->lte(now()->startOfDay());
    }

    // A provider marks THEIR OWN service(s) on a paid custom tour as completed.
    // service_id narrows it to one (they may own several); without it, every one of
    // theirs that is approved and due. Returns an error message, or null on success.
    private function completeOwnCustomServices($booking, ?string $serviceId, array $myServiceIds): ?string
    {
        if ($booking->status !== 'paid') {
            return 'This service can only be marked completed after the tourist has paid.';
        }

        $rows = BookingServiceStatus::where('booking_id', $booking->id)
            ->whereIn('service_id', $myServiceIds)
            ->when($serviceId, fn($q) => $q->where('service_id', $serviceId))
            ->get();
        if ($rows->isEmpty()) {
            return 'This service is not part of this booking, or is not yours.';
        }

        $open = $rows->where('status', 'approved');
        if ($open->isEmpty()) {
            return $rows->every(fn($r) => $r->status === 'completed')
                ? 'This service is already marked completed.'
                : 'Only an approved service can be marked completed.';
        }

        if ($open->contains(fn($r) => !self::customServiceDateStarted($r))) {
            return 'This service cannot be marked complete until its scheduled date has started.';
        }

        BookingServiceStatus::where('booking_id', $booking->id)
            ->whereIn('service_id', $open->pluck('service_id')->all())
            ->update(['status' => 'completed', 'was_resubmitted' => false]);

        // If this was the last open part (the guide and every other service are
        // already completed), the whole tour becomes Completed now.
        (new \App\Http\Controllers\Api\CustomBookingController())->syncCustomStatus($booking);

        return null;
    }

    // Same derivation logic as ServiceOnlyBookingController's own
    // recomputeOverallStatus() — kept in sync intentionally, since both
    // controllers write to the same booking's status from different
    // sides (provider approving/rejecting here, tourist resubmitting/
    // removing/cancelling there).
    private function recomputeOverallStatus(string $bookingId): void
    {
        $statuses = BookingServiceStatus::where('booking_id', $bookingId)->pluck('status');
        if ($statuses->isEmpty()) return;

        $overall = $statuses->contains('rejected')
            ? 'rejected'
            : ($statuses->every(fn($s) => $s === 'approved') ? 'approved' : 'pending');

        \App\Models\TourGuideBooking::where('id', $bookingId)->update(['status' => $overall]);
    }

    // ── Availability (per-service) ────────────────────────────
    // Reworked from a provider-account-wide model to per-service: a
    // provider offering both a transportation service and an
    // accommodation service shouldn't have blocking one affect the
    // other at all, and each service's own availability model differs
    // by type (see ServiceAvailability's own doc comments). Both
    // endpoints verify the authenticated provider actually owns the
    // service before allowing anything.
    public function getServiceAvailability(Request $request, string $serviceId)
    {
        $service = Service::where('id', $serviceId)
            ->where('provider_id', Auth::id())
            ->first();

        if (!$service) {
            return response()->json(['message' => 'Service not found.'], 404);
        }

        $rows   = ServiceAvailability::where('service_id', $serviceId)
            ->where('status', 'blocked')
            ->get(['date', 'period']);
        $booked = $this->bookedSlotsForService($service);

        // `booked` tells a day a tourist has PAID for apart from a day the provider blocked by hand,
        // so the calendar can show it as "Booked" and keep it from being freed.
        return response()->json(
            $rows->map(fn($r) => [
                'date'   => $r->date->toDateString(),
                'period' => $r->period,
                'booked' => self::slotTouchesBooking($booked, $r->date->toDateString(), $r->period),
            ])->values()
        );
    }

    public function setServiceAvailability(Request $request, string $serviceId)
    {
        $service = Service::where('id', $serviceId)
            ->where('provider_id', Auth::id())
            ->first();

        if (!$service) {
            return response()->json(['message' => 'Service not found.'], 404);
        }

        $validated = $request->validate([
            'dates'    => 'required|array|min:1',
            'dates.*'  => 'required|date',
            'status'   => 'required|in:available,blocked',
            'period'   => 'nullable|in:morning,afternoon',
        ]);

        $period = $validated['period'] ?? null;

        // A day (or half-day) that a tourist has already PAID for can't be handed back as available: freeing it
        // would let a second tourist pay for the same service. (Blocking such a day is harmless, so only freeing
        // is refused.)
        if ($validated['status'] === 'available') {
            $booked = $this->bookedSlotsForService($service);
            $taken  = [];
            foreach ($validated['dates'] as $date) {
                $day = \Carbon\Carbon::parse($date)->toDateString();
                if (self::slotTouchesBooking($booked, $day, $period)) $taken[] = $day;
            }
            if ($taken) {
                $taken = array_values(array_unique($taken));
                sort($taken);
                return response()->json([
                    'message'      => ($service->name ?? 'This service') . ' is already booked (paid) on '
                                      . implode(', ', array_map(fn($d) => \Carbon\Carbon::parse($d)->format('M j'), $taken))
                                      . '. Those days can\'t be changed.',
                    'booked_dates' => $taken,
                ], 422);
            }
        }

        foreach ($validated['dates'] as $date) {
            if ($validated['status'] === 'blocked') {
                ServiceAvailability::block($serviceId, $date, $period);
            } else {
                ServiceAvailability::unblock($serviceId, $date, $period);
            }
        }

        return response()->json(['message' => 'Availability updated.']);
    }

    // The days (and half-days) of THIS service that tourists have already PAID for — the very slots the booking
    // controllers block on payment (ServiceOnlyBookingController::blockProvidersForBooking for a service booking,
    // CustomBookingController::blockServicesForBooking for an add-on of a custom tour).
    // Each slot is ['date' => 'YYYY-MM-DD', 'period' => 'morning' | 'afternoon' | null (the whole day)].
    private function bookedSlotsForService(Service $service): array
    {
        $isTransport = $service->base_fare !== null || $service->price_per_km !== null;
        $isStay      = (int) $service->category_id === 23;
        $period      = fn($time) => ($isTransport && $time) ? (substr((string) $time, 0, 2) < '12' ? 'morning' : 'afternoon') : null;
        $nights      = function ($from, $to) {
            $out = [];
            for ($d = \Carbon\Carbon::parse($from)->startOfDay(), $end = \Carbon\Carbon::parse($to)->startOfDay(); $d->lt($end); $d->addDay()) {
                $out[] = ['date' => $d->toDateString(), 'period' => null];
            }
            return $out;
        };
        $slots = [];

        // Service bookings block the booking's own dates.
        $rows = DB::table('tour_guide_bookings')
            ->where('booking_type', 'service_only')
            ->where('status', 'paid')
            ->whereRaw('JSON_CONTAINS(services, ?)', [json_encode((string) $service->id)])
            ->get(['booking_date', 'end_date', 'transport_date', 'start_time']);
        foreach ($rows as $r) {
            if ($isStay && $r->end_date) {
                $slots = array_merge($slots, $nights($r->booking_date, $r->end_date));
            } else {
                $slots[] = ['date' => \Carbon\Carbon::parse($r->transport_date ?? $r->booking_date)->toDateString(), 'period' => $period($r->start_time)];
            }
        }

        // A custom tour blocks each add-on service from its own saved row.
        $rows = DB::table('booking_service_statuses as s')
            ->join('tour_guide_bookings as b', 'b.id', '=', 's.booking_id')
            ->where('s.service_id', $service->id)
            ->where('b.booking_type', 'custom')
            ->where('b.status', 'paid')
            ->get(['s.service_check_in', 's.service_check_out', 's.service_date', 's.service_time']);
        foreach ($rows as $r) {
            if ($r->service_check_in && $r->service_check_out) {
                $slots = array_merge($slots, $nights($r->service_check_in, $r->service_check_out));
            } elseif ($r->service_date) {
                $slots[] = ['date' => \Carbon\Carbon::parse($r->service_date)->toDateString(), 'period' => $period($r->service_time)];
            }
        }

        return $slots;
    }

    // Would changing $date — just one half-day $period, or the whole day when it is null — touch a booked slot?
    private static function slotTouchesBooking(array $booked, string $date, ?string $period): bool
    {
        foreach ($booked as $s) {
            if ($s['date'] !== $date) continue;
            if ($period === null || $s['period'] === null || $s['period'] === $period) return true;
        }
        return false;
    }
}