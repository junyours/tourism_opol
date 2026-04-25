<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductApiController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::with(['category', 'barangay'])
            ->where('is_archived', false)
            ->where('is_active', true)
            ->where('status', 'approved');

        if ($request->barangay_id) $query->where('barangay_id', $request->barangay_id);
        if ($request->category_id) $query->where('category_id', $request->category_id);
        if ($request->search)      $query->where('name', 'like', "%{$request->search}%");

        $products = $query->orderBy('created_at', 'desc')->paginate(15);

        return response()->json([
            'data' => $products->map(fn($p) => $this->format($p)),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page'    => $products->lastPage(),
                'total'        => $products->total(),
            ],
        ]);
    }

    public function show($id)
    {
        $product = Product::with(['category', 'barangay'])
            ->where('is_archived', false)
            ->findOrFail($id);

        return response()->json($this->format($product));
    }

    private function buildUrl(?string $url): ?string
    {
        if (!$url) return null;
        if (str_starts_with($url, 'http')) return $url;
        return request()->getSchemeAndHttpHost() . '/storage/' . $url;
    }

    private function format(Product $product): array
    {
        return [
            'id'             => $product->id,
            'name'           => $product->name,
            'description'    => $product->description,
            'barangay_id'    => $product->barangay_id,
            'barangay'       => $product->barangay?->name,
            'category'       => $product->category?->name,
            'category_id'    => $product->category_id,
            'price'          => $product->price,
            'price_min'      => $product->price_min,
            'price_max'      => $product->price_max,
            'stock_quantity' => $product->stock_quantity,
            'unit'           => $product->unit,
            'latitude'       => $product->latitude,
            'longitude'      => $product->longitude,
            'image_url'      => $this->buildUrl($product->image_url),
            'contact_person' => $product->contact_person,
            'contact_phone'  => $product->contact_phone,
            'contact_email'  => $product->contact_email,
            'is_active'      => $product->is_active,
        ];
    }
}