<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReviewApiController extends Controller
{
    // ── GET /api/reviews/random-anonymous-name ────────────────
    // Returns one freshly generated tourism-themed alias, used to show a
    // preview in the "Post anonymously" UI (with a reshuffle button) BEFORE
    // the tourist actually submits — not tied to any review yet. Shared by
    // both the spot-review screen and the guide-rating screen.
    public function randomAnonymousName()
    {
        return response()->json(['name' => $this->generateAnonymousName()]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'tourist_spot_id' => 'required|exists:tourist_attractions,id',
            // Ties this review to the SPECIFIC visit that earned it —
            // returned by SpotApiController::checkIn() as 'visit_id'.
            // Without this, a tourist visiting the same spot on separate
            // days could only ever have ONE review for that spot total
            // (each new submission silently overwriting the last) instead
            // of one review per completed visit.
            'visit_id'        => 'required|uuid|exists:visit_history,id',
            'rating'          => 'required|integer|min:1|max:5',
            'comment'         => 'nullable|string|max:1000',
            'title'           => 'nullable|string|max:255',
            'is_anonymous'    => 'nullable|boolean',
            // The specific alias the tourist previewed/shuffled to in the
            // app before submitting (via randomAnonymousName()). Optional —
            // if omitted, falls back to generating one server-side.
            'anonymous_name'  => 'nullable|string|max:255',
        ]);

        // FIX: use auth('sanctum')->id() so visit check works correctly
        $userId = auth('sanctum')->id();

        // Confirm this visit really belongs to this tourist and this
        // spot — prevents reviewing a visit that isn't theirs, or that
        // happened at a different spot.
        $visit = DB::table('visit_history')
            ->where('id', $request->visit_id)
            ->where('tourist_id', $userId)
            ->where('tourist_spot_id', $request->tourist_spot_id)
            ->first();

        if (!$visit) {
            return response()->json([
                'message' => 'Invalid visit — you can only review a visit you actually completed.',
            ], 422);
        }

        // Uniqueness is now per VISIT, not per spot — this is what
        // actually allows a second review after a second, separate visit.
        $existing = DB::table('reviews')
            ->where('user_id', $userId)
            ->where('visit_id', $request->visit_id)
            ->where('is_archived', false)
            ->first();

        $isNew = !$existing;

        // Opt-in anonymity: the tourist explicitly chooses per-review
        // whether to post as themselves or under a tourism-themed alias.
        // Priority for which alias to use:
        //   1. The exact one the tourist previewed/shuffled to in the app
        //      just now (trusted, since it came from our own generator).
        //   2. If none supplied and this review was ALREADY anonymous,
        //      keep the existing stable alias (don't silently change it
        //      on an unrelated edit).
        //   3. Otherwise, generate a fresh one server-side as a fallback
        //      (e.g. an older app version that doesn't send one).
        $isAnonymous = $request->boolean('is_anonymous', false);
        $anonymousName = null;
        if ($isAnonymous) {
            $anonymousName = $request->filled('anonymous_name')
                ? $request->anonymous_name
                : (($existing && $existing->is_anonymous && $existing->anonymous_name)
                    ? $existing->anonymous_name
                    : $this->generateAnonymousName());
        }

        if ($existing) {
            DB::table('reviews')->where('id', $existing->id)->update([
                'rating'         => $request->rating,
                'title'          => $request->title,
                'comment'        => $request->comment,
                'is_anonymous'   => $isAnonymous,
                'anonymous_name' => $anonymousName,
                'updated_at'     => now(),
            ]);
        } else {
            DB::table('reviews')->insert([
                'id'              => Str::uuid(),
                'user_id'         => $userId,
                'tourist_spot_id' => $request->tourist_spot_id,
                'visit_id'        => $request->visit_id,
                'rating'          => $request->rating,
                'title'           => $request->title,
                'comment'         => $request->comment,
                'is_anonymous'    => $isAnonymous,
                'anonymous_name'  => $anonymousName,
                'is_visible'      => true,
                'is_archived'     => false,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }

        $this->refreshSpotRating($request->tourist_spot_id);

        // Get spot name for notification
        $spot = DB::table('tourist_attractions')
            ->where('id', $request->tourist_spot_id)
            ->first();

        // Transform the original "✅ Check-in at [Spot]" notification in
        // place — matched precisely by visit_id (not just spot id), since
        // review uniqueness is per-VISIT and a tourist could have several
        // separate check-in notifications for the same spot across
        // different visits. Previously this method only ever INSERTED a
        // separate new "Review Submitted" notification, leaving the
        // original "tap to review" prompt sitting there unchanged
        // alongside it — so both ended up visible at once. Same fix
        // already applied to guide ratings (TouristBookingApiController).
        if ($isNew && $spot) {
            $existingNotification = DB::table('notifications')
                ->where('user_id', $userId)
                ->where('type', 'checkin')
                ->where('visit_id', $request->visit_id)
                ->first();

            if ($existingNotification) {
                DB::table('notifications')->where('id', $existingNotification->id)->update([
                    'title'      => '⭐ Review Submitted!',
                    'message'    => "Thank you for reviewing {$spot->name}! Your feedback helps other tourists.",
                    'type'       => 'review',
                    'is_read'    => true,
                    'updated_at' => now(),
                ]);
            } else {
                // Edge case — no matching check-in notification exists
                // (e.g. an older visit that predates this notification
                // system, or the visit_id column being null on it).
                // Insert the confirmation fresh instead.
                DB::table('notifications')->insert([
                    'id'           => Str::uuid(),
                    'user_id'      => $userId,
                    'title'        => '⭐ Review Submitted!',
                    'message'      => "Thank you for reviewing {$spot->name}! Your feedback helps other tourists.",
                    'type'         => 'review',
                    'related_type' => 'tourist_attraction',
                    'related_id'   => $request->tourist_spot_id,
                    'visit_id'     => $request->visit_id,
                    'is_read'      => false,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }
        }

        return response()->json(['message' => $existing ? 'Review updated.' : 'Review submitted.']);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'rating'         => 'required|integer|min:1|max:5',
            'comment'        => 'nullable|string|max:1000',
            'is_anonymous'   => 'nullable|boolean',
            'anonymous_name' => 'nullable|string|max:255',
        ]);

        $review = DB::table('reviews')
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->where('is_archived', false)
            ->first();

        if (!$review) return response()->json(['message' => 'Review not found.'], 404);

        // Same priority as store(): trust a freshly shuffled name from the
        // app if one was sent; otherwise keep the existing stable alias if
        // already anonymous; otherwise generate one server-side as a
        // fallback.
        $isAnonymous = $request->boolean('is_anonymous', false);
        $anonymousName = null;
        if ($isAnonymous) {
            $anonymousName = $request->filled('anonymous_name')
                ? $request->anonymous_name
                : (($review->is_anonymous && $review->anonymous_name)
                    ? $review->anonymous_name
                    : $this->generateAnonymousName());
        }

        DB::table('reviews')->where('id', $id)->update([
            'rating'         => $request->rating,
            'comment'        => $request->comment,
            'is_anonymous'   => $isAnonymous,
            'anonymous_name' => $anonymousName,
            'updated_at'     => now(),
        ]);

        // The rating may have changed — keep the spot's average in sync
        // (this was missing, so edits left a stale average).
        $this->refreshSpotRating($review->tourist_spot_id);

        return response()->json(['message' => 'Review updated.']);
    }

    // ── Soft-delete a review ──────────────────────────────────
    public function destroy($id)
    {
        $review = DB::table('reviews')
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->where('is_archived', false)
            ->first();

        if (!$review) return response()->json(['message' => 'Review not found.'], 404);

        DB::table('reviews')->where('id', $id)->update([
            'is_archived' => true,
            'updated_at'  => now(),
        ]);

        $this->refreshSpotRating($review->tourist_spot_id);

        return response()->json(['message' => 'Review deleted.']);
    }

    public function mine()
    {
        // reviews.* wildcard already includes is_anonymous/anonymous_name
        // — no extra column-listing needed. This is the tourist's own
        // private history, so it should always reflect what they actually
        // chose per review; no masking applied here.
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
            ->limit(200)
            ->get()
            // FIX: raw DB::table() results bypass Eloquent's $casts, so
            // is_anonymous (a tinyint) comes back as PHP int 0/1, which
            // JSON-encodes as the NUMBER 0 — and `{is_anonymous && <Text>}`
            // on the mobile side then renders that bare 0 as a stray text
            // node, crashing with "Text strings must be rendered within a
            // <Text> component". Cast to a real boolean here.
            ->map(function ($r) {
                $r->is_anonymous = (bool) $r->is_anonymous;
                return $r;
            });

        return response()->json(['data' => $reviews]);
    }

    // One aggregate query + one update; used after every create/edit/delete.
    private function refreshSpotRating(string $spotId): void
    {
        $avg = DB::table('reviews')
            ->where('tourist_spot_id', $spotId)
            ->where('is_archived', false)
            ->avg('rating');

        DB::table('tourist_attractions')
            ->where('id', $spotId)
            ->update(['average_rating' => round($avg ?? 0, 2)]);
    }

    // Generates a tourism-themed anonymous alias (e.g. "CoastalWanderer482")
    // — called once at review submission/edit time when the tourist opts
    // to post anonymously, then stored permanently on that row.
    private function generateAnonymousName(): string
    {
        $adjectives = [
            'Coastal', 'Hidden', 'Island', 'Tropical', 'Sunset', 'Roaming',
            'Wandering', 'Curious', 'Serene', 'Golden', 'Misty', 'Breezy',
        ];
        $nouns = [
            'Wanderer', 'Explorer', 'Voyager', 'Nomad', 'Trailblazer',
            'Tourist', 'Traveler', 'Islander', 'Backpacker', 'Drifter',
        ];

        return $adjectives[array_rand($adjectives)]
             . $nouns[array_rand($nouns)]
             . random_int(10, 999);
    }
}