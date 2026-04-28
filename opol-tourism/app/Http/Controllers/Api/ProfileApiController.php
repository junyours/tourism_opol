<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\TouristAttraction;
use App\Models\VisitHistory;
use App\Models\Review;

class ProfileApiController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load('barangay');

        $stats = [
            'visited_spots'      => DB::table('visit_history')->where('tourist_id', $user->id)->distinct('tourist_spot_id')->count('tourist_spot_id'),
            'total_visits'       => DB::table('visit_history')->where('tourist_id', $user->id)->count(),
            'total_reviews'      => DB::table('reviews')->where('user_id', $user->id)->where('is_archived', false)->count(),
            'total_spots'        => DB::table('tourist_attractions')->where('is_archived', false)->count(),
            'completion_percent' => 0,
        ];

        $stats['completion_percent'] = $stats['total_spots'] > 0
            ? (int) round(($stats['visited_spots'] / $stats['total_spots']) * 100)
            : 0;

        // Last 3 unique spots visited (for profile footprints cards)
        $recent_visits = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->where('visit_history.tourist_id', $user->id)
            ->select(
                DB::raw('MAX(visit_history.id) as id'),
                DB::raw('MAX(visit_history.visited_at) as visited_at'),
                DB::raw('MAX(visit_history.check_in_method) as check_in_method'),
                'tourist_attractions.id as spot_id',
                'tourist_attractions.name as spot_name',
                'tourist_attractions.barangay_id',
                'barangays.name as barangay_name',
                'tourist_attractions.image_url',
                DB::raw('COUNT(visit_history.id) as visit_count')
            )
            ->groupBy(
                'tourist_attractions.id',
                'tourist_attractions.name',
                'tourist_attractions.barangay_id',
                'barangays.name',
                'tourist_attractions.image_url'
            )
            ->orderByDesc(DB::raw('MAX(visit_history.visited_at)'))
            ->limit(3)
            ->get()
            ->map(function ($visit) {
                if ($visit->image_url && !str_starts_with($visit->image_url, 'http')) {
                    $visit->image_url = url('storage/' . $visit->image_url);
                }
                return $visit;
            });

        // ❌ recent_activity removed from response – no longer used in frontend
        // Keeping it for API backward compatibility but can be omitted
        $recent_activity = collect();

        return response()->json([
            'user'            => $this->formatUser($user),
            'stats'           => $stats,
            'recent_visits'   => $recent_visits,
            'recent_activity' => $recent_activity, // empty collection
        ]);
    }

    /**
     * GET /api/profile/logs
     * All visited spots grouped (no repetition) for the Logs page.
     */
    public function logs(Request $request)
    {
        $user = $request->user();

        $spots = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->where('visit_history.tourist_id', $user->id)
            ->select(
                'tourist_attractions.id as spot_id',
                'tourist_attractions.name as spot_name',
                'tourist_attractions.barangay_id',
                'barangays.name as barangay_name',
                'tourist_attractions.image_url',
                'tourist_attractions.address',
                'tourist_attractions.description',
                DB::raw('COUNT(visit_history.id) as visit_count'),
                DB::raw('MAX(visit_history.visited_at) as last_visited_at')
            )
            ->groupBy(
                'tourist_attractions.id',
                'tourist_attractions.name',
                'tourist_attractions.barangay_id',
                'barangays.name',
                'tourist_attractions.image_url',
                'tourist_attractions.address',
                'tourist_attractions.description'
            )
            ->orderByDesc(DB::raw('MAX(visit_history.visited_at)'))
            ->get()
            ->map(function ($spot) {
                if ($spot->image_url && !str_starts_with($spot->image_url, 'http')) {
                    $spot->image_url = url('storage/' . $spot->image_url);
                }
                return $spot;
            });

        // Optional stats for the Logs screen (matches frontend expectation)
        $stats = [
            'total_visits'   => DB::table('visit_history')->where('tourist_id', $user->id)->count(),
            'visited_spots'  => $spots->count(),
            'total_spots'    => DB::table('tourist_attractions')->where('is_archived', false)->count(),
            'total_reviews'  => DB::table('reviews')->where('user_id', $user->id)->where('is_archived', false)->count(),
        ];

        return response()->json([
            'spots' => $spots,
            'stats' => $stats,
        ]);
    }

    /**
     * GET /api/profile/footprint/{spotId}
     * Full footprint detail: spot info + all visit logs + reviews + avg rating.
     * ✅ Uses Eloquent to avoid SQL errors.
     */
    public function footprint(Request $request, $spotId)
    {
        $user = $request->user();

        // Get spot with relationships using Eloquent
        $spot = TouristAttraction::with(['barangay', 'category'])
            ->where('id', $spotId)
            ->where('is_archived', false)
            ->first();

        if (!$spot) {
            return response()->json(['message' => 'Spot not found.'], 404);
        }

        // Format spot data
        $spotData = [
            'id'             => $spot->id,
            'name'           => $spot->name,
            'description'    => $spot->description,
            'address'        => $spot->address,
            'image_url'      => $spot->image_url ? url('storage/' . $spot->image_url) : null,
            'entrance_fee'   => $spot->entrance_fee,
            'barangay_name'  => $spot->barangay?->name,
            'category_name'  => $spot->category?->name,
        ];

        // Gallery images
        $gallery = is_array($spot->images) ? $spot->images : json_decode($spot->images ?? '[]', true);
        $spotData['gallery'] = collect($gallery)
            ->map(fn($img) => $img ? (str_starts_with($img, 'http') ? $img : url('storage/' . $img)) : null)
            ->filter()
            ->values()
            ->all();

        // Visit logs
        $logs = VisitHistory::where('tourist_id', $user->id)
            ->where('tourist_spot_id', $spotId)
            ->orderBy('visited_at', 'desc')
            ->get(['id', 'visited_at', 'check_in_method', 'notes']);

        // User's reviews
        $myReviews = Review::where('user_id', $user->id)
            ->where('tourist_spot_id', $spotId)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get(['id', 'rating', 'comment', 'created_at']);

        // Average rating (all users)
        $avgRating = Review::where('tourist_spot_id', $spotId)
            ->where('is_archived', false)
            ->avg('rating') ?? 0;

        $totalRatings = Review::where('tourist_spot_id', $spotId)
            ->where('is_archived', false)
            ->count();

        return response()->json([
            'spot'          => $spotData,
            'logs'          => $logs,
            'my_reviews'    => $myReviews,
            'avg_rating'    => round($avgRating, 1),
            'total_ratings' => $totalRatings,
            'visit_count'   => $logs->count(),
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'full_name'   => 'required|string|max:255',
            'phone'       => 'nullable|string|max:20',
            'bio'         => 'nullable|string|max:500',
            'barangay_id' => 'nullable|integer|exists:barangays,id',
        ]);

        $request->user()->update($request->only('full_name', 'phone', 'bio', 'barangay_id'));

        return response()->json([
            'message' => 'Profile updated.',
            'user'    => $this->formatUser($request->user()->fresh('barangay')),
        ]);
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096',
        ]);

        $user = $request->user();

        if ($user->avatar_url && !str_starts_with($user->avatar_url, 'http')) {
            Storage::disk('public')->delete($user->avatar_url);
        } elseif ($user->avatar_url && str_contains($user->avatar_url, '/storage/avatars/')) {
            $old = str_replace(url('storage') . '/', '', $user->avatar_url);
            Storage::disk('public')->delete($old);
        }

        $path    = $request->file('avatar')->store('avatars', 'public');
        $fullUrl = url('storage/' . $path);

        $user->update(['avatar_url' => $fullUrl]);

        return response()->json([
            'message'    => 'Avatar updated.',
            'avatar_url' => $fullUrl,
            'user'       => $this->formatUser($user->fresh('barangay')),
        ]);
    }

    private function formatUser($user): array
    {
        return [
            'id'          => $user->id,
            'full_name'   => $user->full_name,
            'email'       => $user->email,
            'phone'       => $user->phone,
            'role'        => $user->role,
            'avatar_url'  => $user->avatar_url,
            'barangay_id' => $user->barangay_id,
            'barangay'    => $user->barangay?->name,
            'bio'         => $user->bio,
        ];
    }
}