<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Companion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CompanionController extends Controller
{
    private function hasCountryColumn(): bool
    {
        // Asked several times per request; the answer only changes when a
        // migration runs, so it is remembered for an hour instead of hitting
        // the database's schema tables every time.
        return Cache::remember('schema:companions.country', 3600, fn () => Schema::hasColumn('companions', 'country'));
    }

    // Country is only kept for foreign companions; anyone else is null.
    private function countryFor(?string $origin, $country): ?string
    {
        return ($origin === 'foreign' && is_string($country) && trim($country) !== '')
            ? trim($country) : null;
    }

    // ── GET /companions ───────────────────────────────────────
    // Returns:
    //  - 'persons'     → "Recent Companions" — only saved companions who
    //                     have actually been part of a completed check-in
    //                     at least once (matched against visit_history).
    //  - 'all_persons' → EVERY saved companion regardless of check-in
    //                     history — used for group membership editing,
    //                     since a group can (and often does) contain
    //                     companions who haven't been checked in yet
    //                     (e.g. added directly via "+ Add New Companion"
    //                     inside the group modal).
    //  - 'groups'      → saved groups, with members always fully resolved
    //                     from the unfiltered set.
    public function index(Request $request)
    {
        $touristId = Auth::id();

        $all = Companion::forTourist($touristId)->recent()->get();

        $allPersons = $all->where('type', 'person')->values();
        $groups     = $all->where('type', 'group')->values();

        // Names (lowercased, trimmed) this tourist has actually checked
        // companions in under, at least once.
        $checkedInNames = DB::table('visit_history')
            ->where('scanned_by', $touristId)
            ->whereNotNull('companion_name')
            ->distinct()
            ->pluck('companion_name')
            ->map(fn ($n) => mb_strtolower(trim($n)))
            ->unique();

        $recentPersons = $allPersons->filter(
            fn ($p) => $checkedInNames->contains(mb_strtolower(trim($p->name)))
        )->values();

        // Batch-resolve every group's members in one query instead of
        // calling ->members() per group (which would N+1). Always uses the
        // full (unfiltered) person set so group membership resolves
        // correctly even for members who haven't checked in yet.
        $allMemberIds = $groups->flatMap(fn ($g) => $g->member_ids ?? [])->unique()->values();
        $membersById  = Companion::whereIn('id', $allMemberIds)->get()->keyBy('id');

        $groupsFormatted = $groups->map(function ($g) use ($membersById) {
            $members = collect($g->member_ids ?? [])
                ->map(fn ($id) => $membersById->get($id))
                ->filter() // drop any ids that no longer resolve (deleted person)
                ->values();

            return [
                'id'           => $g->id,
                'type'         => 'group',
                'name'         => $g->name,
                'member_ids'   => $g->member_ids,
                'members'      => $members->map(fn ($m) => [
                    'id'     => $m->id,
                    'name'   => $m->name,
                    'sex'    => $m->sex,
                    'origin' => $m->origin,
                    'country' => $m->country ?? null,
                ]),
                'last_used_at' => $g->last_used_at,
            ];
        });

        $formatPerson = fn ($p) => [
            'id'           => $p->id,
            'type'         => 'person',
            'name'         => $p->name,
            'sex'          => $p->sex,
            'origin'       => $p->origin,
            'country'      => $p->country ?? null,
            'last_used_at' => $p->last_used_at,
        ];

        return response()->json([
            'persons'     => $recentPersons->map($formatPerson)->values(),
            'all_persons' => $allPersons->map($formatPerson)->values(),
            'groups'      => $groupsFormatted,
        ]);
    }

    // ── POST /companions ──────────────────────────────────────
    // Creates either an individual companion (type=person) or a named
    // group referencing existing saved companions (type=group).
    //
    // For type=person: dedupes by case-insensitive name for this tourist —
    // if a saved companion with that name already exists, their sex/origin
    // are updated instead of creating a duplicate row. This mirrors the
    // exact upsert behavior already used at check-in time, and prevents
    // duplicate "recent companion" entries when the same name is added
    // again via the group modal's "+ Add New Companion".
    public function store(Request $request)
    {
        $touristId = Auth::id();

        $validated = $request->validate([
            'type'   => 'required|in:person,group',
            'name'   => 'required|string|max:255',
            'sex'    => 'required_if:type,person|nullable|string',
            'origin' => 'required_if:type,person|nullable|string',
            'country' => 'nullable|string|max:100',
            'member_ids'   => 'required_if:type,group|array|min:1',
            'member_ids.*' => [
                'uuid',
                Rule::exists('companions', 'id')->where(fn ($q) =>
                    $q->where('tourist_id', $touristId)->where('type', 'person')
                ),
            ],
        ]);

        if ($validated['type'] === 'person') {
            $existing = Companion::where('tourist_id', $touristId)
                ->where('type', 'person')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($validated['name']))])
                ->first();

            if ($existing) {
                $newOrigin = $validated['origin'] ?? $existing->origin;
                $existing->update(array_filter([
                    'sex'          => $validated['sex'] ?? $existing->sex,
                    'origin'       => $newOrigin,
                    'country'      => $this->hasCountryColumn()
                        ? $this->countryFor($newOrigin, $validated['country'] ?? null)
                        : '__skip__',
                    'last_used_at' => now(),
                ], fn ($v) => $v !== '__skip__'));
                return response()->json(['data' => $existing->fresh()], 200);
            }
        }

        $isPerson = $validated['type'] === 'person';
        $companion = Companion::create(array_filter([
            'tourist_id'   => $touristId,
            'type'         => $validated['type'],
            'name'         => $validated['name'],
            'sex'          => $isPerson ? ($validated['sex'] ?? null) : null,
            'origin'       => $isPerson ? ($validated['origin'] ?? null) : null,
            'country'      => $this->hasCountryColumn()
                ? ($isPerson ? $this->countryFor($validated['origin'] ?? null, $validated['country'] ?? null) : null)
                : '__skip__',
            'member_ids'   => $validated['type'] === 'group' ? $validated['member_ids'] : null,
            'last_used_at' => now(),
        ], fn ($v) => $v !== '__skip__'));

        return response()->json(['data' => $companion], 201);
    }

    // ── PUT /companions/{id} ───────────────────────────────────
    // Edits a person's name/sex/origin, or a group's name/membership.
    // The 'type' of an existing row can never be changed here.
    public function update(Request $request, $id)
    {
        $touristId = Auth::id();
        $companion = Companion::forTourist($touristId)->findOrFail($id);

        if ($companion->type === 'person') {
            $validated = $request->validate([
                'name'   => 'required|string|max:255',
                'sex'    => 'required|string',
                'origin' => 'required|string',
                'country' => 'nullable|string|max:100',
            ]);
            if ($this->hasCountryColumn()) {
                $validated['country'] = $this->countryFor($validated['origin'], $validated['country'] ?? null);
            } else {
                unset($validated['country']);
            }
            $companion->update($validated);
        } else {
            $validated = $request->validate([
                'name'         => 'required|string|max:255',
                'member_ids'   => 'required|array|min:1',
                'member_ids.*' => [
                    'uuid',
                    Rule::exists('companions', 'id')->where(fn ($q) =>
                        $q->where('tourist_id', $touristId)->where('type', 'person')
                    ),
                ],
            ]);
            $companion->update($validated);
        }

        return response()->json(['data' => $companion->fresh()]);
    }

    // ── DELETE /companions/{id} ────────────────────────────────
    // Deleting a person: removes them, and strips their id out of any
    // of this tourist's groups that reference them (so groups don't end
    // up pointing at a ghost id).
    // Deleting a group: only removes the group wrapper — the individual
    // companions inside it are untouched and remain saved.
    public function destroy($id)
    {
        $touristId = Auth::id();
        $companion = Companion::forTourist($touristId)->findOrFail($id);

        if ($companion->type === 'person') {
            Companion::forTourist($touristId)
                ->where('type', 'group')
                ->get()
                ->each(function ($group) use ($companion) {
                    $ids = collect($group->member_ids ?? [])
                        ->reject(fn ($mid) => $mid === $companion->id)
                        ->values()
                        ->all();

                    if ($ids !== ($group->member_ids ?? [])) {
                        $group->update(['member_ids' => $ids]);
                    }
                });
        }

        $companion->delete();

        return response()->json(['success' => true]);
    }
}