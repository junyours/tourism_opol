<?php

namespace App\Http\Controllers\Api;

use App\Events\CheckInRecorded;
use App\Http\Controllers\Controller;
use App\Models\Companion;
use App\Models\TouristAttraction;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SpotApiController extends Controller
{
    public function index(Request $request)
    {
        $query = TouristAttraction::where('status', 'approved')
            ->where('is_active', true)
            ->where('is_archived', false)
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

        $spots = $query->orderByDesc('average_rating')->orderBy('name')->paginate(max(1, min((int) ($request->per_page ?: 20), 100)));

        return response()->json([
            'data' => $spots->map(fn($s) => $this->format($s)),
            'meta' => [
                'current_page' => $spots->currentPage(),
                'last_page'    => $spots->lastPage(),
                'total'        => $spots->total(),
            ],
        ]);
    }

    public function show(Request $request, $id)
    {
        $spot = TouristAttraction::where('status', 'approved')
            ->whereNull('deleted_at')
            ->with(['category', 'barangay', 'amenities', 'activities'])
            ->findOrFail($id);

        $userId = auth('sanctum')->id();

        // Optional — when the mobile app is checking "has THIS SPECIFIC
        // visit been reviewed yet" (e.g. right after a check-in, or when
        // deciding whether to show "Write a Review" vs "Edit Review" for
        // a particular visit), it passes ?visit_id=... here. Without this,
        // has_reviewed/my_review only ever answered "has this tourist
        // EVER reviewed this spot at all" — which, now that multiple
        // separate reviews per spot are allowed (one per visit), meant
        // every visit after your very first review of a spot incorrectly
        // showed as "already reviewed", permanently routing to an Edit
        // flow instead of letting a new visit get its own new review.
        $visitIdParam = $request->query('visit_id');

        $hasVisited = $userId ? DB::table('visit_history')
            ->where('tourist_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->exists() : false;

        // Every one of THIS tourist's own visits to this spot, each
        // flagged with whether it already has a review — lets the mobile
        // app offer a "which visit would you like to review?" picker when
        // there are multiple unreviewed visits, instead of only ever being
        // able to review whichever single visit a notification happened
        // to link to (or being blocked entirely when navigating here
        // normally, with no visit_id in the URL at all).
        $myVisits = collect();
        if ($userId) {
            $reviewedVisitIds = DB::table('reviews')
                ->where('user_id', $userId)
                ->where('tourist_spot_id', $spot->id)
                ->where('is_archived', false)
                ->whereNotNull('visit_id')
                ->pluck('visit_id')
                ->all();

            $myVisits = DB::table('visit_history')
                ->where('tourist_id', $userId)
                ->where('tourist_spot_id', $spot->id)
                ->orderByDesc('visited_at')
                ->get(['id', 'visited_at'])
                ->map(fn($v) => [
                    'id'         => $v->id,
                    'visited_at' => $v->visited_at,
                    'reviewed'   => in_array($v->id, $reviewedVisitIds),
                ]);
        }

        $hasReviewed = $userId ? DB::table('reviews')
            ->where('user_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->where('is_archived', false)
            ->when($visitIdParam, fn($q) => $q->where('visit_id', $visitIdParam))
            ->exists() : false;

        // The tourist's own review — always shows their real choice
        // (is_anonymous/anonymous_name) back to THEM, since this is a
        // private "here's what you posted" view, not the public list.
        // Scoped to the specific visit when one is given; otherwise falls
        // back to their most recent review of this spot overall (kept for
        // any older screens that browse a spot generically, without a
        // specific visit in context).
        $myReview = $userId ? DB::table('reviews')
            ->where('user_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->where('is_archived', false)
            ->when($visitIdParam, fn($q) => $q->where('visit_id', $visitIdParam))
            ->select('id', 'user_id', 'rating', 'comment', 'created_at', 'is_anonymous', 'anonymous_name', 'visit_id')
            ->orderByDesc('created_at')
            ->first() : null;

        // FIX: DB::table() (raw query builder) bypasses Eloquent's $casts
        // entirely, so is_anonymous — a MySQL tinyint(1) — comes back as
        // the raw PHP integer 0 or 1, not a true boolean. JSON-encoding an
        // integer 0 produces the NUMBER 0 in the API response, not `false`.
        // On the mobile side, `{myReview.is_anonymous && <Text>...</Text>}`
        // then evaluates `0 && <Text>` to the literal number 0 (JS
        // short-circuit returns the left operand as-is, not coerced to
        // false) — and React throws "Text strings must be rendered within
        // a <Text> component" when it tries to render that bare 0 as a
        // child of a View. Casting here to a real boolean fixes it at the
        // source for every consumer of this response.
        if ($myReview) {
            $myReview->is_anonymous = (bool) $myReview->is_anonymous;
        }

        // Personal average — across ALL of this tourist's own reviews for
        // this spot (one per visit, so someone who's checked in and
        // reviewed 3 times sees their own average across all 3), distinct
        // from `spot.average_rating` which is the public average across
        // EVERY tourist's reviews. Always unscoped by visit_id (even when
        // browsing a specific visit's review) — this is meant to answer
        // "what's MY overall opinion of this spot", not "what did I think
        // of this one visit".
        $myReviewStats = $userId ? DB::table('reviews')
            ->where('user_id', $userId)
            ->where('tourist_spot_id', $spot->id)
            ->where('is_archived', false)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as review_count')
            ->first() : null;

        $myAverageRating = $myReviewStats && $myReviewStats->review_count > 0
            ? round((float) $myReviewStats->avg_rating, 2)
            : null;
        $myReviewCount = $myReviewStats->review_count ?? 0;

        // ── Public reviews list (page 1) ────────────────────────
        // Opt-in model: the tourist explicitly chose, at submission time,
        // whether to post as themselves or anonymously.
        //   - is_anonymous = true  → show ONLY the generated tourism-themed
        //     alias, and hide their real photo (showing a real photo next
        //     to a fake name isn't actually anonymous).
        //   - is_anonymous = false → show their real name/photo in full,
        //     since that's what they explicitly chose — no partial
        //     masking layered on top of an already-explicit choice.
        //
        // Real pagination (10 per page) instead of a flat cap — this
        // endpoint always returns page 1 for the initial spot load; the
        // dedicated reviews() method below fetches any other page on
        // demand, so a spot with many reviews isn't limited to a fixed
        // ceiling the way a flat ->limit(20) would be.
        $reviewsPaginated = DB::table('reviews')
            ->join('profiles', 'reviews.user_id', '=', 'profiles.id')
            ->where('reviews.tourist_spot_id', $spot->id)
            ->where('reviews.is_archived', false)
            ->where('reviews.is_visible', true)
            ->select('reviews.*', 'profiles.full_name as user_name', 'profiles.avatar_url')
            ->orderByDesc('reviews.created_at')
            ->paginate(10, ['*'], 'page', 1);

        $reviews = collect($reviewsPaginated->items())->map(fn($r) => $this->formatReviewRow($r));

        $nearby = TouristAttraction::where('status', 'approved')
            ->whereNull('deleted_at')
            ->where('barangay_id', $spot->barangay_id)
            ->where('id', '!=', $spot->id)
            ->with(['category', 'barangay'])
            ->limit(3)
            ->get()
            ->map(fn($s) => $this->format($s));

        return response()->json([
            'spot'               => $this->format($spot, true),
            'reviews'            => $reviews,
            'reviews_meta'       => [
                'current_page' => $reviewsPaginated->currentPage(),
                'last_page'    => $reviewsPaginated->lastPage(),
                'total'        => $reviewsPaginated->total(),
            ],
            'nearby'             => $nearby,
            'has_visited'        => $hasVisited,
            'has_reviewed'       => $hasReviewed,
            'my_review'          => $myReview,
            'my_average_rating'  => $myAverageRating,
            'my_review_count'    => $myReviewCount,
            'my_visits'          => $myVisits,
        ]);
    }

    // ── GET /spots/{id}/reviews?page=N ────────────────────────
    // Fetches any page of a spot's public reviews on demand — used by the
    // numbered pagination UI when the tourist taps a page other than the
    // first (page 1 already comes bundled with show() above, so this
    // endpoint is only actually called for page 2 onward).
    public function reviews(Request $request, $id)
    {
        $spot = TouristAttraction::where('status', 'approved')
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $page = max(1, (int) $request->query('page', 1));

        $reviewsPaginated = DB::table('reviews')
            ->join('profiles', 'reviews.user_id', '=', 'profiles.id')
            ->where('reviews.tourist_spot_id', $spot->id)
            ->where('reviews.is_archived', false)
            ->where('reviews.is_visible', true)
            ->select('reviews.*', 'profiles.full_name as user_name', 'profiles.avatar_url')
            ->orderByDesc('reviews.created_at')
            ->paginate(10, ['*'], 'page', $page);

        $reviews = collect($reviewsPaginated->items())->map(fn($r) => $this->formatReviewRow($r));

        return response()->json([
            'data' => $reviews,
            'meta' => [
                'current_page' => $reviewsPaginated->currentPage(),
                'last_page'    => $reviewsPaginated->lastPage(),
                'total'        => $reviewsPaginated->total(),
            ],
        ]);
    }

    // Applies the opt-in anonymity display rule to a single raw review
    // row — shared by show() (page 1) and reviews() (any other page) so
    // both stay in sync automatically if this logic ever changes.
    private function formatReviewRow($r)
    {
        // Raw DB::table() queries bypass Eloquent's $casts, so is_anonymous
        // (a tinyint) comes back as a raw int — cast to a real bool before
        // this value ever reaches the JSON response.
        $r->is_anonymous = (bool) $r->is_anonymous;
        if ($r->is_anonymous) {
            $r->user_name  = $r->anonymous_name ?? 'Anonymous Traveler';
            $r->avatar_url = null;
        }
        return $r;
    }

    // ── POST /spots/{id}/checkin ───────────────────────────────
    // Accepts companions as a flat list, each entry being either:
    //   1. { companion_id } → a saved individual companion, looked up by
    //      id (name/sex/origin come from the companions table).
    //   2. { name, sex, origin } → a fresh ad-hoc companion typed in this
    //      visit; gets upserted into the companions table afterward so
    //      it's available as "recent" next time.
    //
    // NOTE: group_ids is intentionally no longer accepted. The mobile app
    // always resolves a group selection down to its individual member ids
    // BEFORE calling this endpoint (applying any per-visit exclusions the
    // tourist made), so the backend never needs to know about groups at
    // check-in time — it only ever sees the final, explicit list of
    // people actually being checked in.
    //
    // All entries are deduped by name (case-insensitive) before insertion,
    // so accidentally duplicated selections only check someone in once.
    //
    // Response includes 'companion_ids' — the ids of EVERY companion that
    // was part of this check-in request, whether they got a brand new
    // visit_history row OR were already checked in today (and thus only
    // received an 'already_visited' receipt entry, no new row). This
    // matters because "Save as group" on the mobile app relies on
    // companion_ids reflecting everyone the tourist actually selected for
    // this visit — not just the subset who happened to be new — otherwise
    // an already-visited group member would be silently dropped from the
    // newly-saved group.
    public function checkIn(Request $request, $id)
    {
        $request->validate([
            'latitude'                    => 'nullable|numeric',
            'longitude'                   => 'nullable|numeric',
            'visit_type'                  => 'nullable|in:solo,me_and_companions,others_only',
            'companions'                  => 'nullable|array|max:10',
            'companions.*.companion_id'   => 'nullable|uuid|exists:companions,id',
            'companions.*.name'           => 'required_without:companions.*.companion_id|string',
            'companions.*.sex'            => 'required_without:companions.*.companion_id|string',
            'companions.*.origin'         => 'required_without:companions.*.companion_id|string',
            'companions.*.country'        => 'nullable|string|max:100',
        ]);

        $spot = TouristAttraction::where('status', 'approved')
            ->whereNull('deleted_at')
            ->where('qr_code_data', $id)
            ->with('barangay')
            ->firstOrFail();

        $userId    = auth()->id();
        $tourist   = auth()->user();
        $visitType = $request->visit_type ?? 'solo';
        $now       = now();

        // ── Resolve the final companions list ──────────────────
        // Merge saved-by-id and ad-hoc entries, deduped by name
        // (case-insensitive) so accidental duplicate selections only
        // check the same person in once.
        $resolved = collect();

        // `country` columns only exist after the country migration has run;
        // until then check-in keeps working exactly as before.
        $visitHasCountry     = Schema::hasColumn('visit_history', 'country');
        $companionHasCountry = Schema::hasColumn('companions', 'country');
        // A country only makes sense for foreign visitors.
        $countryFor = fn ($origin, $country) =>
            ($origin === 'foreign' && is_string($country) && trim($country) !== '') ? trim($country) : null;

        foreach ($request->input('companions', []) as $c) {
            if (!empty($c['companion_id'])) {
                $saved = Companion::where('id', $c['companion_id'])
                    ->where('tourist_id', $userId)
                    ->where('type', 'person')
                    ->first();
                if ($saved) {
                    $resolved->push([
                        'name'         => $saved->name,
                        'sex'          => $saved->sex,
                        'origin'       => $saved->origin,
                        'country'      => $countryFor($saved->origin, $companionHasCountry ? ($saved->country ?? null) : null),
                        'companion_id' => $saved->id,
                    ]);
                }
            } else {
                $resolved->push([
                    'name'         => $c['name'],
                    'sex'          => $c['sex'],
                    'origin'       => $c['origin'],
                    'country'      => $countryFor($c['origin'], $c['country'] ?? null),
                    'companion_id' => null, // ad-hoc — will be saved below
                ]);
            }
        }

        $companions = $resolved
            ->unique(fn ($c) => mb_strtolower(trim($c['name'])))
            ->values()
            ->all();

        $totalPeople = 0;
        $receipt     = [];
        $broadcastCompanions  = []; // companions actually checked in, for the single broadcast
        $resolvedCompanionIds = []; // ids of every companion actually persisted this visit

        // ── Main tourist ──────────────────────────────────────
        $mainCheckedIn = false;
        // Captures the id of THIS tourist's own visit_history row for
        // today at this spot — whether freshly created just now, or
        // already existing from an earlier check-in today. Returned in
        // the response so the mobile app can tie a review specifically
        // to this visit (letting them review the same spot again after a
        // separate, later visit — matching how guide ratings are tied to
        // a specific booking rather than the guide overall).
        $myVisitId = null;

        if ($visitType !== 'others_only') {
            $existingVisit = DB::table('visit_history')
                ->where('tourist_id', $userId)
                ->where('tourist_spot_id', $spot->id)
                ->whereDate('visited_at', today())
                ->first();

            if ($existingVisit) {
                $myVisitId = $existingVisit->id;
                $receipt[] = [
                    'name'   => $tourist->full_name ?? 'You',
                    'status' => 'already_visited',
                ];
            } else {
                $myVisitId = (string) Str::uuid();
                DB::table('visit_history')->insert(array_filter([
                    'id'              => $myVisitId,
                    'tourist_id'      => $userId,
                    'tourist_spot_id' => $spot->id,
                    'visited_at'      => $now,
                    'latitude'        => $request->latitude,
                    'longitude'       => $request->longitude,
                    'check_in_method' => 'qr_scan',
                    'sex'             => $tourist->sex ?? null,
                    'origin'          => $tourist->origin ?? null,
                    // Snapshot of the tourist's country at the time of this visit
                    'country'         => $visitHasCountry ? $countryFor($tourist->origin ?? null, $tourist->country ?? null) : '__skip__',
                    'companion_name'  => null,
                    'scanned_by'      => null,
                    'is_scanner'      => true,
                    'visit_type'      => $visitType,
                    'created_at'      => $now,
                ], fn ($v) => $v !== '__skip__'));
                $totalPeople++;
                $mainCheckedIn = true;
                $receipt[] = [
                    'name'   => $tourist->full_name ?? 'You',
                    'status' => 'checked_in',
                ];
            }
        }

        // ── Companions ────────────────────────────────────────
        foreach ($companions as $companion) {
            $companionAlreadyToday = DB::table('visit_history')
                ->where('tourist_spot_id', $spot->id)
                ->where('companion_name', $companion['name'])
                ->whereDate('visited_at', today())
                ->exists();

            if ($companionAlreadyToday) {
                $receipt[] = [
                    'name'   => $companion['name'],
                    'status' => 'already_visited',
                ];

                if (!empty($companion['companion_id'])) {
                    $resolvedCompanionIds[] = $companion['companion_id'];
                } else {
                    $existing = Companion::where('tourist_id', $userId)
                        ->where('type', 'person')
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($companion['name']))])
                        ->first();
                    if ($existing) {
                        $resolvedCompanionIds[] = $existing->id;
                    }
                }

                continue;
            }

            DB::table('visit_history')->insert(array_filter([
                'id'              => Str::uuid(),
                'tourist_id'      => null,
                'tourist_spot_id' => $spot->id,
                'visited_at'      => $now,
                'latitude'        => $request->latitude,
                'longitude'       => $request->longitude,
                'check_in_method' => 'qr_scan',
                'sex'             => $companion['sex'] ?? null,
                'origin'          => $companion['origin'] ?? null,
                'country'         => $visitHasCountry ? ($companion['country'] ?? null) : '__skip__',
                'companion_name'  => $companion['name'],
                'scanned_by'      => $userId,
                'is_scanner'      => false,
                'visit_type'      => $visitType,
                'created_at'      => $now,
            ], fn ($v) => $v !== '__skip__'));
            $totalPeople++;
            $receipt[] = [
                'name'   => $companion['name'],
                'status' => 'checked_in',
            ];

            $broadcastCompanions[] = [
                'companion_name' => $companion['name'],
                'sex'            => $companion['sex']    ?? null,
                'origin'         => $companion['origin'] ?? null,
            ];

            // ── Persist for next time ──────────────────────────
            // Saved companion → just bump last_used_at.
            // Ad-hoc companion → upsert into companions table (matched by
            // case-insensitive name, so retyping the same name doesn't
            // create a duplicate row), so it shows up as "recent" on the
            // tourist's next scan without any extra save step.
            if (!empty($companion['companion_id'])) {
                Companion::where('id', $companion['companion_id'])
                    ->update(['last_used_at' => $now]);
                $resolvedCompanionIds[] = $companion['companion_id'];
            } else {
                $existing = Companion::where('tourist_id', $userId)
                    ->where('type', 'person')
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($companion['name']))])
                    ->first();

                $savedCompanionId = null;
                if ($existing) {
                    $existing->update([
                        'sex'          => $companion['sex'] ?? $existing->sex,
                        'origin'       => $companion['origin'] ?? $existing->origin,
                        'last_used_at' => $now,
                    ]);
                    $resolvedCompanionIds[] = $existing->id;
                    $savedCompanionId = $existing->id;
                } else {
                    $newCompanion = Companion::create([
                        'tourist_id'   => $userId,
                        'type'         => 'person',
                        'name'         => $companion['name'],
                        'sex'          => $companion['sex'] ?? null,
                        'origin'       => $companion['origin'] ?? null,
                        'last_used_at' => $now,
                    ]);
                    $resolvedCompanionIds[] = $newCompanion->id;
                    $savedCompanionId = $newCompanion->id;
                }

                // Remember the companion's country too (written directly so it
                // works whether or not the Companion model lists it as fillable).
                if ($companionHasCountry && $savedCompanionId) {
                    DB::table('companions')->where('id', $savedCompanionId)
                        ->update(['country' => $companion['country'] ?? null]);
                }
            }
        }

        // ── Single broadcast for the whole check-in transaction ─
        // Wrapped in try/catch: the check-in itself (the database writes
        // above) is already done and must not be lost just because the
        // REAL-TIME notification couldn't be delivered. Without this, a
        // broadcasting failure (Reverb not running, or the host blocking
        // long-lived background services — common on shared/student
        // hosting) throws an uncaught exception here, which fails the
        // WHOLE request with a 500 — even though the visit, companions,
        // and visit count were already saved. The tourist would then see
        // "Server error" on a check-in that, in fact, went through.
        if ($mainCheckedIn || !empty($broadcastCompanions)) {
            $broadcastName = $mainCheckedIn
                ? ($tourist->full_name ?? 'Anonymous')
                : (($tourist->full_name ?? 'Scanner') . ' (scanner)');

            try {
                broadcast(new CheckInRecorded(
                    touristName: $broadcastName,
                    spotName:    $spot->name,
                    spotId:      (string) $spot->id,
                    barangay:    $spot->barangay?->name,
                    barangayId:  (string) $spot->barangay_id,
                    origin:      $mainCheckedIn ? ($tourist->origin ?? null) : null,
                    visitedAt:   $now->toIso8601String(),
                    sex:         $mainCheckedIn ? ($tourist->sex ?? null) : null,
                    visitType:   $visitType,
                    totalPeople: $totalPeople,
                    companions:  $broadcastCompanions,
                ))->toOthers();
            } catch (\Throwable $e) {
                // Log it so a broken Reverb setup is still visible to fix,
                // but never let it take down a check-in that already succeeded.
                \Illuminate\Support\Facades\Log::warning(
                    'CheckInRecorded broadcast failed (check-in itself still succeeded): ' . $e->getMessage()
                );
            }
        }

        // ── Increment visits ──────────────────────────────────
        if ($totalPeople > 0) {
            DB::table('tourist_attractions')
                ->where('id', $spot->id)
                ->increment('total_visits', $totalPeople);
        }

        // ── Notification ──────────────────────────────────────
        $newCount = collect($receipt)->where('status', 'checked_in')->count();
        $dupCount = collect($receipt)->where('status', 'already_visited')->count();

        $notifParts = [];
        if ($newCount > 0) $notifParts[] = "{$newCount} person(s) checked in";
        if ($dupCount > 0) $notifParts[] = "{$dupCount} already visited today";

        DB::table('notifications')->insert([
            'id'           => Str::uuid(),
            'user_id'      => $userId,
            'title'        => "✅ Check-in at {$spot->name}",
            'message'      => implode(', ', $notifParts) . " at {$spot->name}.",
            'type'         => 'checkin',
            'related_type' => 'tourist_attraction',
            'related_id'   => $spot->id,
            // Carries the SPECIFIC visit this notification is about, so
            // tapping "Review this spot" from it can deep-link straight
            // into reviewing that exact visit — previously only the spot
            // id was available, leaving no visit for the review form to
            // attach to, which caused a "visit id field is required" error.
            // Null when the main tourist wasn't checked in themselves
            // (e.g. an "others_only" visit) — reviewing then isn't
            // applicable to them personally anyway.
            'visit_id'     => $myVisitId,
            'is_read'      => false,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return response()->json([
            'success'       => true,
            'message'       => 'Check-in processed at ' . $spot->name . '!',
            'spot'          => $this->format($spot),
            'spot_id'       => $spot->id,
            'visit_id'      => $myVisitId,
            'visit_type'    => $visitType,
            'total_people'  => $totalPeople,
            'receipt'       => $receipt,
            'companion_ids' => array_values(array_unique($resolvedCompanionIds)),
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