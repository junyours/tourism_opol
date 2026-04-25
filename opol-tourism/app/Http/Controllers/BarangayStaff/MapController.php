<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\TouristAttraction;
use App\Models\Service;
use App\Models\Product;
use App\Models\Barangay;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MapController extends Controller
{
    public function index()
    {
        $user     = Auth::user();
        $profile  = DB::table('profiles')->where('id', $user->id)->first();
        $barangay = $profile ? Barangay::find($profile->barangay_id) : null;

        $barangayId   = $barangay?->id;
        $barangayName = $barangay?->name ?? 'Unknown';

        $barangays = Barangay::active()->ordered()->get(['id', 'name']);

        $spots = TouristAttraction::where('is_archived', false)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('barangay')
            ->get()
            ->map(fn($s) => $this->mapSpot($s));

        $services = Service::where('is_archived', false)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('barangay')
            ->get()
            ->map(fn($s) => $this->mapService($s));

        $products = Product::where('is_archived', false)
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('barangay')
            ->get()
            ->map(fn($p) => $this->mapProduct($p));

        $mapboxToken = config('services.mapbox.token', env('MAPBOX_TOKEN', ''));

        return view('barangay-staff.map', compact(
            'spots', 'services', 'products',
            'barangays', 'barangayId', 'barangayName',
            'mapboxToken'
        ));
    }

    private function mapSpot($spot): object
    {
        $imageUrl = $spot->image_url;
        if ($imageUrl && !str_starts_with($imageUrl, 'http')) {
            $imageUrl = asset('storage/' . $imageUrl);
        }

        return (object)[
            'id'            => $spot->id,
            'name'          => $spot->name,
            'description'   => $spot->description ?? 'No description available.',
            'latitude'      => (float) $spot->latitude,
            'longitude'     => (float) $spot->longitude,
            'barangay'      => $spot->barangay?->name ?? 'N/A',
            'barangay_id'   => $spot->barangay_id,
            'image_url'     => $imageUrl,
            'contact_phone' => $spot->contact_phone,
            'contact_email' => $spot->contact_email,
            'entrance_fee'  => $spot->entrance_fee,
        ];
    }

    private function mapService($service): object
    {
        $imageUrl = $service->image_url;
        if ($imageUrl && !str_starts_with($imageUrl, 'http')) {
            $imageUrl = asset('storage/' . $imageUrl);
        }

        return (object)[
            'id'            => $service->id,
            'name'          => $service->name,
            'description'   => $service->description ?? 'No description available.',
            'latitude'      => (float) $service->latitude,
            'longitude'     => (float) $service->longitude,
            'barangay'      => $service->barangay?->name ?? 'N/A',
            'barangay_id'   => $service->barangay_id,
            'image_url'     => $imageUrl,
            'contact_phone' => $service->contact_phone,
            'contact_email' => $service->contact_email,
            'price_min'     => $service->price_min,
            'price_max'     => $service->price_max,
        ];
    }

    private function mapProduct($product): object
    {
        $imageUrl = $product->image_url;
        if ($imageUrl && !str_starts_with($imageUrl, 'http')) {
            $imageUrl = asset('storage/' . $imageUrl);
        }

        return (object)[
            'id'            => $product->id,
            'name'          => $product->name,
            'description'   => $product->description ?? 'No description available.',
            'latitude'      => (float) $product->latitude,
            'longitude'     => (float) $product->longitude,
            'barangay'      => $product->barangay?->name ?? 'N/A',
            'barangay_id'   => $product->barangay_id,
            'image_url'     => $imageUrl,
            'contact_phone' => $product->contact_phone,
            'contact_email' => $product->contact_email,
            'price'         => $product->price,
        ];
    }
}