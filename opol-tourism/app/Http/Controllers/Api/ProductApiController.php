<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductApiController extends Controller
{
    public function index(Request $request)
    {
        // The mobile Browse screen asks for per_page=100 and filters
        // client-side. This used to be hard-coded to 15, so only the 15
        // newest products ever showed. Honour per_page (capped).
        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $query = Product::with(['category:id,name', 'barangay:id,name'])
            ->where('is_archived', false)
            ->where('is_active', true)
            ->where('status', 'approved');

        if ($request->barangay_id) $query->where('barangay_id', $request->barangay_id);
        if ($request->category_id) $query->where('category_id', $request->category_id);
        if ($request->search)      $query->where('name', 'like', "%{$request->search}%");

        $products = $query->orderBy('created_at', 'desc')->paginate($perPage);

        // Build the base URL once instead of once per product.
        $base = request()->getSchemeAndHttpHost() . '/storage/';

        return response()->json([
            'data' => $products->getCollection()->map(fn ($p) => $this->format($p, $base))->values(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page'    => $products->lastPage(),
                'total'        => $products->total(),
            ],
        ]);
    }

    public function show($id)
    {
        $product = Product::with(['category:id,name', 'barangay:id,name'])
            ->where('is_archived', false)
            ->findOrFail($id);

        return response()->json(
            $this->format($product, request()->getSchemeAndHttpHost() . '/storage/')
        );
    }

    private function buildUrl(?string $url, string $base): ?string
    {
        if (!$url) return null;
        if (str_starts_with($url, 'http')) return $url;
        return $base . $url;
    }

    private function format(Product $product, string $base): array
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
            'image_url'      => $this->buildUrl($product->image_url, $base),
            'contact_person' => $product->contact_person,
            'contact_phone'  => $product->contact_phone,
            'contact_email'  => $product->contact_email,
            'is_active'      => $product->is_active,
        ];
    }
}