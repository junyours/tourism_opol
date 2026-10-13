<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceRating;
use Illuminate\Http\Request;

class ServiceApiController extends Controller
{
    public function index(Request $request)
    {
        // Callers (Browse, booking pickers) ask for per_page up to 100 and
        // filter client-side. This was hard-coded to 15, silently hiding
        // everything past the first 15 services. Honour it (capped).
        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $query = Service::with(['category:id,name', 'barangay:id,name'])
            ->where('status', 'approved')
            ->where('is_active', true)
            ->where('is_archived', false);

        if ($request->search)      $query->where('name', 'like', "%{$request->search}%");
        if ($request->barangay_id) $query->where('barangay_id', $request->barangay_id);
        if ($request->category_id) $query->where('category_id', $request->category_id);

        $services = $query->orderBy('name')->paginate($perPage);

        // ONE grouped query for every rating on this page, instead of one
        // AVG/COUNT query per service (N+1).
        $ids  = $services->getCollection()->pluck('id');
        $aggs = ServiceRating::whereIn('service_id', $ids)
            ->selectRaw('service_id, AVG(rating) as avg_rating, COUNT(*) as review_count')
            ->groupBy('service_id')
            ->get()
            ->keyBy('service_id');
        $base = request()->getSchemeAndHttpHost() . '/storage/';

        return response()->json([
            'data' => $services->getCollection()
                ->map(fn($s) => $this->format($s, $base, $aggs->get($s->id) ?? false))
                ->values(),
            'meta' => [
                'current_page' => $services->currentPage(),
                'last_page'    => $services->lastPage(),
                'total'        => $services->total(),
            ],
        ]);
    }

    public function show($id)
    {
        $service = Service::with(['category:id,name', 'barangay:id,name'])
            ->where('status', 'approved')
            ->where('is_archived', false)
            ->findOrFail($id);

        return response()->json(
            $this->format($service, request()->getSchemeAndHttpHost() . '/storage/')
        );
    }

    private function buildUrl(?string $url, string $base): ?string
    {
        if (!$url) return null;
        if (str_starts_with($url, 'http')) return $url;
        return $base . $url;
    }

    /**
     * @param object|false|null $ratingAgg  pre-fetched aggregate row for this
     *        service; false = "no ratings" (from the batched list query);
     *        null = not supplied, so look it up (single-item show()).
     */
    private function format(Service $service, string $base, $ratingAgg = null): array
    {
        $galleryImages = [];
        if (!empty($service->images)) {
            $raw = is_string($service->images)
                ? json_decode($service->images, true)
                : $service->images;
            $galleryImages = array_map(fn($img) => $this->buildUrl($img, $base), $raw ?? []);
        }

        // Safely convert available_until whether it's a Carbon instance or a plain string
        $availableUntil = $service->available_until;
        if ($availableUntil instanceof \Carbon\Carbon) {
            $availableUntil = $availableUntil->toDateTimeString();
        } elseif ($availableUntil) {
            $availableUntil = (string) $availableUntil;
        }

        // Lightweight aggregate — just two numbers, safe to include on
        // every item in the main browse list. The full reviews list
        // itself is fetched separately (see reviews() below), only once
        // a tourist actually opens this specific service's details.
        if ($ratingAgg === null) {
            $ratingAgg = ServiceRating::where('service_id', $service->id)
                ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as review_count')
                ->first();
        }
        $avg   = $ratingAgg ? $ratingAgg->avg_rating : null;
        $count = $ratingAgg ? (int) $ratingAgg->review_count : 0;

        return [
            'id'              => $service->id,
            'name'            => $service->name,
            'description'     => $service->description,
            'barangay_id'     => $service->barangay_id,
            'barangay'        => $service->barangay?->name,
            'category'        => $service->category?->name,
            'category_id'     => $service->category_id,
            'price'           => $service->price,
            // Only ever set for transportation-category services — null
            // for everything else, meaning "not priced by distance."
            // Tourist-facing booking flow uses these (once the route
            // picker is built) to compute base_fare + (price_per_km ×
            // distance), same calculation as Service::computeTransportFare().
            'base_fare'       => $service->base_fare,
            'price_per_km'    => $service->price_per_km,
            'max_passengers'  => $service->max_passengers,
            // FEATURE: exposed for the tourist-facing vehicle-type
            // sub-filter in ServiceBookingScreen.tsx — only ever set
            // for transportation services (see the migration that
            // added these columns to `services`), null for everything
            // else, same optionality as base_fare/price_per_km above.
            'vehicle_type'    => $service->vehicle_type,
            'unit'            => $service->unit,
            'latitude'        => $service->latitude,
            'longitude'       => $service->longitude,
            'image_url'       => $this->buildUrl($service->image_url, $base),
            'images'          => $galleryImages,
            'contact_person'  => $service->contact_person,
            'contact_phone'   => $service->contact_phone,
            'contact_email'   => $service->contact_email,
            'is_active'       => $service->is_active,
            'available_until' => $availableUntil,
            'average_rating'  => $avg !== null ? round((float) $avg, 1) : null,
            'review_count'    => $count,
        ];
    }

    // ── GET /api/services/{id}/reviews ─────────────────────────
    // Separate from the lightweight average_rating/review_count already
    // included in format() above — this returns the actual review list,
    // fetched only once a tourist opens this specific service's details,
    // rather than bundling every service's full reviews into the main
    // browse list response.
    public function reviews($id)
    {
        // FIX: was ->get() — every review for this service in one
        // unbounded response, no pagination at all. A popular service
        // with dozens of reviews would return them all at once. Paginated
        // 10/page, matching guideReviews()'s own already-fixed pattern.
        $paginated = ServiceRating::where('service_id', $id)
            ->with('tourist:id,full_name')
            ->latest()
            ->paginate(10);

        $mapped = collect($paginated->items())->map(fn($r) => [
            'id'             => $r->id,
            'rating'         => $r->rating,
            'comment'        => $r->comment,
            'is_anonymous'   => $r->is_anonymous,
            'anonymous_name' => $r->anonymous_name,
            // Real name only ever shown when the tourist chose NOT
            // to post anonymously — matches the same rule the spot
            // review system already uses.
            'tourist_name'   => $r->is_anonymous ? null : ($r->tourist?->full_name ?? 'Tourist'),
            'created_at'     => $r->created_at,
        ]);

        // Computed over the FULL set, not just this page's 10 items —
        // otherwise average_rating/review_count would silently reflect
        // only whichever page happened to load, drifting as the tourist
        // pages through instead of staying the true overall figure.
        $agg = ServiceRating::where('service_id', $id)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as review_count')
            ->first();

        return response()->json([
            'data'           => $mapped,
            'average_rating' => $agg->avg_rating !== null ? round((float) $agg->avg_rating, 1) : null,
            'review_count'   => (int) ($agg->review_count ?? 0),
            'meta'           => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }
}