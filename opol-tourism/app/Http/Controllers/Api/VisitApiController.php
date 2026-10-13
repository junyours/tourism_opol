<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class VisitApiController extends Controller
{
    private function buildUrl(?string $imageUrl): ?string
    {
        if (!$imageUrl) return null;
        if (str_starts_with($imageUrl, 'http')) return $imageUrl;
        return request()->getSchemeAndHttpHost() . '/storage/' . $imageUrl;
    }

    public function index()
    {
        $visits = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->join('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->where('visit_history.tourist_id', auth()->id())
            ->select(
                'visit_history.id',
                'visit_history.visited_at',
                'visit_history.check_in_method',
                'tourist_attractions.id as spot_id',
                'tourist_attractions.name as spot_name',
                'barangays.name as barangay',
                'tourist_attractions.image_url',
                'tourist_attractions.average_rating'
            )
            ->orderByDesc('visit_history.visited_at')
            ->paginate(20);

        $base = request()->getSchemeAndHttpHost();

        return response()->json([
            'data' => collect($visits->items())->map(function ($visit) use ($base) {
                $img = $visit->image_url;
                $visit->image_url = !$img ? null
                    : (str_starts_with($img, 'http') ? $img : $base . '/storage/' . $img);
                return $visit;
            }),
            'meta' => [
                'current_page' => $visits->currentPage(),
                'last_page'    => $visits->lastPage(),
                'total'        => $visits->total(),
            ],
        ]);
    }

    public function stats()
    {
        $userId = auth()->id();

        // Same for every tourist, so cache it briefly.
        $totalSpots = Cache::remember('profile:total_spots', 300, fn () =>
            DB::table('tourist_attractions')
                ->where('status', 'approved')
                ->whereNull('deleted_at')
                ->count()
        );

        // Visits + distinct spots in a single query.
        $v = DB::table('visit_history')
            ->where('tourist_id', $userId)
            ->selectRaw('COUNT(*) as total_visits, COUNT(DISTINCT tourist_spot_id) as visited')
            ->first();

        $visited = (int) ($v->visited ?? 0);

        return response()->json([
            'total_visits'       => (int) ($v->total_visits ?? 0),
            'visited_spots'      => $visited,
            'total_spots'        => $totalSpots,
            'completion_percent' => $totalSpots > 0 ? round(($visited / $totalSpots) * 100) : 0,
            'total_reviews'      => DB::table('reviews')
                                      ->where('user_id', $userId)
                                      ->where('is_archived', false)
                                      ->count(),
        ]);
    }
}