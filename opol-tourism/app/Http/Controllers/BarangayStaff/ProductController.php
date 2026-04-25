<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use App\Services\SupabaseStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    protected $storage;

    public function __construct(SupabaseStorageService $storage)
    {
        $this->storage = $storage;
    }

    public function index()
    {
        $user     = Auth::user();
        $products = Product::with('category')
            // FIXED: use barangay_id instead of barangay string
            ->where('barangay_id', $user->barangay_id)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        return view('barangay-staff.products.index', compact('products', 'categories'));
    }

    public function archived()
    {
        $user     = Auth::user();
        $products = Product::with('category')
            // FIXED: use barangay_id instead of barangay string
            ->where('barangay_id', $user->barangay_id)
            ->where('is_archived', true)
            ->orderBy('updated_at', 'desc')
            ->get();
        return view('barangay-staff.products.archived', compact('products'));
    }

    public function store(Request $request)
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

        $user     = Auth::user();
        $imageUrl = null;

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file     = $request->file('image');
            $path     = 'products/' . Str::uuid() . '.' . $file->getClientOriginalExtension();
            $imageUrl = $this->storage->upload(
                file_get_contents($file->getRealPath()),
                $path,
                $file->getMimeType()
            );
        }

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
            // FIXED: use barangay_id FK instead of barangay string
            'barangay_id'    => $user->barangay_id,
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

    public function update(Request $request, $id)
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
        $imageUrl = $product->image_url;

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file   = $request->file('image');
            $path   = 'products/' . Str::uuid() . '.' . $file->getClientOriginalExtension();
            $newUrl = $this->storage->upload(
                file_get_contents($file->getRealPath()),
                $path,
                $file->getMimeType()
            );
            if ($newUrl) $imageUrl = $newUrl;
        }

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

    public function destroy($id)
    {
        Product::findOrFail($id)->update(['is_archived' => true]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product archived successfully!');
    }

    public function toggle($id)
    {
        $product = Product::findOrFail($id);
        $product->update(['is_active' => !$product->is_active]);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Product ' . ($product->is_active ? 'activated' : 'deactivated') . ' successfully!');
    }

    public function restore($id)
    {
        Product::findOrFail($id)->update(['is_archived' => false]);
        return redirect()->route('barangay.listings.archived')
            ->with('success', 'Product restored successfully!');
    }

    public function forceDelete($id)
    {
        Product::findOrFail($id)->delete();
        return redirect()->route('barangay.listings.archived')
            ->with('success', 'Product permanently deleted!');
    }
}