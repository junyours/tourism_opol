<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\Request;

class ServiceApiController extends Controller
{
    public function index(Request $request)
    {
        $query = Service::with(['category', 'barangay'])
            ->where('status', 'approved')
            ->where('is_active', true)
            ->where('is_archived', false);

        if ($request->search)      $query->where('name', 'like', "%{$request->search}%");
        if ($request->barangay_id) $query->where('barangay_id', $request->barangay_id);
        if ($request->category_id) $query->where('category_id', $request->category_id);

        $services = $query->orderBy('name')->paginate(15);

        return response()->json([
            'data' => $services->map(fn($s) => $this->format($s)),
            'meta' => [
                'current_page' => $services->currentPage(),
                'last_page'    => $services->lastPage(),
                'total'        => $services->total(),
            ],
        ]);
    }

    public function show($id)
    {
        $service = Service::with(['category', 'barangay'])
            ->where('status', 'approved')
            ->where('is_archived', false)
            ->findOrFail($id);

        return response()->json($this->format($service));
    }

    private function buildUrl(?string $url): ?string
    {
        if (!$url) return null;
        if (str_starts_with($url, 'http')) return $url;
        return request()->getSchemeAndHttpHost() . '/storage/' . $url;
    }

    private function format(Service $service): array
    {
        $galleryImages = [];
        if (!empty($service->images)) {
            $raw = is_string($service->images)
                ? json_decode($service->images, true)
                : $service->images;
            $galleryImages = array_map(fn($img) => $this->buildUrl($img), $raw ?? []);
        }

        // Safely convert available_until whether it's a Carbon instance or a plain string
        $availableUntil = $service->available_until;
        if ($availableUntil instanceof \Carbon\Carbon) {
            $availableUntil = $availableUntil->toDateTimeString();
        } elseif ($availableUntil) {
            $availableUntil = (string) $availableUntil;
        }

        return [
            'id'              => $service->id,
            'name'            => $service->name,
            'description'     => $service->description,
            'barangay_id'     => $service->barangay_id,
            'barangay'        => $service->barangay?->name,
            'category'        => $service->category?->name,
            'category_id'     => $service->category_id,
            'price_min'       => $service->price_min,
            'price_max'       => $service->price_max,
            'unit'            => $service->unit,
            'latitude'        => $service->latitude,
            'longitude'       => $service->longitude,
            'image_url'       => $this->buildUrl($service->image_url),
            'images'          => $galleryImages,
            'contact_person'  => $service->contact_person,
            'contact_phone'   => $service->contact_phone,
            'contact_email'   => $service->contact_email,
            'is_active'       => $service->is_active,
            'available_until' => $availableUntil,
        ];
    }
}