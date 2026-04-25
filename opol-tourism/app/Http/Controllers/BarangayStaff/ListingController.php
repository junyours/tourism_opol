<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ListingController extends Controller
{
    // ── Helper to get barangay_id safely ──────────────────────
    private function getBarangayId()
    {
        $user = Auth::user();

        if ($user->profile && $user->profile->barangay_id) {
            return $user->profile->barangay_id;
        }

        $profile = DB::table('profiles')->where('id', $user->id)->first();
        if ($profile && $profile->barangay_id) {
            return $profile->barangay_id;
        }

        if ($user->barangay_id) {
            return $user->barangay_id;
        }

        return null;
    }

    // ── Views ─────────────────────────────────────────────────

    public function index()
    {
        $user = Auth::user();
        $barangayId = $this->getBarangayId();

        if (!$barangayId) {
            return redirect()->route('barangay.dashboard')
                ->with('error', 'You are not assigned to any barangay.');
        }

        $services = Service::with(['category', 'barangay'])
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();

        $products = Product::with(['category', 'barangay'])
            ->where('barangay_id', $barangayId)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();

        $archivedServices = Service::with('category')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', true)
            ->orderBy('updated_at', 'desc')
            ->get();

        $archivedProducts = Product::with('category')
            ->where('barangay_id', $barangayId)
            ->where('is_archived', true)
            ->orderBy('updated_at', 'desc')
            ->get();

        $productCategories = Category::where('is_active', true)
            ->where('type', 'product')
            ->orderBy('name')
            ->get();

        $serviceCategories = Category::where('is_active', true)
            ->where('type', 'service')
            ->orderBy('name')
            ->get();

        $archivedCount = $archivedServices->count() + $archivedProducts->count();

        return view('barangay-staff.listings.index', compact(
            'services', 'products',
            'archivedServices', 'archivedProducts',
            'productCategories', 'serviceCategories',
            'archivedCount'
        ));
    }

    // ── Services CRUD ─────────────────────────────────────────

    public function storeService(Request $request)
    {
        $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'category_id'    => 'required|integer|exists:categories,id',
            'price_min'      => 'nullable|numeric|min:0',
            'price_max'      => 'nullable|numeric|min:0',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone'  => 'nullable|string|max:50',
            'contact_email'  => 'nullable|email',
            'image'          => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        $user = Auth::user();
        $barangayId = $this->getBarangayId();

        if (!$barangayId) {
            return redirect()->back()
                ->with('error', 'You are not assigned to any barangay.');
        }

        $imageUrl = $this->uploadImageLocal($request, 'services');

        Service::create([
            'name'           => $request->name,
            'slug'           => Str::slug($request->name) . '-' . Str::random(6),
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price_min'      => $request->price_min,
            'price_max'      => $request->price_max,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            'barangay_id'    => $barangayId,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $imageUrl,
            'status'         => 'approved',
            'is_active'      => true,
            'is_archived'    => false,
            'created_by'     => $user->id,
            'approved_by'    => $user->id,
            'approved_at'    => now(),
        ]);

        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service added successfully!');
    }

    public function updateService(Request $request, $id)
    {
        $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'category_id'    => 'required|integer|exists:categories,id',
            'price_min'      => 'nullable|numeric|min:0',
            'price_max'      => 'nullable|numeric|min:0',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone'  => 'nullable|string|max:50',
            'contact_email'  => 'nullable|email',
            'image'          => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        $service  = Service::findOrFail($id);
        $imageUrl = $this->uploadImageLocal($request, 'services') ?? $service->image_url;

        $service->update([
            'name'           => $request->name,
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price_min'      => $request->price_min,
            'price_max'      => $request->price_max,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $imageUrl,
        ]);

        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service updated successfully!');
    }

    public function destroyService($id)
    {
        Service::findOrFail($id)->update(['is_archived' => true]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service archived successfully!');
    }

    public function toggleService($id)
    {
        $service = Service::findOrFail($id);
        $service->update(['is_active' => !$service->is_active]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service ' . ($service->is_active ? 'activated' : 'deactivated') . ' successfully!');
    }

    public function restoreService($id)
    {
        Service::findOrFail($id)->update(['is_archived' => false]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service restored successfully!');
    }

    public function forceDeleteService($id)
    {
        $service = Service::findOrFail($id);
        if ($service->image_url) {
            Storage::disk('public')->delete($service->image_url);
        }
        $service->delete();
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service permanently deleted!');
    }

    // ── Products CRUD ─────────────────────────────────────────

    public function storeProduct(Request $request)
    {
        $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'category_id'    => 'required|integer|exists:categories,id',
            'price'          => 'nullable|numeric|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
            'unit'           => 'nullable|string|max:50',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone'  => 'nullable|string|max:50',
            'contact_email'  => 'nullable|email',
            'image'          => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        $user = Auth::user();
        $barangayId = $this->getBarangayId();

        if (!$barangayId) {
            return redirect()->back()
                ->with('error', 'You are not assigned to any barangay.');
        }

        $imageUrl = $this->uploadImageLocal($request, 'products');

        Product::create([
            'name'           => $request->name,
            'slug'           => Str::slug($request->name) . '-' . Str::random(6),
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price'          => $request->price,
            'stock_quantity' => $request->stock_quantity,
            'unit'           => $request->unit,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            'barangay_id'    => $barangayId,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $imageUrl,
            'status'         => 'approved',
            'is_active'      => true,
            'is_archived'    => false,
            'created_by'     => $user->id,
            'approved_by'    => $user->id,
            'approved_at'    => now(),
        ]);

        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product added successfully!');
    }

    public function updateProduct(Request $request, $id)
    {
        $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'category_id'    => 'required|integer|exists:categories,id',
            'price'          => 'nullable|numeric|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
            'unit'           => 'nullable|string|max:50',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone'  => 'nullable|string|max:50',
            'contact_email'  => 'nullable|email',
            'image'          => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        $product  = Product::findOrFail($id);
        $imageUrl = $this->uploadImageLocal($request, 'products') ?? $product->image_url;

        $product->update([
            'name'           => $request->name,
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price'          => $request->price,
            'stock_quantity' => $request->stock_quantity,
            'unit'           => $request->unit,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $imageUrl,
        ]);

        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product updated successfully!');
    }

    public function destroyProduct($id)
    {
        Product::findOrFail($id)->update(['is_archived' => true]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product archived successfully!');
    }

    public function toggleProduct($id)
    {
        $product = Product::findOrFail($id);
        $product->update(['is_active' => !$product->is_active]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product ' . ($product->is_active ? 'activated' : 'deactivated') . ' successfully!');
    }

    public function restoreProduct($id)
    {
        Product::findOrFail($id)->update(['is_archived' => false]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product restored successfully!');
    }

    public function forceDeleteProduct($id)
    {
        $product = Product::findOrFail($id);
        if ($product->image_url) {
            Storage::disk('public')->delete($product->image_url);
        }
        $product->delete();
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product permanently deleted!');
    }

    // ── Local Storage Helper ──────────────────────────────────

    private function uploadImageLocal(Request $request, string $folder): ?string
    {
        if (!$request->hasFile('image') || !$request->file('image')->isValid()) {
            return null;
        }

        $file     = $request->file('image');
        $filename = Str::uuid() . '.' . $file->getClientOriginalExtension();
        $path     = $file->storeAs($folder, $filename, 'public');

        return $path;
    }
}