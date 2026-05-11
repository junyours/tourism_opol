<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Product;
use App\Models\Category;
use App\Models\User;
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
        $user = Auth::user();

        return $user->profile?->barangay_id
            ?? DB::table('profiles')->where('id', $user->id)->value('barangay_id')
            ?? $user->barangay_id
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

        $services = Service::with(['category', 'barangay'])
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->latest()->get();

        $products = Product::with(['category', 'barangay'])
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->latest()->get();

        $archivedServices = Service::with('category')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', true)
            ->latest('updated_at')->get();

        $archivedProducts = Product::with('category')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', true)
            ->latest('updated_at')->get();

        $productCategories = Category::where('is_active', true)->where('type', 'product')->orderBy('name')->get();
        $serviceCategories = Category::where('is_active', true)->where('type', 'service')->orderBy('name')->get();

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

        return redirect()->route('barangay.listings.index', ['tab' => 'services'])
            ->with('success', 'Service ' . ($newStatus ? 'activated' : 'deactivated') . ' successfully!');
    }

    public function destroyService($id)
    {
        Service::findOrFail($id)->update(['is_archived' => true]);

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

        if ($service->image_url) {
            Storage::disk('public')->delete($service->image_url);
        }

        $service->delete();

        return redirect()->route('barangay.listings.index', ['tab' => 'services'])
            ->with('success', 'Service permanently deleted!');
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