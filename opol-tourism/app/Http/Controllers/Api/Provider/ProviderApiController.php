<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Service;
use App\Models\Category;
use App\Models\Barangay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\PendingApproval;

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

    private function handleImage(Request $request, string $folder, ?string $existing = null): ?string
    {
        if ($request->hasFile('image_url') && $request->file('image_url')->isValid()) {
            if ($existing && !str_starts_with($existing, 'http')) {
                Storage::disk('public')->delete($existing);
            }
            return $request->file('image_url')->store($folder, 'public');
        }

        if (!$request->filled('image_url')) {
            return $existing;
        }

        $imageData = $request->image_url;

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

    private function formatService(Service $service): array
    {
        $galleryImages = collect($service->images ?? [])
            ->filter(fn($img) => is_string($img) && trim($img) !== '')
            ->map(fn($img) => $this->buildUrl($img))
            ->filter()
            ->values()
            ->toArray();

        return [
            'id'              => $service->id,
            'name'            => $service->name,
            'description'     => $service->description,
            'barangay_id'     => $service->barangay_id,
            'barangay'        => $service->barangay?->name,
            'category_id'     => $service->category_id,
            'category'        => $service->category?->name,
            'price_min'       => $service->price_min,
            'price_max'       => $service->price_max,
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
            'is_active'       => $service->is_active,
            'is_archived'     => $service->is_archived,
            'available_until' => $service->available_until,
            'created_at'      => $service->created_at?->toDateTimeString(),
            'archived_at'     => $service->is_archived
                                    ? $service->updated_at?->toDateTimeString()
                                    : null,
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

        $services = Service::where('created_by', $user->id)->where('is_archived', false)->count();
        $pending  = Service::where('created_by', $user->id)->where('status', 'pending')->where('is_archived', false)->count();
        $approved = Service::where('created_by', $user->id)->where('status', 'approved')->where('is_archived', false)->count();

        $totalBookings = DB::table('provider_bookings')->where('provider_id', $user->id)->count();
        $newBookings   = DB::table('provider_bookings')->where('provider_id', $user->id)->whereDate('created_at', today())->count();

        return response()->json([
            'services'     => $services,
            'pending'      => $pending,
            'approved'     => $approved,
            'bookings'     => $totalBookings,
            'new_bookings' => $newBookings,
        ]);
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
            'data' => $services->map(fn($s) => $this->formatService($s)),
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
            'data' => $services->map(fn($s) => $this->formatService($s)),
        ]);
    }

    public function storeService(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255',
            'latitude'      => 'required|numeric',
            'longitude'     => 'required|numeric',
            'category_id'   => 'nullable|integer|exists:categories,id',
            'price_min'     => 'nullable|numeric|min:0',
            'price_max'     => 'nullable|numeric|min:0',
            'contact_email' => 'nullable|email',
        ]);

        $user           = Auth::user();
        $barangayId     = $this->resolveBarangayId($request);
        $imageUrl       = $this->handleImage($request, 'services');
        $operatingHours = $this->decodeOperatingHours($request);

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
            'price_min'       => $request->price_min   ?? 0,
            'price_max'       => $request->price_max   ?? 0,
            'unit'            => $request->unit,
            'provider_name'   => $request->provider_name,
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
            'status'          => 'approved',
            'is_active'       => true,
            'is_archived'     => false,
            'created_by'      => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Service submitted successfully.',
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

        $request->validate([
            'name'          => 'sometimes|required|string|max:255',
            'latitude'      => 'sometimes|required|numeric',
            'longitude'     => 'sometimes|required|numeric',
            'category_id'   => 'nullable|integer|exists:categories,id',
            'price_min'     => 'nullable|numeric|min:0',
            'price_max'     => 'nullable|numeric|min:0',
            'contact_email' => 'nullable|email',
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

        $updateData = [
            'name'            => $request->name           ?? $service->name,
            'description'     => $request->description    ?? $service->description,
            'category_id'     => $request->category_id    ?? $service->category_id,
            'barangay_id'     => $barangayId,
            'price_min'       => $request->price_min      ?? $service->price_min,
            'price_max'       => $request->price_max      ?? $service->price_max,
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

        if ($request->has('is_active')) {
            $updateData['is_active']       = $request->is_active;
            $updateData['available_until'] = $request->available_until ?? null;
        }

        $service->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Service updated successfully.',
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

        $service->delete();

        return response()->json([
            'success' => true,
            'message' => 'Service deleted.',
        ]);
    }

    // ── Bookings ──────────────────────────────────────────────────────────────

    public function myBookings()
    {
        $user = Auth::user();

        $bookings = DB::table('provider_bookings')
            ->join('profiles', 'provider_bookings.tourist_id', '=', 'profiles.id')
            ->where('provider_bookings.provider_id', $user->id)
            ->orderBy('provider_bookings.created_at', 'desc')
            ->select(
                'provider_bookings.*',
                'profiles.full_name as tourist_name',
                'profiles.email as tourist_email',
                'profiles.phone as tourist_phone',
            )
            ->get();

        return response()->json($bookings);
    }

    public function updateBookingStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:confirmed,cancelled',
        ]);

        $user    = Auth::user();
        $booking = DB::table('provider_bookings')
            ->where('id', $id)
            ->where('provider_id', $user->id)
            ->first();

        if (!$booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        DB::table('provider_bookings')->where('id', $id)->update([
            'status'        => $request->status,
            'cancel_reason' => $request->cancel_reason,
            'updated_at'    => now(),
        ]);

        return response()->json(['message' => 'Booking status updated.']);
    }
}