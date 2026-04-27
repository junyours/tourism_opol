<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

        $recent_visits = DB::table('visit_history')
            ->join('tourist_attractions', 'visit_history.tourist_spot_id', '=', 'tourist_attractions.id')
            ->leftJoin('barangays', 'tourist_attractions.barangay_id', '=', 'barangays.id')
            ->where('visit_history.tourist_id', $user->id)
            ->select(
                'visit_history.id',
                'visit_history.visited_at',
                'visit_history.check_in_method',
                'tourist_attractions.id as spot_id',
                'tourist_attractions.name as spot_name',
                'tourist_attractions.barangay_id',
                'barangays.name as barangay_name',
                'tourist_attractions.image_url'
            )
            ->orderByDesc('visit_history.visited_at')
            ->limit(5)->get()
            ->map(function ($visit) {
                if ($visit->image_url && !str_starts_with($visit->image_url, 'http')) {
                    $visit->image_url = url('storage/' . $visit->image_url);
                }
                return $visit;
            });

        return response()->json([
            'user'          => $this->formatUser($user),
            'stats'         => $stats,
            'recent_visits' => $recent_visits,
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

        // Delete old avatar if it was stored locally
        if ($user->avatar_url && !str_starts_with($user->avatar_url, 'http')) {
            Storage::disk('public')->delete($user->avatar_url);
        } elseif ($user->avatar_url && str_contains($user->avatar_url, '/storage/avatars/')) {
            $old = str_replace(url('storage') . '/', '', $user->avatar_url);
            Storage::disk('public')->delete($old);
        }

        // Store new avatar
        $path = $request->file('avatar')->store('avatars', 'public');
        $fullUrl = url('storage/' . $path);

        $user->update(['avatar_url' => $fullUrl]);

        return response()->json([
            'message'    => 'Avatar updated.',
            'avatar_url' => $fullUrl,
            'user'       => $this->formatUser($user->fresh('barangay')),
        ]);
    }

    // ── shared user formatter ─────────────────────────────────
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