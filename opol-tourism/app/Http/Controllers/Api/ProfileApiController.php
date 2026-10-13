<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

        $stats = $this->visitStats($user->id) + ['completion_percent' => 0];

        $stats['completion_percent'] = $stats['total_spots'] > 0
            ? (int) round(($stats['visited_spots'] / $stats['total_spots']) * 100)
            : 0;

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

        return response()->json([
            'user'            => $this->formatUser($user),
            'stats'           => $stats,
            'recent_visits'   => $recent_visits,
            'recent_activity' => collect(),
        ]);
    }

    // The four headline numbers, with the two visit counts worked out in ONE
    // query (was two) and the whole-island spot total remembered for a few
    // minutes (it is the same for every tourist and rarely changes).
    private function visitStats(string $userId): array
    {
        $agg = DB::table('visit_history as vh')
            ->leftJoin('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
            ->where('vh.tourist_id', $userId)
            ->selectRaw('COUNT(*) as total_visits, COUNT(DISTINCT CASE WHEN ta.is_active = 1 AND ta.deleted_at IS NULL THEN vh.tourist_spot_id END) as visited_spots')
            ->first();

        return [
            'visited_spots' => (int) ($agg->visited_spots ?? 0),
            'total_visits'  => (int) ($agg->total_visits ?? 0),
            'total_reviews' => DB::table('reviews')->where('user_id', $userId)->where('is_archived', false)->count(),
            'total_spots'   => Cache::remember('profile:total_spots', 300, fn () =>
                DB::table('tourist_attractions')->where('is_active', true)->whereNull('deleted_at')->count()),
        ];
    }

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
                'tourist_attractions.is_active',
                DB::raw('CASE WHEN tourist_attractions.deleted_at IS NOT NULL THEN 1 ELSE 0 END as is_archived'),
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
                'tourist_attractions.description',
                'tourist_attractions.is_active',
                'tourist_attractions.deleted_at'
            )
            ->orderByDesc(DB::raw('MAX(visit_history.visited_at)'))
            ->get();

        // Every visit and every companion row for this tourist, in TWO queries,
        // then handed out to the right spot / day in PHP (was one query per
        // spot, plus two more per visit).
        $visitsBySpot = DB::table('visit_history')
            ->where('tourist_id', $user->id)
            ->orderByDesc('visited_at')
            ->get(['id', 'tourist_spot_id', 'visited_at', 'visit_type', 'check_in_method'])
            ->groupBy('tourist_spot_id');

        $companionsByDay = DB::table('visit_history')
            ->where('scanned_by', $user->id)
            ->whereNotNull('companion_name')
            ->get(['tourist_spot_id', 'visited_at', 'companion_name', 'sex', 'origin'])
            ->groupBy(fn ($row) => $row->tourist_spot_id . '|' . substr((string) $row->visited_at, 0, 10));

        $spots = $spots->map(function ($spot) use ($visitsBySpot, $companionsByDay) {
            if ($spot->image_url && !str_starts_with($spot->image_url, 'http')) {
                $spot->image_url = url('storage/' . $spot->image_url);
            }

            $spot->visits = ($visitsBySpot->get($spot->spot_id) ?? collect())->map(function ($visit) use ($spot, $companionsByDay) {
                $key = $spot->spot_id . '|' . substr((string) $visit->visited_at, 0, 10);
                return (object) [
                    'id'              => $visit->id,
                    'visited_at'      => $visit->visited_at,
                    'visit_type'      => $visit->visit_type,
                    'check_in_method' => $visit->check_in_method,
                    'companions'      => ($companionsByDay->get($key) ?? collect())->map(fn ($c) => [
                        'companion_name' => $c->companion_name,
                        'sex'            => $c->sex,
                        'origin'         => $c->origin,
                    ])->values(),
                ];
            })->values();

            return $spot;
        });

        $stats = $this->visitStats($user->id);

        return response()->json([
            'spots' => $spots,
            'stats' => $stats,
        ]);
    }

    public function footprint(Request $request, $spotId)
    {
        $user = $request->user();

        // Include archived spots but flag them
        $spot = TouristAttraction::with(['barangay', 'category'])
            ->where('id', $spotId)
            ->first();

        if (!$spot) {
            return response()->json(['message' => 'Spot not found.'], 404);
        }

        $isArchived = !$spot->is_active || $spot->deleted_at !== null;

        $spotData = [
            'id'           => $spot->id,
            'name'         => $spot->name,
            'description'  => $spot->description,
            'address'      => $spot->address,
            'image_url'    => $spot->image_url
                ? (str_starts_with($spot->image_url, 'http') ? $spot->image_url : url('storage/' . $spot->image_url))
                : null,
            'entrance_fee' => $spot->entrance_fee,
            'barangay_name'=> $spot->barangay?->name,
            'category_name'=> $spot->category?->name,
            'is_archived'  => $isArchived, // ← flag for frontend
        ];

        $gallery = is_array($spot->images) ? $spot->images : json_decode($spot->images ?? '[]', true);
        $spotData['gallery'] = collect($gallery)
            ->map(fn($img) => $img ? (str_starts_with($img, 'http') ? $img : url('storage/' . $img)) : null)
            ->filter()
            ->values()
            ->all();

        // All companions checked in at this spot, ONE query, sorted into days here
        // (was one query per visit).
        $companionsByDay = DB::table('visit_history')
            ->where('scanned_by', $user->id)
            ->where('tourist_spot_id', $spotId)
            ->whereNotNull('companion_name')
            ->get(['visited_at', 'companion_name', 'sex', 'origin'])
            ->groupBy(fn ($row) => substr((string) $row->visited_at, 0, 10));

        $logs = VisitHistory::where('tourist_id', $user->id)
            ->where('tourist_spot_id', $spotId)
            ->orderBy('visited_at', 'desc')
            ->get(['id', 'visited_at', 'check_in_method', 'visit_type', 'notes'])
            ->map(function ($log) use ($companionsByDay) {
                $day = \Carbon\Carbon::parse($log->visited_at)->toDateString();

                $log->companions  = ($companionsByDay->get($day) ?? collect())->map(fn ($c) => [
                    'companion_name' => $c->companion_name,
                    'sex'            => $c->sex,
                    'origin'         => $c->origin,
                ])->values();
                $log->visit_label = match($log->visit_type) {
                    'solo'              => 'Solo Visit',
                    'me_and_companions' => 'With Companions',
                    'others_only'       => 'Checked in Others',
                    default             => 'Solo Visit',
                };
                return $log;
            });

        $myReviews = Review::where('user_id', $user->id)
            ->where('tourist_spot_id', $spotId)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get(['id', 'rating', 'comment', 'created_at']);

        $ratingAgg    = Review::where('tourist_spot_id', $spotId)->where('is_archived', false)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as total')->first();
        $avgRating    = $ratingAgg->avg_rating ?? 0;
        $totalRatings = (int) ($ratingAgg->total ?? 0);

        return response()->json([
            'spot'          => $spotData,
            'logs'          => $logs,
            'my_reviews'    => $myReviews,
            'avg_rating'    => round((float) $avgRating, 1),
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