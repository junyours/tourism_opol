<?php

namespace App\Http\Controllers\Api;

use App\Events\CheckInRecorded;
use App\Http\Controllers\Controller;
use App\Models\TouristAttraction;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SpotApiController extends Controller
{
    public function index(Request $request)
    {
        $query = TouristAttraction::where('status', 'approved')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->with(['category', 'barangay']);

        if ($request->search) {
            $query->where(fn($q) =>
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('description', 'like', "%{$request->search}%")
            );
        }

        if ($request->category_id) $query->where('category_id', $request->category_id);
        if ($request->barangay_id) $query->where('barangay_id', $request->barangay_id);

        $spots = $query->orderByDesc('average_rating')->orderBy('name')->paginate(20);

        return response()->json([
            'data' => $spots->map(fn($s) => $this->format($s)),
            'meta' => [
                'current_page' => $spots->currentPage(),
                'last_page'    => $spots->lastPage(),
                'total'        => $spots->total(),
            ],
        ]);
    }

    public function show($id)
    {
        $spot = TouristAttraction::where('status', 'approved')
            ->whereNull('deleted_at')
            ->with(['category', 'barangay', 'amenities', 'activities'])
            ->findOrFail($id);

        $userId = auth('sanctum')->id();

        $hasVisited = $userId ? DB::table('visit_history')
            ->where('tourist_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->exists() : false;

        $hasReviewed = $userId ? DB::table('reviews')
            ->where('user_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->where('is_archived', false)
            ->exists() : false;

        $myReview = $userId ? DB::table('reviews')
            ->where('user_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->where('is_archived', false)
            ->select('id', 'user_id', 'rating', 'comment', 'created_at')
            ->first() : null;

        $reviews = DB::table('reviews')
            ->join('profiles', 'reviews.user_id', '=', 'profiles.id')
            ->where('reviews.tourist_spot_id', $spot->id)
            ->where('reviews.is_archived', false)
            ->where('reviews.is_visible', true)
            ->select('reviews.*', 'profiles.full_name as user_name', 'profiles.avatar_url')
            ->orderByDesc('reviews.created_at')
            ->limit(20)
            ->get();

        $nearby = TouristAttraction::where('status', 'approved')
            ->whereNull('deleted_at')
            ->where('barangay_id', $spot->barangay_id)
            ->where('id', '!=', $spot->id)
            ->with(['category', 'barangay'])
            ->limit(3)
            ->get()
            ->map(fn($s) => $this->format($s));

        return response()->json([
            'spot'         => $this->format($spot, true),
            'reviews'      => $reviews,
            'nearby'       => $nearby,
            'has_visited'  => $hasVisited,
            'has_reviewed' => $hasReviewed,
            'my_review'    => $myReview,
        ]);
    }

    public function checkIn(Request $request, $id)
    {
        $request->validate([
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'method'    => 'nullable|in:qr_scan,manual',
        ]);

        $spot = TouristAttraction::where('status', 'approved')
            ->whereNull('deleted_at')
            ->where('qr_code_data', $id)
            ->with('barangay')
            ->firstOrFail();

        $userId  = auth()->id();
        $tourist = auth()->user();

        $alreadyToday = DB::table('visit_history')
            ->where('tourist_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->whereDate('visited_at', today())
            ->exists();

        if ($alreadyToday) {
            return response()->json([
                'success' => false,
                'message' => 'Already checked in today!'
            ], 409);
        }

        DB::table('visit_history')->insert([
            'id'              => Str::uuid(),
            'tourist_id'      => $userId,
            'tourist_spot_id' => $spot->id,
            'visited_at'      => now(),
            'latitude'        => $request->latitude,
            'longitude'       => $request->longitude,
            'check_in_method' => $request->method ?? 'qr_scan',
            'sex'             => $tourist->sex ?? null,
            'origin'          => $tourist->origin ?? null,
            'created_at'      => now(),
        ]);

        DB::table('tourist_attractions')
            ->where('id', $spot->id)
            ->increment('total_visits');

        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $userId,
            'title'        => "✅ Checked in at {$spot->name}!",
            'message'      => "You've successfully visited {$spot->name}. Don't forget to leave a review!",
            'type'         => 'checkin',
            'related_type' => 'tourist_attraction',
            'related_id'   => $spot->id,
            'is_read'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        broadcast(new CheckInRecorded(
            touristName: $tourist->full_name ?? 'Anonymous',
            spotName:    $spot->name,
            spotId:      (string) $spot->id,
            barangay:    $spot->barangay?->name,
            barangayId:  (string) $spot->barangay_id,
            origin:      $tourist->origin ?? null,
            visitedAt:   now()->toIso8601String(),
        ))->toOthers();

        return response()->json([
            'success'  => true,
            'message'  => 'Welcome to ' . $spot->name . '!',
            'spot'     => $this->format($spot),
            'spot_id'  => $spot->id,
        ]);
    }

    public function categories()
    {
        return response()->json([
            'data' => Category::where('type', 'tourist_spot')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'icon', 'color']),
        ]);
    }

    public function barangays()
    {
        return response()->json([
            'data' => \App\Models\Barangay::where('is_active', true)
                ->orderBy('display_order')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    private function buildUrl(?string $imageUrl): ?string
    {
        if (!$imageUrl) return null;
        if (str_starts_with($imageUrl, 'http')) return $imageUrl;
        return request()->getSchemeAndHttpHost() . '/storage/' . $imageUrl;
    }

    private function format(TouristAttraction $spot, bool $full = false): array
    {
        $base = [
            'id'             => $spot->id,
            'name'           => $spot->name,
            'slug'           => $spot->slug,
            'barangay_id'    => $spot->barangay_id,
            'barangay'       => $spot->barangay?->name,
            'address'        => $spot->address,
            'latitude'       => $spot->latitude,
            'longitude'      => $spot->longitude,
            'image_url'      => $this->buildUrl($spot->image_url),
            'images'         => collect($spot->images ?? [])->map(fn($img) => $this->buildUrl($img))->filter()->values(),
            'average_rating' => $spot->average_rating,
            'total_visits'   => $spot->total_visits,
            'category'       => $spot->category?->name,
            'category_id'    => $spot->category_id,
            'entrance_fee'   => $spot->entrance_fee,
        ];

        if ($full) {
            $base += [
                'description'     => $spot->description,
                'amenities'       => $spot->amenities->map(fn($a) => ['id' => $a->id, 'name' => $a->name]),
                'activities'      => $spot->activities->map(fn($a) => ['id' => $a->id, 'name' => $a->name]),
                'operating_hours' => $spot->operating_hours,
                'contact_person'  => $spot->contact_person,
                'contact_phone'   => $spot->contact_phone,
                'contact_email'   => $spot->contact_email,
                'qr_code_url'     => $this->buildUrl($spot->qr_code_url),
                'weather_lat'     => $spot->weather_lat,
                'weather_lng'     => $spot->weather_lng,
            ];
        }

        return $base;
    }
}