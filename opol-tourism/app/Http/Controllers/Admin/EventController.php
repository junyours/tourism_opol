<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventCheckIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class EventController extends Controller
{
    private static ?bool $hasCountryCol = null;

    private function hasCountryColumn(): bool
    {
        return self::$hasCountryCol ??= \Illuminate\Support\Facades\Cache::rememberForever(
            'schema:event_check_ins.country',
            fn () => Schema::hasColumn('event_check_ins', 'country')
        );
    }

    private function imageManager(): ImageManager
    {
        static $m = null;
        return $m ??= new ImageManager(new Driver());
    }

    private function getImageUrl($path)
    {
        if (!$path) return null;
        if (filter_var($path, FILTER_VALIDATE_URL)) return $path;
        return asset('storage/' . ltrim($path, '/'));
    }

    private function toStoragePath(?string $url): ?string
    {
        if (!$url) return null;
        if (!str_starts_with($url, 'http')) return ltrim($url, '/');
        $storageUrl = rtrim(asset('storage'), '/') . '/';
        if (str_starts_with($url, $storageUrl)) {
            return substr($url, strlen($storageUrl));
        }
        return ltrim(parse_url($url, PHP_URL_PATH), '/storage/');
    }

    // ── Index — list with filters ──────────────────────────────
    public function index(Request $request)
    {
        $query = Event::where('is_archived', false);

        if ($request->filled('search')) {
            $query->where(fn($q) => $q->where('name', 'like', "%{$request->search}%")
                                        ->orWhere('location', 'like', "%{$request->search}%"));
        }

        // Distinguishes a celebration ('event' — fiesta, crowning night)
        // from a community activity ('activity' — tree planting, cleanup
        // drive). Independent of the status filter below — either can be
        // applied alone or together.
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // Status filter operates on the COMPUTED status (date-derived),
        // not the raw column — so "Ongoing" always means "happening
        // right now" regardless of whether anyone remembered to update
        // a status field.
        if ($request->filled('status')) {
            $now = now();
            match ($request->status) {
                'upcoming'  => $query->where('start_date', '>', $now)->where('status', '!=', 'cancelled'),
                'ongoing'   => $query->where('start_date', '<=', $now)->where('end_date', '>=', $now)->where('status', '!=', 'cancelled'),
                'past'      => $query->where('end_date', '<', $now),
                'cancelled' => $query->where('status', 'cancelled'),
                default     => null,
            };
        }

        $events = $query->withCount('checkIns')->orderBy('start_date', 'desc')->paginate(10)->withQueryString();

        foreach ($events as $event) {
            $event->poster_url = $this->getImageUrl($event->poster_url);
            if ($event->images) {
                $event->images = collect($event->images)->map(fn($i) => $this->getImageUrl($i))->toArray();
            }
        }

        // Powers the Archived modal on this same page — kept simple
        // (no separate pagination) since archived events are rarely a
        // huge list; the standalone archived() page/route below still
        // exists as a fallback but the UI no longer links to it.
        // Only the columns the Archived modal shows (skips the big QR data URI).
        $archivedEvents = Event::where('is_archived', true)
            ->orderBy('updated_at', 'desc')
            ->limit(50)
            ->get(['id', 'name', 'poster_url', 'start_date', 'updated_at']);
        foreach ($archivedEvents as $archivedEvent) {
            $archivedEvent->poster_url = $this->getImageUrl($archivedEvent->poster_url);
        }

        // 7 separate COUNT queries -> 1 query (same definitions as before).
        $n = now();
        $row = Event::selectRaw(
            "SUM(is_archived = 0) as total,
             SUM(is_archived = 0 AND start_date > ? AND status != 'cancelled') as upcoming,
             SUM(is_archived = 0 AND start_date <= ? AND end_date >= ? AND status != 'cancelled') as ongoing,
             SUM(is_archived = 0 AND end_date < ?) as past,
             SUM(is_archived = 1) as archived,
             SUM(is_archived = 0 AND type = 'event') as events,
             SUM(is_archived = 0 AND type = 'activity') as activities",
            [$n, $n, $n, $n]
        )->first();
        $stats = [
            'total'      => (int) $row->total,
            'upcoming'   => (int) $row->upcoming,
            'ongoing'    => (int) $row->ongoing,
            'past'       => (int) $row->past,
            'archived'   => (int) $row->archived,
            'events'     => (int) $row->events,
            'activities' => (int) $row->activities,
        ];

        // Top 3 cards — highest attendance across all non-archived
        // events (naturally biased toward past/ongoing ones, since
        // upcoming events haven't had any check-ins yet).
        $topEvents = Event::where('is_archived', false)
            ->select(['id', 'name', 'poster_url'])
            ->withCount('checkIns')
            ->orderByDesc('check_ins_count')
            ->limit(3)
            ->get();
        foreach ($topEvents as $topEvent) {
            $topEvent->poster_url = $this->getImageUrl($topEvent->poster_url);
        }

        // Statistics graph — a trend line over time, not a ranked
        // comparison, so this is ordered chronologically (oldest to
        // newest) rather than by attendance. Grabs the 15 MOST RECENT
        // ongoing/past events (order by date descending to pick the
        // right slice), then flips back to ascending order so the line
        // reads left-to-right as time actually passing. Upcoming
        // events are excluded — they'll always be 0.
        $attendanceChart = Event::where('is_archived', false)
            ->where('start_date', '<=', now())
            ->withCount('checkIns')
            ->orderByDesc('start_date')
            ->limit(15)
            ->get(['id', 'name', 'type', 'start_date'])
            ->sortBy('start_date')
            ->values();
        $chartLabels = $attendanceChart->map(fn($e) => $e->name . ' (' . $e->start_date->format('M d') . ')')->values();
        $chartData   = $attendanceChart->pluck('check_ins_count')->values();

        // Testing-mode toggle for the check-in device lock — see
        // EventCheckinController::isDeviceLockEnabled(). Defaults ON.
        $deviceLockEnabled = \Illuminate\Support\Facades\Cache::get('checkin_device_lock_enabled', true);

        return view('admin.events.index', compact(
            'events', 'stats', 'archivedEvents', 'deviceLockEnabled', 'topEvents', 'chartLabels', 'chartData'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'                   => 'required|string|max:255',
            'type'                   => 'required|in:event,activity',
            'description'            => 'nullable|string',
            'start_date'             => 'required|date',
            'end_date'               => 'required|date|after_or_equal:start_date',
            'location'               => 'nullable|string|max:255',
            'venue'                  => 'nullable|string',
            'contact_person'         => 'nullable|string|max:255',
            'contact_phone'          => 'nullable|string|max:50',
            'contact_email'          => 'nullable|email',
            'status'                 => 'nullable|in:upcoming,cancelled',
            'poster_image'           => 'required|image|mimes:jpeg,jpg,png|max:20480',
            'gallery_images.*'       => 'nullable|image|mimes:jpeg,jpg,png|max:20480',
        ]);

        $validated['id']         = (string) Str::uuid();
        $validated['slug']       = Str::slug($validated['name']) . '-' . substr($validated['id'], 0, 8);
        $validated['created_by'] = Auth::id();
        // A brand-new event is always just "upcoming" — the Status field
        // itself is only shown once editing an existing event, so this
        // will always fall to the default here.
        $validated['status']     = $validated['status'] ?? 'upcoming';
        $validated['is_active']  = true;
        $validated['is_archived'] = false;

        if ($request->hasFile('poster_image')) {
            $fileName = 'events/' . $validated['id'] . '/poster.jpg';
            $manager  = $this->imageManager();
            $img      = $manager->read($request->file('poster_image'))->scale(width: 1200);
            $stored   = Storage::disk('public')->put($fileName, $img->toJpeg(70));
            if ($stored) $validated['poster_url'] = $fileName;
        }

        $galleryPaths = [];
        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $i => $img) {
                $fileName = 'events/' . $validated['id'] . '/gallery_' . ($i + 1) . '.jpg';
                $manager  = $this->imageManager();
                $processed = $manager->read($img)->scale(width: 900);
                $stored = Storage::disk('public')->put($fileName, $processed->toJpeg(65));
                if ($stored) $galleryPaths[] = $fileName;
            }
        }
        $validated['images'] = $galleryPaths;

        $event = Event::create($validated);
        $this->generateQRCode($event);

        return redirect()->route('admin.events.show', $event->id)
            ->with('success', 'Event "' . $event->name . '" created! QR code generated and ready to download.');
    }

    public function show($id)
    {
        $event = Event::findOrFail($id);
        $event->poster_url = $this->getImageUrl($event->poster_url);
        if ($event->images) {
            $event->images = collect($event->images)->map(fn($i) => $this->getImageUrl($i))->toArray();
        }

        $recentCheckIns = EventCheckIn::where('event_id', $event->id)
            ->orderByDesc('checked_in_at')
            ->paginate(10, ['*'], 'checkins_page');
        // The paginator already ran COUNT(*) — reuse it instead of a 2nd query.
        $attendeeCount = $recentCheckIns->total();

        // Demographic breakdown — fills the empty space below the QR
        // card in the sidebar. Counts, not percentages, computed here;
        // the view works out bar widths as a percentage of
        // $attendeeCount itself (with a zero-count guard).
        // Male + Female: 2 queries -> 1.
        $sex = EventCheckIn::where('event_id', $event->id)
            ->selectRaw("SUM(sex = 'Male') as m, SUM(sex = 'Female') as f")->first();
        $maleCount   = (int) ($sex->m ?? 0);
        $femaleCount = (int) ($sex->f ?? 0);

        $originCounts = EventCheckIn::where('event_id', $event->id)
            ->whereNotNull('origin')
            ->selectRaw('origin, count(*) as total')
            ->groupBy('origin')
            ->pluck('total', 'origin');

        // Foreign attendees grouped by country (empty until the country
        // column exists and check-ins start recording it).
        $countryRows = collect();
        if ($this->hasCountryColumn()) {
            $countryRows = EventCheckIn::where('event_id', $event->id)
                ->where('origin', 'foreign')
                ->whereNotNull('country')
                ->where('country', '!=', '')
                ->selectRaw('country, count(*) as total')
                ->groupBy('country')
                ->orderByDesc('total')
                ->get();
        }

        return view('admin.events.show', compact(
            'event', 'attendeeCount', 'recentCheckIns', 'maleCount', 'femaleCount', 'originCounts', 'countryRows'
        ));
    }

    public function update(Request $request, $id)
    {
        $event = Event::findOrFail($id);

        $validated = $request->validate([
            'name'                   => 'required|string|max:255',
            'type'                   => 'required|in:event,activity',
            'description'            => 'nullable|string',
            'start_date'             => 'required|date',
            'end_date'               => 'required|date|after_or_equal:start_date',
            'location'               => 'nullable|string|max:255',
            'venue'                  => 'nullable|string',
            'contact_person'         => 'nullable|string|max:255',
            'contact_phone'          => 'nullable|string|max:50',
            'contact_email'          => 'nullable|email',
            'status'                 => 'nullable|in:upcoming,cancelled',
            'poster_image'           => 'nullable|image|mimes:jpeg,jpg,png|max:20480',
            'gallery_images.*'       => 'nullable|image|mimes:jpeg,jpg,png|max:20480',
            // Sent by the Photos UI as a complete authoritative snapshot
            // every time (not a subtractive "remove these" list) — this
            // is what makes swap-to-featured work: whichever existing
            // image the admin last put in the featured slot arrives as
            // existing_featured_path, and every other existing image
            // still in the gallery (in its current order) arrives in
            // existing_gallery_paths[]. Covers plain removal, reorder,
            // and promote-to-featured with one mechanism.
            'existing_featured_path'   => 'nullable|string',
            'existing_gallery_paths'   => 'nullable|array',
            'existing_gallery_paths.*' => 'string',
        ]);

        $validated['status'] = $validated['status'] ?? $event->status;

        $oldFeaturedPath = $this->toStoragePath($event->getRawOriginal('poster_url'));
        $newFeaturedPath = $oldFeaturedPath; // default: unchanged, unless one of the two cases below applies

        if ($request->hasFile('poster_image')) {
            // Case 1: a brand-new file was uploaded for the featured slot.
            $fileName = 'events/' . $event->id . '/poster.jpg';
            $manager  = $this->imageManager();
            $img      = $manager->read($request->file('poster_image'))->scale(width: 1200);
            $stored   = Storage::disk('public')->put($fileName, $img->toJpeg(70));
            if ($stored) {
                $validated['poster_url'] = $fileName;
                $newFeaturedPath = $fileName;
            }
        } elseif ($request->filled('existing_featured_path') && $request->existing_featured_path !== $oldFeaturedPath) {
            // Case 2: an existing gallery photo was swapped into the
            // featured slot — just repoint to it, nothing to upload,
            // nothing to delete (the file already exists on disk).
            $validated['poster_url'] = $request->existing_featured_path;
            $newFeaturedPath = $request->existing_featured_path;
        }

        // Final gallery: whatever the UI says should remain (which
        // naturally includes the OLD featured photo if it just got
        // demoted by a swap), plus any brand-new uploads appended.
        $keptGalleryPaths = $request->input('existing_gallery_paths', []);

        // Anything that existed in the gallery before but isn't in the
        // kept list AND isn't now the featured photo was genuinely
        // removed by the admin (× button) — safe to delete from disk.
        $originalGalleryPaths = collect($event->getRawOriginal('images') ? json_decode($event->getRawOriginal('images'), true) : [])
            ->map(fn($p) => $this->toStoragePath($p))
            ->all();
        foreach ($originalGalleryPaths as $origPath) {
            if (!in_array($origPath, $keptGalleryPaths, true) && $origPath !== $newFeaturedPath) {
                Storage::disk('public')->delete($origPath);
            }
        }

        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $i => $img) {
                $fileName  = 'events/' . $event->id . '/gallery_' . time() . '_' . ($i + 1) . '.jpg';
                $manager   = $this->imageManager();
                $processed = $manager->read($img)->scale(width: 900);
                $stored    = Storage::disk('public')->put($fileName, $processed->toJpeg(65));
                if ($stored) $keptGalleryPaths[] = $fileName;
            }
        }
        $validated['images'] = array_values($keptGalleryPaths);

        if ($event->name !== $validated['name']) {
            $validated['slug'] = Str::slug($validated['name']) . '-' . substr($event->id, 0, 8);
        }

        unset($validated['existing_featured_path'], $validated['existing_gallery_paths']);
        $event->update($validated);

        return redirect()->route('admin.events.show', $event->id)
            ->with('success', 'Event "' . $event->name . '" updated successfully!');
    }

    // ── Archive / Restore — no hard delete anywhere ─────────────
    public function archive(Request $request, $id)
    {
        try {
            $event = Event::where('is_archived', false)->findOrFail($id);
            $event->archive();
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'message' => 'Event archived successfully!']);
            }
            return redirect()->route('admin.events.index')->with('success', 'Event archived successfully!');
        } catch (\Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Failed to archive event.'], 500);
            }
            return redirect()->route('admin.events.index')->with('error', 'Failed to archive event.');
        }
    }

    public function restore(Request $request, $id)
    {
        try {
            $event = Event::where('is_archived', true)->findOrFail($id);
            $event->restore();
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'message' => 'Event restored successfully!']);
            }
            return redirect()->route('admin.events.index')->with('success', 'Event restored successfully!');
        } catch (\Exception $e) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Failed to restore event.'], 500);
            }
            return redirect()->route('admin.events.index')->with('error', 'Failed to restore event.');
        }
    }

    // ── QR generation ────────────────────────────────────────
    // Content is a full, absolute check-in URL (not a bare token like
    // spots use) — deliberately, since this QR is meant to be scanned by
    // a phone's plain camera app (no in-app scanner involved), which
    // needs a real URL to offer "open in browser" for.
    private function generateQRCode(Event $event): bool
    {
        try {
            $checkinUrl = url('/events/checkin/' . $event->id);
            $qrContent  = QrCode::format('svg')->size(300)->margin(1)->errorCorrection('H')->generate($checkinUrl);
            $event->update([
                'qr_code_data' => $checkinUrl,
                'qr_code_url'  => 'data:image/svg+xml;base64,' . base64_encode($qrContent),
            ]);
            return true;
        } catch (\Exception $e) {
            \Log::error('Event QR generation failed: ' . $e->getMessage());
            return false;
        }
    }

    public function regenerateQR($id)
    {
        $event = Event::findOrFail($id);
        $this->generateQRCode($event);
        return redirect()->route('admin.events.show', $event->id)->with('success', 'QR code regenerated successfully!');
    }

    // ── Testing toggle: check-in device lock ─────────────────────
    // Flips whether a device that already checked in gets permanently
    // locked out of the input form for that event (see
    // EventCheckinController::isDeviceLockEnabled()). Meant to be
    // switched OFF during development/testing so the same phone can
    // check in repeatedly, then back ON for real production use.
    public function toggleDeviceLock()
    {
        $current = \Illuminate\Support\Facades\Cache::get('checkin_device_lock_enabled', true);
        \Illuminate\Support\Facades\Cache::forever('checkin_device_lock_enabled', !$current);

        $label = !$current ? 'enabled' : 'disabled';
        return back()->with('success', "Check-in device lock {$label}.");
    }
}