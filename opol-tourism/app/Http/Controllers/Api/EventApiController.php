<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\EventNotificationMail;
use App\Models\Event;
use App\Models\EventCheckIn;
use App\Models\EventNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class EventApiController extends Controller
{
    private function buildUrl(?string $path): ?string
    {
        if (!$path) return null;
        if (str_starts_with($path, 'http')) return $path;
        return request()->getSchemeAndHttpHost() . '/storage/' . $path;
    }

    // The underlying raw status value ('upcoming'/'ongoing'/'past'/
    // 'cancelled') stays exactly as-is everywhere else — scope
    // filtering, is_past checks, etc. all still compare against 'past'.
    // This ONLY maps the human-readable label shown to a tourist —
    // "Past" reads oddly for a finished ACTIVITY (e.g. a tree-planting
    // drive), so it displays as "Ended" instead, which fits both an
    // Event and an Activity equally well.
    private function statusLabel(string $status): string
    {
        return match ($status) {
            'past' => 'Ended',
            default => ucfirst($status),
        };
    }

    // ── GET /events ──────────────────────────────────────────
    // No 'scope' param (Home screen's usage): soonest non-past events
    // first — exactly what the Home banner needs (upcoming[0] is the
    // featured card, [1]/[2] are the mini list).
    // ?scope=upcoming: same as default, explicit.
    // ?scope=past: most recently finished first — for the "See All"
    // screen's Past section.
    public function index(Request $request)
    {
        $scope = $request->query('scope', 'upcoming');
        $now   = now();

        $query = Event::where('is_active', true)
            ->where('is_archived', false)
            ->whereNull('deleted_at');

        // Optional — lets the app filter to just Events or just
        // Activities (e.g. a segmented control on the "See All" screen).
        // Omitted entirely = both types together, same as today.
        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        if ($scope === 'past') {
            $query->where('end_date', '<', $now)->where('status', '!=', 'cancelled')->orderByDesc('end_date');
        } elseif ($scope === 'cancelled') {
            // Date-independent on purpose — a cancelled event with a
            // future date used to become invisible everywhere (excluded
            // from "upcoming" by the status check, excluded from "past"
            // since its date hadn't arrived yet). This scope always
            // finds it regardless of dates, for its own dedicated tab.
            $query->where('status', 'cancelled')->orderByDesc('start_date');
        } else {
            $query->where('end_date', '>=', $now)
                  ->where('status', '!=', 'cancelled')
                  ->orderBy('start_date', 'asc');
        }

        $perPage = min((int) $request->query('per_page', 20), 50);
        $events  = $query->paginate($perPage);

        return response()->json([
            'data' => collect($events->items())->map(fn($e) => $this->format($e)),
            'meta' => [
                'current_page' => $events->currentPage(),
                'last_page'    => $events->lastPage(),
                'total'        => $events->total(),
            ],
        ]);
    }

    // ── GET /events/{id} ─────────────────────────────────────
    public function show($id)
    {
        $event = Event::where('is_active', true)
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->findOrFail($id);

        return response()->json($this->format($event, true));
    }

    // ── GET /events/notified-ids (auth:sanctum) ───────────────
    // Separate from the public index/show above on purpose: those two
    // stay fully open to logged-out browsing, so they can't sit behind
    // 'auth:sanctum' (which would 401 every guest). This one endpoint
    // IS behind auth, and just returns which event ids the logged-in
    // tourist is subscribed to — the app fetches this once and merges
    // it locally when rendering the list/detail, instead of needing
    // per-request optional auth on the public routes.
    public function notifiedIds(Request $request)
    {
        $ids = EventNotification::where('tourist_id', $request->user()->id)->pluck('event_id');
        return response()->json(['event_ids' => $ids]);
    }

    // ── POST /events/{id}/notify ──────────────────────────────
    // Toggles the logged-in tourist's subscription. Sends the
    // confirmation email on subscribe; unsubscribing sends nothing.
    // Requires auth — routed behind the 'auth:sanctum' middleware.
    public function toggleNotify(Request $request, $id)
    {
        $event = Event::where('is_active', true)
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'You must be logged in to get notified.'], 401);
        }

        $existing = EventNotification::where('event_id', $event->id)
            ->where('tourist_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
            return response()->json(['subscribed' => false]);
        }

        EventNotification::create([
            'event_id'   => $event->id,
            'tourist_id' => $user->id,
        ]);

        if ($user->email) {
            Mail::to($user->email)->queue(new EventNotificationMail(
                event:       $event,
                touristName: $user->full_name ?? 'Traveler',
                type:        'subscribed',
            ));
        }

        return response()->json(['subscribed' => true]);
    }

    private function format(Event $e, bool $full = false): array
    {
        $base = [
            'id'          => $e->id,
            'name'        => $e->name,
            'type'        => $e->type,        // 'event' | 'activity' — for filtering/logic
            'type_label'  => $e->type_label,  // 'Event' | 'Activity' — for display
            'slug'        => $e->slug,
            'start_date'  => $e->start_date,
            'end_date'    => $e->end_date,
            'location'    => $e->location,
            'poster_url'  => $this->buildUrl($e->poster_url),
            'status'      => $this->statusLabel($e->computed_status),
            'is_past'     => $e->is_past,
            'cancellation_note' => $e->cancellation_note,
            // Full text on the detail screen; a short ~140-character preview in
            // lists (the list cards show a 2-line description under the photo).
            'description' => $full
                ? $e->description
                : Str::limit(trim(strip_tags((string) $e->description)), 140),
        ];

        if ($full) {
            $base += [
                'venue'                  => $e->venue,
                'images'                 => collect($e->images ?? [])->map(fn($i) => $this->buildUrl($i))->filter()->values(),
                'contact_person'         => $e->contact_person,
                'contact_phone'          => $e->contact_phone,
                'contact_email'          => $e->contact_email,
                'max_attendees'          => $e->max_attendees,
                'registration_required'  => $e->registration_required,
                // Meaningful mainly once the event has finished, but
                // returned always — cheap to compute, and lets the app
                // decide when to actually show it rather than the
                // backend guessing.
                'total_check_ins'        => EventCheckIn::where('event_id', $e->id)->count(),
            ];
        }
    
        return $base;
    }
}