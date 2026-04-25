<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReviewApiController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'tourist_spot_id' => 'required|exists:tourist_attractions,id',
            'rating'          => 'required|integer|min:1|max:5',
            'comment'         => 'nullable|string|max:1000',
            'title'           => 'nullable|string|max:255',
        ]);

        // FIX: use auth('sanctum')->id() so visit check works correctly
        $userId = auth('sanctum')->id();

        $hasVisited = DB::table('visit_history')
            ->where('tourist_id', $userId)
            ->where('tourist_spot_id', $request->tourist_spot_id)
            ->exists();

        if (!$hasVisited) {
            return response()->json(['message' => 'You must visit this spot before reviewing.'], 422);
        }

        $existing = DB::table('reviews')
            ->where('user_id', $userId)
            ->where('tourist_spot_id', $request->tourist_spot_id)
            ->where('is_archived', false)
            ->first();

        $isNew = !$existing;

        if ($existing) {
            DB::table('reviews')->where('id', $existing->id)->update([
                'rating'     => $request->rating,
                'title'      => $request->title,
                'comment'    => $request->comment,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('reviews')->insert([
                'id'              => Str::uuid(),
                'user_id'         => $userId,
                'tourist_spot_id' => $request->tourist_spot_id,
                'rating'          => $request->rating,
                'title'           => $request->title,
                'comment'         => $request->comment,
                'is_visible'      => true,
                'is_archived'     => false,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }

        // Update average rating
        $avg = DB::table('reviews')
            ->where('tourist_spot_id', $request->tourist_spot_id)
            ->where('is_archived', false)
            ->avg('rating');

        DB::table('tourist_attractions')
            ->where('id', $request->tourist_spot_id)
            ->update(['average_rating' => round($avg, 2)]);

        // Get spot name for notification
        $spot = DB::table('tourist_attractions')
            ->where('id', $request->tourist_spot_id)
            ->first();

        // Send notification only on new review
        if ($isNew && $spot) {
            DB::table('notifications')->insert([
                'id'           => Str::uuid(),
                'user_id'      => $userId,
                'title'        => '⭐ Review Submitted!',
                'message'      => "Thank you for reviewing {$spot->name}! Your feedback helps other tourists.",
                'type'         => 'review',
                'related_type' => 'tourist_attraction',
                'related_id'   => $request->tourist_spot_id,
                'is_read'      => false,
                'created_at'   => now(),
            ]);
        }

        return response()->json(['message' => $existing ? 'Review updated.' : 'Review submitted.']);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'rating'  => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        $review = DB::table('reviews')
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->first();

        if (!$review) return response()->json(['message' => 'Review not found.'], 404);

        DB::table('reviews')->where('id', $id)->update([
            'rating'     => $request->rating,
            'comment'    => $request->comment,
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Review updated.']);
    }

    // ── Soft-delete a review ──────────────────────────────────
    public function destroy($id)
    {
        $review = DB::table('reviews')
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->first();

        if (!$review) return response()->json(['message' => 'Review not found.'], 404);

        DB::table('reviews')->where('id', $id)->update([
            'is_archived' => true,
            'updated_at'  => now(),
        ]);

        // Recalculate average rating after deletion
        $avg = DB::table('reviews')
            ->where('tourist_spot_id', $review->tourist_spot_id)
            ->where('is_archived', false)
            ->avg('rating');

        DB::table('tourist_attractions')
            ->where('id', $review->tourist_spot_id)
            ->update(['average_rating' => round($avg ?? 0, 2)]);

        return response()->json(['message' => 'Review deleted.']);
    }

    public function mine()
    {
        $reviews = DB::table('reviews')
            ->join('tourist_attractions', 'reviews.tourist_spot_id', '=', 'tourist_attractions.id')
            ->where('reviews.user_id', auth()->id())
            ->where('reviews.is_archived', false)
            ->select(
                'reviews.*',
                'tourist_attractions.name as spot_name',
                'tourist_attractions.image_url as spot_image'
            )
            ->orderByDesc('reviews.created_at')
            ->get();

        return response()->json(['data' => $reviews]);
    }
}