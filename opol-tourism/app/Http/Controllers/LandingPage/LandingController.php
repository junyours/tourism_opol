<?php

namespace App\Http\Controllers\LandingPage;

use App\Http\Controllers\Controller;

use App\Models\TouristAttraction;
use App\Models\Event;
use App\Models\Service;
use App\Models\Product;
use App\Models\Barangay;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
                'news'         => $this->loadNews(),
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

        // Most Visited + Top Rated section. Cached 5 minutes.
        $tops = $this->bundle('tops', 300, fn () => $this->loadTopGroups());

        // Per-barangay counts for the landing barangay map. Cached 5 min;
        // a failed load is never cached (see safely()/bundle()).
        $brgyData = $this->bundle('brgy', 300, fn () => $this->loadBarangayCounts());
        $mapAll = $this->bundle('map', 300, fn () => $this->loadMapData());
        $spotModal = collect($mapAll['spots'] ?? [])->keyBy('id')->all();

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
            'mostVisited'   => $tops['visited'],
            'topRated'      => $tops['rated'],
            'highlights'    => $content['highlights'],
            'news'          => $content['news'] ?? [],
            'hero'          => $content['hero'],
            'terrainCards'  => $content['terrainCards'],
            'stats'         => $live['stats'],
            'sectionMedia'  => $content['sectionMedia'],
            'events'        => $live['events'],
            'music'         => $content['music'],
            'brgyData'      => $brgyData,
            'spotModal'     => $spotModal,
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
                ->limit(12)
                ->get()
                ->map(fn($spot) => $this->attachSpotImage($spot));

            if ($spots->isEmpty()) {
                $spots = TouristAttraction::where('is_archived', false)
                    ->latest()
                    ->limit(12)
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

    // Most Visited and Top Rated (top 3 each, all barangays).
    // Only active, non-archived attractions are listed.
    // Top Rated also needs 10+ visits and at least 1 visible review.
    private function loadTopGroups(): array
    {
        return $this->safely(function () {
            $base = function () {
                $visits = DB::table('visit_history')
                    ->selectRaw('tourist_spot_id, COUNT(*) as visit_count')
                    ->groupBy('tourist_spot_id');

                return DB::table('tourist_attractions as ta')
                    ->leftJoin('barangays as b', 'ta.barangay_id', '=', 'b.id')
                    ->joinSub($visits, 'vc', 'ta.id', '=', 'vc.tourist_spot_id')
                    ->where('ta.is_archived', false)
                    ->where('ta.is_active', true)
                    ->select(
                        'ta.id', 'ta.name', 'ta.image_url', 'ta.images',
                        'b.name as barangay_name', 'vc.visit_count',
                        'rs.avg_rating', 'rs.rating_count'
                    )
                    ->limit(3);
            };

            $reviews = fn () => DB::table('reviews')
                ->where('is_archived', false)
                ->where('is_visible', true)
                ->selectRaw('tourist_spot_id, ROUND(AVG(rating), 1) as avg_rating, COUNT(*) as rating_count')
                ->groupBy('tourist_spot_id');

            $format = fn ($rows) => $rows->map(function ($spot) {
                $spot = $this->attachSpotImage($spot);
                return [
                    'id'           => $spot->id,
                    'name'         => $spot->name,
                    'barangay'     => $spot->barangay_name,
                    'img'          => $spot->img,
                    'visit_count'  => (int) $spot->visit_count,
                    'avg_rating'   => (float) ($spot->avg_rating ?? 0),
                    'rating_count' => (int) ($spot->rating_count ?? 0),
                ];
            })->values()->all();

            return [
                'visited' => $format(
                    $base()->leftJoinSub($reviews(), 'rs', 'ta.id', '=', 'rs.tourist_spot_id')
                        ->orderByDesc('vc.visit_count')
                        ->get()
                ),
                'rated' => $format(
                    $base()->joinSub($reviews(), 'rs', 'ta.id', '=', 'rs.tourist_spot_id')
                        ->where('vc.visit_count', '>=', 10)
                        ->orderByDesc('rs.avg_rating')
                        ->orderByDesc('vc.visit_count')
                        ->get()
                ),
            ];
        }, ['visited' => [], 'rated' => []]);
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

    // News stories live in landing_highlights (section = 'news'), edited from the Content Manager.
    private function loadNews(int $limit = 12): array
    {
        return $this->safely(function () use ($limit) {
            return DB::table('landing_highlights')
                ->where('section', 'news')
                ->where('is_active', true)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->map(function ($r) {
                    $url = $r->media_url ?? null;
                    $img = ($url && ($r->media_type ?? 'image') !== 'video')
                        ? (str_starts_with($url, 'http') ? $url : asset('storage/' . $url)) : null;
                    $text = trim(strip_tags((string) ($r->description ?? '')));
                    return [
                        'id'          => $r->id,
                        'url'         => url('/news/' . $r->id),
                        'title'       => (string) $r->title,
                        'tag'         => (string) ($r->eyebrow ?? ''),
                        'description' => $text,
                        'excerpt'     => Str::limit($text, 200),
                        'image'       => $img,
                        'date'        => !empty($r->created_at) ? date('F j, Y', strtotime($r->created_at)) : '',
                    ];
                })->values()->all();
        }, []);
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
                'highlights' => ['eyebrow' => 'The Beauty of Opol', 'title' => 'What it actually looks like.', 'description' => null],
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

    // Pins for the public "Opol Map" section. Same rules as the admin map
    // (active, not archived, has coordinates; services must be approved) but
    // only public fields (name, text, photos, price, contact phone/email) and NO QR codes.
    private function loadMapData(): array
    {
        return $this->safely(function () {
            $img   = fn ($p) => $p ? (str_starts_with($p, 'http') ? $p : asset('storage/' . $p)) : null;
            $short = fn ($d) => $d ? \Illuminate\Support\Str::limit(strip_tags($d), 280) : null;
            $full  = fn ($d) => $d ? \Illuminate\Support\Str::limit(trim(strip_tags($d)), 4000) : null;

            // Main photo first, then the extra gallery photos (the `images` JSON column), max 12.
            $gallery = function ($row, bool $hasImages) use ($img) {
                $extra = [];
                if ($hasImages) {
                    $raw   = $row->images;
                    $extra = is_array($raw) ? $raw : (json_decode($raw ?? '[]', true) ?: []);
                }
                return collect(array_merge([$row->image_url], $extra))
                    ->filter()->unique()->map($img)->filter()->take(12)->values()->all();
            };
            $has = fn (string $table, string $col) => \Illuminate\Support\Facades\Schema::hasColumn($table, $col);

            $common = fn ($r, bool $hasImages) => [
                'id'               => $r->id,
                'name'             => $r->name,
                'description'      => $short($r->description),
                'description_full' => $full($r->description),
                'latitude'         => (float) $r->latitude,
                'longitude'        => (float) $r->longitude,
                'barangay'         => $r->barangay?->name,
                'barangay_id'      => $r->barangay_id,
                'image_url'        => $img($r->image_url),
                'images'           => $gallery($r, $hasImages),
                'contact_phone'    => $r->contact_phone ?? null,
                'contact_email'    => $r->contact_email ?? null,
            ];

            $spImg = $has('tourist_attractions', 'images');
            $spots = TouristAttraction::where('is_archived', false)
                ->where('is_active', true)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->with('barangay:id,name')
                ->get()
                ->map(fn ($s) => $common($s, $spImg) + ['entrance_fee' => $s->entrance_fee])
                ->values()->all();

            $svImg = $has('services', 'images');
            $services = Service::where('is_archived', false)
                ->where('is_active', true)
                ->where('status', 'approved')
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->with('barangay:id,name')
                ->get()
                ->map(fn ($s) => $common($s, $svImg) + [
                    'price' => $s->price, 'base_fare' => $s->base_fare, 'price_per_km' => $s->price_per_km,
                ])->values()->all();

            $prImg = $has('products', 'images');
            $products = Product::where('is_archived', false)
                ->where('is_active', true)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->with('barangay:id,name')
                ->get()
                ->map(fn ($p) => $common($p, $prImg) + ['price' => $p->price])
                ->values()->all();

            $barangays = Barangay::active()->ordered()->get(['id', 'name'])
                ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values()->all();

            $rv = $this->loadReviewIndex();
            $attach = function (array $items, string $k) use ($rv) {
                return array_map(function ($it) use ($rv, $k) {
                    $r = $rv[$k][$it['id']] ?? null;
                    return $it + ['rating_avg' => $r['avg'] ?? 0, 'rating_count' => $r['count'] ?? 0, 'reviews' => $r['list'] ?? []];
                }, $items);
            };
            $spots = $attach($spots, 'spots');
            $services = $attach($services, 'services');

            return compact('spots', 'services', 'products', 'barangays');
        }, ['spots' => [], 'services' => [], 'products' => [], 'barangays' => []]);
    }


    // ── Reviews & ratings, summarised per spot / service ─────────────
    // Column names are detected at runtime so a schema difference never breaks the page.
    private function loadReviewIndex(): array
    {
        $schema = \Illuminate\Support\Facades\Schema::class;
        $build = function (array $tables, array $fkCands) use ($schema) {
            $table = collect($tables)->first(fn ($t) => $schema::hasTable($t));
            if (!$table || !$schema::hasColumn($table, 'rating')) return [];
            $fk = collect($fkCands)->first(fn ($c) => $schema::hasColumn($table, $c));
            if (!$fk) return [];
            $cm = collect(['comment', 'review', 'content', 'body', 'message', 'feedback'])->first(fn ($c) => $schema::hasColumn($table, $c));
            $q = DB::table($table);
            foreach (['is_archived' => false, 'is_visible' => true] as $c => $v) {
                if ($schema::hasColumn($table, $c)) $q->where($c, $v);
            }
            $rows = $q->orderByDesc($schema::hasColumn($table, 'created_at') ? 'created_at' : $fk)->limit(3000)->get();
            $names = [];
            $uc = collect(['user_id', 'tourist_id', 'visitor_id'])->first(fn ($c) => $schema::hasColumn($table, $c));
            $nc = collect(['reviewer_name', 'user_name', 'name', 'author'])->first(fn ($c) => $schema::hasColumn($table, $c));
            if ($uc && $schema::hasTable('users') && $schema::hasTable('users')) {
                $ids = $rows->pluck($uc)->filter()->unique()->all();
                foreach (DB::table('users')->whereIn('id', $ids)->get() as $u) {
                    $full = $schema::hasColumn('users', 'name') ? (string) ($u->name ?? '') : trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''));
                    $p = preg_split('/\s+/', trim($full));
                    $names[$u->id] = ($p[0] ?? '') === '' ? 'Guest' : ($p[0] . (count($p) > 1 ? ' ' . mb_substr(end($p), 0, 1) . '.' : ''));
                }
            }
            $out = [];
            foreach ($rows->groupBy($fk) as $id => $grp) {
                $out[$id] = [
                    'avg'   => round((float) $grp->avg('rating'), 1),
                    'count' => $grp->count(),
                    'list'  => $grp->take(8)->map(fn ($r) => [
                        'name'    => ($uc ? ($names[$r->{$uc} ?? 0] ?? null) : null) ?? ($nc && !empty($r->{$nc}) ? (string) $r->{$nc} : 'Guest'),
                        'rating'  => (int) $r->rating,
                        'comment' => $cm ? Str::limit((string) ($r->{$cm} ?? ''), 400) : '',
                        'date'    => !empty($r->created_at) ? date('M j, Y', strtotime($r->created_at)) : '',
                    ])->values()->all(),
                ];
            }
            return $out;
        };
        try {
            return [
                'spots'    => $build(['reviews'], ['tourist_spot_id', 'tourist_attraction_id', 'spot_id', 'attraction_id']),
                'services' => $build(['service_reviews', 'service_ratings'], ['service_id']),
            ];
        } catch (\Throwable $e) {
            Log::warning('Landing reviews skipped: ' . $e->getMessage());
            return ['spots' => [], 'services' => []];
        }
    }


    // ── News pages: /news and /news/{id} ───────────────────────────
    public function news()
    {
        return view('landingpage.news', [
            'news'         => $this->loadNews(60),
            'supportEmail' => Cache::get('support_email'),
            'supportPhone' => Cache::get('support_phone'),
        ]);
    }

    public function newsShow(string $id)
    {
        $all  = collect($this->loadNews(60));
        $item = $all->first(fn ($n) => (string) $n['id'] === (string) $id);
        abort_if(!$item, 404);

        return view('landingpage.news-show', [
            'item'         => $item,
            'related'      => $all->filter(fn ($n) => (string) $n['id'] !== (string) $id)->take(4)->values()->all(),
            'supportEmail' => Cache::get('support_email'),
            'supportPhone' => Cache::get('support_phone'),
        ]);
    }

    // ── Barangay page: /barangay/{slug} ─────────────────────────────
    public function barangay(string $slug)
    {
        $isAll = in_array($slug, ['all', 'opol'], true);
        $found = $isAll ? null : Barangay::active()->ordered()->get()
            ->first(fn ($b) => Str::slug($b->name) === $slug);
        abort_if(!$isAll && !$found, 404);

        $map = $this->bundle('map', 300, fn () => $this->loadMapData());

        $pageData = [
            'barangay'  => $isAll
                ? ['id' => null, 'name' => 'All of Opol', 'slug' => 'all', 'description' => (config('barangay_bios.all') ?: null)]
                : [
                    'id'          => $found->id,
                    'name'        => $found->name,
                    'slug'        => Str::slug($found->name),
                    'description' => ($found->description ?: config('barangay_bios.' . Str::slug($found->name))),
                ],
            'spots'     => $map['spots'] ?? [],
            'services'  => $map['services'] ?? [],
            'products'  => $map['products'] ?? [],
            'barangays' => Barangay::active()->ordered()->get()->map(fn ($b) => [
                'id'          => $b->id,
                'name'        => $b->name,
                'slug'        => Str::slug($b->name),
                'description' => ($b->description ?: config('barangay_bios.' . Str::slug($b->name))),
            ])->values()->all(),
            'banners'   => $this->bannerPhotos(),
            'defaultBanner' => $this->bannerPhotos()['default'] ?? null,
            'token'     => config('services.mapbox.token', env('MAPBOX_TOKEN', '')),
            'geoUrl'    => asset('data/opol_barangays.json'),
            'appUrl'    => url('/') . '#get-app',
        ];

        return view('landingpage.barangay', [
            'barangay'     => $pageData['barangay'],
            'pageData'     => $pageData,
            'supportEmail' => Cache::get('support_email'),
            'supportPhone' => Cache::get('support_phone'),
        ]);
    }

    // Static banner photos: public/images/barangays/{slug}.jpg|jpeg|png|webp (and default.jpg).
    private function bannerPhotos(): array
    {
        $out = [];
        foreach (glob(public_path('images/barangays/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}'), GLOB_BRACE) ?: [] as $file) {
            $out[Str::slug(pathinfo($file, PATHINFO_FILENAME))] = asset('images/barangays/' . basename($file));
        }
        return $out;
    }

    // Counts + links for the landing page's barangay map.
    private function loadBarangayCounts(): array
    {
        return $this->safely(function () {
            $count = function ($model, bool $approved = false) {
                $q = $model::where('is_archived', false)->where('is_active', true)
                    ->whereNotNull('latitude')->whereNotNull('longitude');
                if ($approved) $q->where('status', 'approved');
                return $q->selectRaw('barangay_id, COUNT(*) as c')->groupBy('barangay_id')->pluck('c', 'barangay_id');
            };
            $spots = $count(TouristAttraction::class);
            $services = $count(Service::class, true);
            $products = $count(Product::class);

            $banners = $this->bannerPhotos();
            $rawImg = fn ($raw) => $raw ? (str_starts_with($raw, 'http') ? $raw : asset('storage/' . ltrim($raw, '/'))) : null;
            $spotRows = TouristAttraction::where('is_archived', false)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'image_url', 'barangay_id'])->groupBy('barangay_id');

            $barangays = Barangay::active()->ordered()->get()->map(fn ($b) => [
                'id'          => $b->id,
                'name'        => $b->name,
                'description' => ($d = ($b->description ?: config('barangay_bios.' . Str::slug($b->name)))) ? Str::limit((string) $d, 220) : null,
                'image'       => $banners[Str::slug($b->name)]
                                    ?? (optional(($spotRows[$b->id] ?? collect())->first(fn ($s) => !empty($s->image_url)))->image_url
                                        ? $rawImg(($spotRows[$b->id])->first(fn ($s) => !empty($s->image_url))->image_url) : null)
                                    ?? ($banners['default'] ?? null),
                'highlights'  => ($spotRows[$b->id] ?? collect())->take(3)->pluck('name')->values()->all(),
                'slug'     => Str::slug($b->name),
                'url'      => url('/barangays/' . Str::slug($b->name)),
                'spots'    => (int) ($spots[$b->id] ?? 0),
                'services' => (int) ($services[$b->id] ?? 0),
                'products' => (int) ($products[$b->id] ?? 0),
            ])->values()->all();

            return ['barangays' => $barangays];
        }, ['barangays' => []]);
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