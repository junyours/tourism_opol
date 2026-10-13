<?php

namespace App\Http\Controllers\LandingPage;

use App\Http\Controllers\Controller;

use App\Models\TouristAttraction;
use App\Models\Event;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LandingController extends Controller
{
    // Public section keys -> landing_highlights.section discriminator.
    private array $sectionBgKeys = [
        'events'       => 'events_bg',
        'about'        => 'about_bg',
        'highlights'   => 'highlights_bg',
        'spots'        => 'spots_bg',
        'get-app'      => 'appband_bg',
        'get-app-card' => 'appband_card_bg',
    ];

    // Set to true by safely() whenever a section failed and used its
    // fallback. A degraded bundle is never cached, so one bad moment
    // (missing table mid-deploy, DB hiccup) can't stick for an hour.
    private bool $degraded = false;

    public function index()
    {
        // Content the admin edits in the Content Manager (hero, gallery,
        // terrain, section backgrounds, music). Cached for an hour; the
        // SlideshowController bumps 'landing:ver' on every save so edits
        // show up immediately.
        $content = $this->bundle('content', 3600, function () {
            return [
                'highlights'   => $this->loadHighlights(),
                'hero'         => $this->loadHero(),
                'terrainCards' => $this->loadTerrain(),
                'sectionMedia' => $this->loadSectionMedia(),
                'music'        => $this->loadMusic(),
            ];
        });

        // Numbers that move on their own (visits, events going live/ended).
        // Short cache - events' computed_status depends on the clock.
        $live = $this->bundle('live', 120, function () {
            return [
                'featuredSpots' => $this->loadTopSpots(),
                'stats'         => $this->loadStats(),
                'events'        => $this->loadEvents(),
            ];
        });

        // Admin-editable settings (cheap cache reads).
        $appDownloadUrl = Cache::get('app_download_url') ?: url('/download');
        $supportEmail   = Cache::get('support_email');
        $supportPhone   = Cache::get('support_phone');

        // QR only changes when the download URL changes.
        $appQrSvg = Cache::remember('landing_qr:' . md5($appDownloadUrl), 86400, function () use ($appDownloadUrl) {
            return $this->safely(
                fn () => 'data:image/svg+xml;base64,' . base64_encode(
                    QrCode::format('svg')->size(300)->margin(1)->errorCorrection('H')->generate($appDownloadUrl)
                ),
                null
            );
        });
        if ($appQrSvg === null) {
            Cache::forget('landing_qr:' . md5($appDownloadUrl));
        }

        return view('landingpage.index', [
            'featuredSpots' => $live['featuredSpots'],
            'highlights'    => $content['highlights'],
            'hero'          => $content['hero'],
            'terrainCards'  => $content['terrainCards'],
            'stats'         => $live['stats'],
            'sectionMedia'  => $content['sectionMedia'],
            'events'        => $live['events'],
            'music'         => $content['music'],
            'appDownloadUrl'=> $appDownloadUrl,
            'appQrSvg'      => $appQrSvg,
            'supportEmail'  => $supportEmail,
            'supportPhone'  => $supportPhone,
        ]);
    }

    // Version + host keyed cache (asset() URLs depend on the host).
    private function bundle(string $name, int $ttl, \Closure $build): array
    {
        $key = 'landing:' . Cache::get('landing:ver', '0') . ':' . $name . ':'
             . md5(request()->getSchemeAndHttpHost());

        $hit = Cache::get($key);
        if (is_array($hit)) return $hit;

        $this->degraded = false;
        $data = $build();

        if (!$this->degraded) {
            Cache::put($key, $data, $ttl);
        }
        return $data;
    }

    private function loadTopSpots()
    {
        return $this->safely(function () {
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
    }

    private function loadHighlights()
    {
        return $this->safely(function () {
            $items = DB::table('landing_highlights')
                ->where('section', 'highlight')
                ->where('is_active', true)
                ->orderBy('sort_order', 'asc')
                ->get()
                ->map(function ($item) {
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
                // Only the columns we need (not every attraction column).
                $items = TouristAttraction::where('is_archived', false)
                    ->get(['id', 'name', 'image_url', 'images'])
                    ->flatMap(function ($spot) {
                        $images = is_array($spot->images) ? $spot->images : (json_decode($spot->images ?? '[]', true) ?: []);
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
    }

    private function loadHero()
    {
        return $this->safely(function () {
            $row = DB::table('landing_highlights')->where('section', 'hero')->first();
            if (!$row) return null;
            return [
                'eyebrow'    => $row->eyebrow,
                'title'      => $row->title,
                'subtitle'   => $row->description,
                'media_type' => $row->media_type,
                'media_url'  => $row->media_url && !str_starts_with($row->media_url, 'http')
                    ? asset('storage/' . $row->media_url)
                    : $row->media_url,
            ];
        }, [
            'eyebrow'    => 'Misamis Oriental, Philippines',
            'title'      => 'Coast, plains, and hinterland — all one municipality.',
            'subtitle'   => "Opol isn't just a coastline. It's Macajalar Bay on one edge, farmland and flatland through the middle, and highland barangays rising into the hinterland — mapped, rated, and ready to explore.",
            'media_type' => 'none',
            'media_url'  => null,
        ]);
    }

    private function loadTerrain()
    {
        return $this->safely(function () {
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
    }

    private function loadStats()
    {
        return $this->safely(function () {
            return [
                'total_spots'  => TouristAttraction::where('is_archived', false)->count(),
                'total_visits' => DB::table('visit_history')->count(),
                'total_guides' => DB::table('profiles')->where('role', 'tour_guide')->where('is_active', true)->count(),
                'avg_rating'   => round((float) (DB::table('reviews')->where('is_archived', false)->where('is_visible', true)->avg('rating') ?? 0), 1),
            ];
        }, ['total_spots' => 0, 'total_visits' => 0, 'total_guides' => 0, 'avg_rating' => 0]);
    }

    private function loadSectionMedia()
    {
        return $this->safely(function () {
            $rows = DB::table('landing_highlights')
                ->whereIn('section', array_values($this->sectionBgKeys))
                ->get()
                ->keyBy('section');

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
                    'eyebrow'     => !empty($row->eyebrow) ? $row->eyebrow : $defaults[$publicKey]['eyebrow'],
                    'title'       => !empty($row->title) ? $row->title : $defaults[$publicKey]['title'],
                    'description' => !empty($row->description) ? $row->description : $defaults[$publicKey]['description'],
                ];
            }
            return $result;
        }, []);
    }

    private function loadEvents()
    {
        return $this->safely(function () {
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
    }

    private function loadMusic()
    {
        return $this->safely(function () {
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
    }

    // Runs the closure; on any failure logs it, flags the bundle as
    // degraded (so it is not cached) and returns the fallback.
    private function safely(\Closure $fn, $fallback)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            $this->degraded = true;
            Log::error('[LandingController] section failed, using fallback', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile() . ':' . $e->getLine(),
            ]);
            return $fallback;
        }
    }

    private function attachSpotImage($spot)
    {
        $images    = is_array($spot->images) ? $spot->images : (json_decode($spot->images ?? '[]', true) ?: []);
        $raw       = $spot->image_url ?? ($images[0] ?? null);
        $spot->img = $raw ? (str_starts_with($raw, 'http') ? $raw : asset('storage/' . $raw)) : null;
        return $spot;
    }
}