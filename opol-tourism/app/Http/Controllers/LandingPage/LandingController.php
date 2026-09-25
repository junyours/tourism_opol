<?php

namespace App\Http\Controllers\LandingPage;

use App\Http\Controllers\Controller;

use App\Models\TouristAttraction;
use App\Models\Event;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LandingController extends Controller
{
    // Maps the public-facing section keys (used by the blade template
    // and by SlideshowController's admin form) to the DB 'section'
    // discriminator values in landing_highlights. Kept as _bg suffixed
    // values so 'highlights_bg' (the section's own optional background)
    // never collides with 'highlight' (an individual gallery item).
    private array $sectionBgKeys = [
        'events'       => 'events_bg',
        'about'        => 'about_bg',
        'highlights'   => 'highlights_bg',
        'spots'        => 'spots_bg',
        'get-app'      => 'appband_bg',
        'get-app-card' => 'appband_card_bg',
    ];

    public function index()
    {
        // Each section is wrapped independently rather than one big
        // try/catch around the whole method — if, say, the
        // landing_highlights table doesn't exist yet (migration missed
        // during deploy), the Spots and Stats sections should still
        // work correctly rather than the entire public landing page
        // going down over one missing table. Every failure is logged
        // so it's actually visible in storage/logs, not silently
        // swallowed.

        $rawTopSpots = $this->safely(function () {
            $spots = DB::table('visit_history as vh')
                ->join('tourist_attractions as ta', 'vh.tourist_spot_id', '=', 'ta.id')
                ->where('ta.is_archived', false)
                ->selectRaw('ta.id, ta.name, ta.image_url, ta.images, COUNT(*) as visit_count')
                ->groupBy('ta.id', 'ta.name', 'ta.image_url', 'ta.images')
                ->orderByDesc('visit_count')
                ->limit(4)
                ->get()
                ->map(fn($spot) => $this->attachSpotImage($spot));

            if ($spots->isEmpty()) {
                $spots = TouristAttraction::where('is_archived', false)
                    ->latest()
                    ->limit(4)
                    ->get()
                    ->map(function ($spot) {
                        $spot = $this->attachSpotImage($spot);
                        $spot->visit_count = 0;
                        return $spot;
                    });
            }

            return $spots;
        }, collect());

        $highlights = $this->safely(function () {
            $items = DB::table('landing_highlights')
                ->where('section', 'highlight')
                ->where('is_active', true)
                ->orderBy('sort_order', 'asc')
                ->get()
                ->map(function ($item) {
                    // Both images AND videos can now be either an
                    // external link (starts with http — YouTube/Vimeo,
                    // or a pasted external image URL) or a locally
                    // uploaded file (relative storage path, needs
                    // resolving via asset()). Previously only images
                    // got this treatment — an uploaded video clip's raw
                    // storage path was passed through unresolved.
                    $resolvedUrl = str_starts_with($item->media_url, 'http')
                        ? $item->media_url
                        : asset('storage/' . $item->media_url);
                    return [
                        'title'       => $item->title,
                        'description' => $item->description,
                        'media_type'  => $item->media_type,
                        'url'         => $resolvedUrl,
                    ];
                });

            if ($items->isEmpty()) {
                $items = TouristAttraction::where('is_archived', false)
                    ->get()
                    ->flatMap(function ($spot) {
                        $images = json_decode($spot->images ?? '[]', true) ?: [];
                        $all = array_filter(array_unique(array_merge([$spot->image_url], $images)));
                        return collect($all)->map(fn($path) => [
                            'title'       => $spot->name,
                            'description' => null,
                            'media_type'  => 'image',
                            'url'         => str_starts_with($path, 'http') ? $path : asset('storage/' . $path),
                        ]);
                    })
                    ->shuffle()
                    ->take(8)
                    ->values();
            }

            return $items;
        }, collect());

        $hero = $this->safely(function () {
            $row = DB::table('landing_highlights')->where('section', 'hero')->first();
            if (!$row) return null;
            return [
                'eyebrow'    => $row->eyebrow,
                'title'      => $row->title,
                'subtitle'   => $row->description, // shared table's real column is 'description'
                'media_type' => $row->media_type,
                'media_url'  => $row->media_url && !str_starts_with($row->media_url, 'http')
                    ? asset('storage/' . $row->media_url)
                    : $row->media_url,
            ];
        }, [
            // Fallback matches the original hardcoded hero copy, in case
            // the table is missing or empty for any reason.
            'eyebrow'    => 'Misamis Oriental, Philippines',
            'title'      => 'Coast, plains, and hinterland — all one municipality.',
            'subtitle'   => "Opol isn't just a coastline. It's Macajalar Bay on one edge, farmland and flatland through the middle, and highland barangays rising into the hinterland — mapped, rated, and ready to explore.",
            'media_type' => 'none',
            'media_url'  => null,
        ]);

        $terrainCards = $this->safely(function () {
            return DB::table('landing_highlights')
                ->where('section', 'terrain')
                ->orderBy('sort_order', 'asc')
                ->get()
                ->map(fn($c) => ['icon' => $c->icon, 'title' => $c->title, 'description' => $c->description]);
        }, collect([
            ['icon' => 'bi-water',    'title' => 'Coastal',    'description' => 'Macajalar Bay shoreline — beaches, coastal barangays, and the view Opol is best known for.'],
            ['icon' => 'bi-tree',     'title' => 'Plains',     'description' => 'The flatland stretch between coast and highland — farmland, residential barangays, everyday Opol.'],
            ['icon' => 'bi-triangle', 'title' => 'Hinterland', 'description' => 'Upland barangays rising into the highlands — cooler, greener, and far less visited than the coast.'],
        ]));

        $stats = $this->safely(function () {
            return [
                'total_spots'  => TouristAttraction::where('is_archived', false)->count(),
                'total_visits' => DB::table('visit_history')->count(),
                'total_guides' => DB::table('profiles')->where('role', 'tour_guide')->where('is_active', true)->count(),
                'avg_rating'   => round((float) (DB::table('reviews')->where('is_archived', false)->where('is_visible', true)->avg('rating') ?? 0), 1),
            ];
        }, ['total_spots' => 0, 'total_visits' => 0, 'total_guides' => 0, 'avg_rating' => 0]);

        // Optional text-only/photo/video background for About, Highlights,
        // Spots, and Get the App — same pattern as Hero, generalized.
        // Missing rows (e.g. before the seed migration runs) simply
        // resolve to 'none', matching the blade template's own fallback,
        // so this never breaks the page even mid-deploy.
        $sectionMedia = $this->safely(function () {
            $rows = DB::table('landing_highlights')
                ->whereIn('section', array_values($this->sectionBgKeys))
                ->get()
                ->keyBy('section');

            // Original hardcoded copy, kept as the fallback for any
            // section whose DB row has no eyebrow/title/description set
            // yet — so turning this feature on doesn't change anything
            // visually until an admin actually edits a section.
            $defaults = [
                'events'     => ['eyebrow' => 'Happening Now', 'title' => 'Events & activities you can walk into.', 'description' => null],
                'about'      => ['eyebrow' => 'The Municipality', 'title' => 'One coastline. One set of plains. One hinterland.', 'description' => null],
                'highlights' => ['eyebrow' => 'The Beauty of Opol', 'title' => 'What it actually looks like.', 'description' => 'Curated by the Tourism Office — real photos and video from Opol itself, no stock imagery.'],
                'spots'      => ['eyebrow' => 'Most Visited', 'title' => 'What people are actually checking into.', 'description' => 'Ranked by real recorded visits, not curated guesswork.'],
                'get-app'    => ['eyebrow' => 'For Tourists', 'title' => 'Take Opol with you.', 'description' => "Scan to install the Wonderful Opol app — browse packages, book a rated local guide, check in at spots with your camera, and track your own visit history as you go."],
                'get-app-card' => ['eyebrow' => null, 'title' => null, 'description' => null],
            ];

            $result = [];
            foreach ($this->sectionBgKeys as $publicKey => $dbSection) {
                $row = $rows->get($dbSection);
                $mediaUrl = $row->media_url ?? null;
                $result[$publicKey] = [
                    'media_type'  => $row->media_type ?? 'none',
                    'media_url'   => $mediaUrl && !str_starts_with($mediaUrl, 'http')
                        ? asset('storage/' . $mediaUrl)
                        : $mediaUrl,
                    // !empty() rather than ?? — the DB column has a NOT NULL
                    // constraint, so an unfilled field can be stored as an
                    // empty string rather than true null. ?? alone only
                    // falls back on null/unset, so it would miss that case
                    // and silently show a blank heading instead of the
                    // intended default text.
                    'eyebrow'     => !empty($row->eyebrow) ? $row->eyebrow : $defaults[$publicKey]['eyebrow'],
                    'title'       => !empty($row->title) ? $row->title : $defaults[$publicKey]['title'],
                    'description' => !empty($row->description) ? $row->description : $defaults[$publicKey]['description'],
                ];
            }
            return $result;
        }, []);

        // Ongoing + upcoming events/activities, soonest first, capped at
        // 7 — same scope and ordering as the mobile app's own "upcoming"
        // list (end_date >= now, excluding cancelled), so the landing
        // page and the app never show contradictory information about
        // what's currently happening.
        $events = $this->safely(function () {
            return Event::where('is_active', true)
                ->where('is_archived', false)
                ->whereNull('deleted_at')
                ->where('end_date', '>=', now())
                ->where('status', '!=', 'cancelled')
                ->orderBy('start_date', 'asc')
                ->limit(7)
                ->get()
                ->map(function ($e) {
                    $posterPath = $e->poster_url;
                    $resolvePath = fn ($path) => $path
                        ? (str_starts_with($path, 'http') ? $path : asset('storage/' . $path))
                        : null;

                    // Combined poster + gallery, same pattern as the
                    // mobile app's own event detail slider — poster
                    // first, then whatever's in the gallery array, with
                    // any empty/duplicate entries filtered out.
                    $galleryPaths = is_array($e->images) ? $e->images : (json_decode($e->images ?? '[]', true) ?: []);
                    $allImages = collect([$posterPath, ...$galleryPaths])
                        ->filter()
                        ->unique()
                        ->map($resolvePath)
                        ->values();

                    return [
                        'id'          => $e->id,
                        'name'        => $e->name,
                        'type'        => $e->type,
                        'type_label'  => $e->type_label,
                        'status'      => $e->computed_status === 'past' ? 'Ended' : ucfirst($e->computed_status),
                        'start_date'  => $e->start_date,
                        'end_date'    => $e->end_date,
                        'location'    => $e->location,
                        'venue'       => $e->venue,
                        'description' => $e->description,
                        'contact_person' => $e->contact_person,
                        'contact_phone'  => $e->contact_phone,
                        'poster_url'  => $resolvePath($posterPath),
                        'images'      => $allImages,
                    ];
                });
        }, collect());

        // Background Music — the ONE track (if any) an admin has marked
        // active via SlideshowController::setActiveMusic(). Same
        // safely()-wrapped, server-rendered pattern as every other
        // section on this page rather than a separate AJAX call after
        // load, so the <audio> element can be present in the very first
        // HTML response instead of appearing a moment later. null is a
        // perfectly valid, expected result here (no track configured, or
        // the admin explicitly turned music off) — the blade template
        // simply omits the player and speaker button entirely in that
        // case, same as every other optional section on this page.
        $music = $this->safely(function () {
            $row = DB::table('landing_highlights')
                ->where('section', 'music')
                ->where('is_active', true)
                ->first();

            if (!$row) return null;

            return [
                'title' => $row->title,
                'url'   => str_starts_with($row->media_url, 'http')
                    ? $row->media_url
                    : asset('storage/' . $row->media_url),
            ];
        }, null);

        // Self-hosted QR (same library/pattern as the Events check-in QR)
        // replacing an external third-party API call that used to
        // generate this image — no dependency on an outside service
        // staying up, and it now works offline/on a private network too.
        // Admin-editable via Content Manager — stored the same lightweight
        // way as the check-in device-lock toggle (Cache::forever, no
        // migration needed for a single setting value). Falls back to
        // /download if nothing's been explicitly set yet.
        $appDownloadUrl = \Illuminate\Support\Facades\Cache::get('app_download_url') ?: url('/download');
        $appQrSvg = $this->safely(
            fn () => 'data:image/svg+xml;base64,' . base64_encode(
                QrCode::format('svg')->size(300)->margin(1)->errorCorrection('H')->generate($appDownloadUrl)
            ),
            null
        );

        // Footer support contact — same lightweight Cache::forever
        // pattern as the app download link above, admin-editable without
        // a migration. Both are optional; the footer itself hides
        // whichever one hasn't been set.
        $supportEmail = \Illuminate\Support\Facades\Cache::get('support_email');
        $supportPhone = \Illuminate\Support\Facades\Cache::get('support_phone');

        return view('landingpage.index', [
            'featuredSpots' => $rawTopSpots,
            'highlights'    => $highlights,
            'hero'          => $hero,
            'terrainCards'  => $terrainCards,
            'stats'         => $stats,
            'sectionMedia'  => $sectionMedia,
            'events'        => $events,
            'music'         => $music,
            'appDownloadUrl'=> $appDownloadUrl,
            'appQrSvg'      => $appQrSvg,
            'supportEmail'  => $supportEmail,
            'supportPhone'  => $supportPhone,
        ]);
    }

    // Runs the given closure, returning its result on success or the
    // provided fallback value if anything throws — and always logs the
    // real error, so a degraded page is still debuggable rather than
    // failing silently.
    private function safely(\Closure $fn, $fallback)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            Log::error('[LandingController] section failed, using fallback', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile() . ':' . $e->getLine(),
            ]);
            return $fallback;
        }
    }

    private function attachSpotImage($spot)
    {
        $images    = json_decode($spot->images ?? '[]', true);
        $raw       = $spot->image_url ?? ($images[0] ?? null);
        $spot->img = $raw ? (str_starts_with($raw, 'http') ? $raw : asset('storage/' . $raw)) : null;
        return $spot;
    }
}