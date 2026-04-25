<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class VisitApiController extends Controller
{
    public function index()
    {
        $visits = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->join('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id') // ← fixed: get barangay name from barangays table
            ->where('visit_history.tourist_id', auth()->id())
            ->select(
                'visit_history.id',
                'visit_history.visited_at',
                'visit_history.check_in_method',
                'tourist_attractions.id as spot_id',
                'tourist_attractions.name as spot_name',
                'barangays.name as barangay',             // ← was tourist_attractions.barangay (doesn't exist)
                'tourist_attractions.image_url',
                'tourist_attractions.average_rating'
            )
            ->orderByDesc('visit_history.visited_at')
            ->paginate(20);

        return response()->json([
            'data' => $visits->items(),
            'meta' => [
                'current_page' => $visits->currentPage(),
                'last_page'    => $visits->lastPage(),
                'total'        => $visits->total(),
            ],
        ]);
    }

    public function stats()
    {
        $userId     = auth()->id();
        $totalSpots = DB::table('tourist_attractions')
                        ->where('status', 'approved')
                        ->whereNull('deleted_at')
                        ->count();

        $visited = DB::table('visit_history')
                     ->where('tourist_id', $userId)
                     ->distinct('tourist_spot_id')
                     ->count('tourist_spot_id');

        return response()->json([
            'total_visits'       => DB::table('visit_history')->where('tourist_id', $userId)->count(),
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