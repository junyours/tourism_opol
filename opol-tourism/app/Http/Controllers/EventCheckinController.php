<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventCheckIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EventCheckinController extends Controller
{
    // How long a scanned page stays valid before requiring a fresh
    // scan — measured against the server-rendered session_started_at
    // timestamp, not the client's clock.
    private const SESSION_LIFETIME_SECONDS = 300; // 5 minutes

    private function buildUrl(?string $path): ?string
    {
        if (!$path) return null;
        if (str_starts_with($path, 'http')) return $path;
        return asset('storage/' . $path);
    }

    // Day-level window, not minute-level — a tourist scanning at 11:58pm
    // or 12:02am on the actual event day shouldn't get locked out over a
    // few minutes either side of the exact stored timestamp. Compares
    // calendar dates only: today must fall between start_date's date and
    // end_date's date, inclusive on both ends.
    private function isWithinEventWindow(Event $event): bool
    {
        $today = now()->startOfDay();
        return $today->gte($event->start_date->copy()->startOfDay())
            && $today->lte($event->end_date->copy()->startOfDay());
    }

    // Toggleable from the admin Events index page — during testing, the
    // same phone/browser needs to check in repeatedly without being
    // permanently locked out for the rest of the event. Defaults ON
    // (locked) so nothing changes for production unless someone
    // explicitly flips it off. No DB table needed — Cache::forever()
    // with no admin action taken yet just falls back to the default.
    private function isDeviceLockEnabled(): bool
    {
        return Cache::get('checkin_device_lock_enabled', true);
    }

    // ── GET /events/checkin/{event} ─────────────────────────
    public function show(Request $request, $id)
    {
        $event = Event::where('is_active', true)
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $event->poster_url = $this->buildUrl($event->poster_url);

        // Still shown either way — the view decides whether to render
        // the check-in form or a "not open yet" / "already ended"
        // message, using this flag plus the event's own dates.
        $checkinOpen = $this->isWithinEventWindow($event);

        // Persistent per-device lock — once this device successfully
        // checks in, it can NOT get back to the input form again on
        // this event, not by refreshing and not by rescanning either
        // (those are literally the same request to the server — there
        // is no way to tell them apart, so blocking one necessarily
        // blocks the other too). A different phone scanning the same
        // physical poster has never set this cookie, so it's
        // unaffected and sees the input form normally. Toggleable from
        // the admin Events index page — see isDeviceLockEnabled().
        $alreadyCheckedInDevice = $this->isDeviceLockEnabled()
            && $request->cookie('checkin_done_' . $event->id) === '1';

        // Server timestamp (not client-supplied) marking when this page
        // was actually loaded — the form's 5-minute session timer is
        // measured against this. Using the server's clock rather than
        // trusting whatever the browser reports means someone can't
        // just edit the page's JS/hidden field to fake an earlier time
        // and bypass the expiry.
        $sessionStartedAt = now()->timestamp;

        // A random one-time token, separate from the timestamp above —
        // this is what makes a session non-reusable after it's already
        // been submitted once. Without this, hitting the browser's Back
        // button after a successful check-in would restore the old form
        // (with its old, still-within-5-minutes timestamp) and let it
        // be submitted a second time. store() marks this exact token as
        // "redeemed" the moment it's used, so a resubmission of the
        // same page — even well within the time window — is rejected.
        $sessionToken = (string) Str::uuid();

        return view('events.checkin', compact(
            'event', 'checkinOpen', 'sessionStartedAt', 'sessionToken', 'alreadyCheckedInDevice'
        ) + ['deviceLockEnabled' => $this->isDeviceLockEnabled()]);
    }

    // ── POST /events/checkin/{event} ────────────────────────
    // Every person (the one scanning, plus any companions/guests they
    // add) is entered fresh on this same form — no login, no saved
    // companion lookup, matching the app's own companion field shape
    // (name/sex/origin) exactly.
    public function store(Request $request, $id)
    {
        $event = Event::where('is_active', true)
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->findOrFail($id);

        // Server-side backstop — the form itself isn't even rendered
        // outside the event's day(s), but this blocks a direct POST
        // (e.g. a stale tab left open from the event day, or someone
        // replaying the request) regardless of what the page showed.
        if (!$this->isWithinEventWindow($event)) {
            return redirect()
                ->route('events.checkin.show', $event->id)
                ->withErrors(['people' => 'Check-in is only open on the event day(s).']);
        }

        $validated = $request->validate([
            'session_started_at' => 'required|integer',
            'session_token'       => 'required|string',
            'people'             => 'required|array|min:1|max:10',
            'people.*.name'      => 'required|string|max:255',
            'people.*.sex'       => 'required|string|max:20',
            'people.*.origin'    => 'required|in:opol,misamis_oriental,other_province,foreign',
            // Which country, for people who picked "Foreign Country"
            'people.*.country'   => 'nullable|string|max:100',
        ]);

        // 5-minute session expiry — a page left open (scanned, then set
        // aside and reopened much later) shouldn't still be able to
        // submit as if nothing happened. Scanning the QR again simply
        // loads the page fresh with a brand-new session_started_at, so
        // this never blocks legitimate use — only a genuinely stale tab.
        $elapsed = now()->timestamp - (int) $validated['session_started_at'];
        if ($elapsed > self::SESSION_LIFETIME_SECONDS) {
            return redirect()
                ->route('events.checkin.show', $event->id)
                ->withErrors(['people' => 'Your check-in session expired. Please scan the QR code again.']);
        }

        // One-time redemption — separate from the time check above.
        // This catches the Back-button case: resubmitting a page that
        // already successfully checked in once, even if it's still well
        // within the 5-minute window, is rejected because THIS specific
        // token was already spent.
        $redeemedKey = 'checkin_redeemed_' . $validated['session_token'];
        if (Cache::has($redeemedKey)) {
            return redirect()
                ->route('events.checkin.show', $event->id)
                ->withErrors(['people' => 'This check-in was already submitted. Please scan the QR code again.']);
        }

        $now          = now();
        $submissionId = (string) Str::uuid();
        $visitType    = count($validated['people']) > 1 ? 'me_and_companions' : 'solo';

        // Per-person duplicate check — same name (trimmed, case-
        // insensitive) + same sex + same origin already checked in to
        // THIS event isn't recorded again; it's flagged instead so the
        // success screen can show them "Already checked in" rather than
        // silently creating a second identical row (or silently doing
        // nothing, which would look like the submission failed).
        $results = [];
        $hasCountry = Schema::hasColumn('event_check_ins', 'country');
        foreach ($validated['people'] as $person) {
            $name = trim($person['name']);
            $sex    = $person['sex'] ?? null;
            $origin = $person['origin'] ?? null;
            $country = ($origin === 'foreign' && !empty(trim((string) ($person['country'] ?? ''))))
                ? trim($person['country']) : null;

            $dupQuery = EventCheckIn::where('event_id', $event->id)
                ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($name)]);
            $sex    ? $dupQuery->where('sex', $sex)       : $dupQuery->whereNull('sex');
            $origin ? $dupQuery->where('origin', $origin) : $dupQuery->whereNull('origin');
            $isDuplicate = $dupQuery->exists();

            if ($isDuplicate) {
                $results[] = ['name' => $name, 'status' => 'duplicate'];
                continue;
            }

            EventCheckIn::create(array_filter([
                'event_id'      => $event->id,
                'name'          => $name,
                'sex'           => $sex,
                'origin'        => $origin,
                'country'       => $hasCountry ? $country : '__skip__',
                'visit_type'    => $visitType,
                'submission_id' => $submissionId,
                'checked_in_at' => $now,
            ], fn ($v) => $v !== '__skip__'));
            $results[] = ['name' => $name, 'status' => 'new'];
        }

        $newCount = collect($results)->where('status', 'new')->count();
        $dupCount = collect($results)->where('status', 'duplicate')->count();

        // Mark this exact token as spent — a resubmission of this same
        // page (e.g. via the browser's Back button) is rejected by the
        // Cache::has() check above, even if still within the 5-minute
        // window. TTL just needs to outlive that window comfortably.
        Cache::put($redeemedKey, true, now()->addMinutes(15));

        // Cookie lasts until the event's own end date — no reason for
        // it to outlive the event itself, and no reason for it to
        // expire mid-event either. Minimum floor of 60 minutes covers
        // the edge case of checking in right as the event is ending.
        $response = redirect()
            ->route('events.checkin.show', $event->id)
            ->with('checked_in', true)
            ->with('checkin_results', $results)
            ->with('checkin_new_count', $newCount)
            ->with('checkin_dup_count', $dupCount);

        if ($this->isDeviceLockEnabled()) {
            $minutesUntilEnd = max(60, (int) now()->diffInMinutes($event->end_date, false));
            $response->cookie('checkin_done_' . $event->id, '1', $minutesUntilEnd);
        }

        return $response;
    }
}