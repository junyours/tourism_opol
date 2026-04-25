<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileApiController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load('barangay');

        $stats = [
            'visited_spots' => DB::table('visit_history')->where('tourist_id', $user->id)->distinct('tourist_spot_id')->count('tourist_spot_id'),
            'total_visits'  => DB::table('visit_history')->where('tourist_id', $user->id)->count(),
            'total_reviews' => DB::table('reviews')->where('user_id', $user->id)->where('is_archived', false)->count(),
        ];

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
            ->limit(5)->get();

        return response()->json([
            'user' => [
                'id'          => $user->id,
                'full_name'   => $user->full_name,
                'email'       => $user->email,
                'phone'       => $user->phone,
                'role'        => $user->role,
                'avatar_url'  => $user->avatar_url,
                'barangay_id' => $user->barangay_id,
                'barangay'    => $user->barangay?->name,
                'bio'         => $user->bio,
            ],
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
            'user'    => $request->user()->fresh('barangay'),
        ]);
    }
}