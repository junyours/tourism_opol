<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class SlideshowController extends Controller implements HasMiddleware
{
    // Any write (POST/PUT/DELETE) to this controller bumps a version number
    // that is part of every public-endpoint cache key, so the cached public
    // JSON (slides, highlights, music) is refreshed the moment an admin
    // changes anything — without having to remember a forget() in each of
    // the ~25 write methods.
    public static function middleware(): array
    {
        return [new Middleware(function ($request, $next) {
            $response = $next($request);
            if (!$request->isMethodSafe()) {
                Cache::forever('landing:ver', Str::random(8));
            }
            return $response;
        })];
    }

    // Public endpoints are hit by every landing-page visitor and every
    // mobile app launch, so their JSON is cached briefly. The key includes
    // the request host because buildUrl() bakes the host into media URLs.
    private function publicCache(string $name, \Closure $build)
    {
        $key = 'landing:' . Cache::get('landing:ver', '0') . ':' . $name . ':' . md5(request()->getSchemeAndHttpHost());
        return Cache::remember($key, 60, $build);
    }

    // One reused image manager; also makes sure big photos (up to 20 MB)
    // have enough memory to decode.
    private static ?ImageManager $manager = null;
    private static function imageManager(): ImageManager
    {
        $limit = ini_get('memory_limit');
        if ($limit !== '-1' && (int) $limit < 512 && str_ends_with(strtoupper($limit), 'M')) {
            @ini_set('memory_limit', '512M');
        }
        return self::$manager ??= new ImageManager(new Driver());
    }

    // Applies a drag-and-drop order in ONE statement instead of one UPDATE per row.
    private function applyOrder(string $table, array $ids): void
    {
        $ids = array_values(array_filter($ids, 'is_string'));
        if (!$ids) return;
        $cases = ''; $bind = [];
        foreach ($ids as $i => $id) { $cases .= ' WHEN ? THEN ?'; $bind[] = $id; $bind[] = $i + 1; }
        $in = implode(',', array_fill(0, count($ids), '?'));
        DB::update("UPDATE `{$table}` SET sort_order = CASE id{$cases} END WHERE id IN ({$in})", array_merge($bind, $ids));
    }

    private string $table = 'login_slides';
    // Separate table for the landing page's "Highlights" gallery — same
    // shape/pattern as login_slides (title, media, sort order, active
    // toggle, audit fields), plus a media_type distinguishing uploaded
    // images from external video links.
    private string $highlightsTable = 'landing_highlights';

    // Background Music reuses this same landing_highlights table —
    // section = 'music', media_type = 'audio' — rather than a dedicated
    // table. It needs no title/eyebrow/description columns beyond what
    // 'highlight' rows already use, and every existing column
    // (media_url, sort_order, is_active, audit fields) already covers
    // what a track needs. The one real behavioral difference from
    // Highlights: highlights can have MANY active rows at once (they
    // all show together in the carousel); music must have AT MOST ONE
    // active row at a time (only one track plays), so its own
    // "activate" method below deactivates every other music row in the
    // same call rather than toggling independently like
    // toggleHighlight() does.
    public const MAX_MUSIC_TRACKS = 10;
    public const MAX_MUSIC_FILE_KB = 10240; // 10MB

    // Public-facing section key -> DB discriminator value, covering ALL
    // 5 media-carrying contexts (Hero + the 4 optional section
    // backgrounds). Used by the media-library methods below. Sections
    // outside 'hero' also use the same map for updateSectionMedia — but
    // that method explicitly rejects 'hero' since it has its own
    // dedicated updateHero()/route.
    private array $mediaContexts = [
        'hero'         => 'hero',
        'events'       => 'events_bg',
        'about'        => 'about_bg',
        'highlights'   => 'highlights_bg',
        'spots'        => 'spots_bg',
        'get-app'      => 'appband_bg',
        'get-app-card' => 'appband_card_bg',
    ];

    // ── Admin: index ──────────────────────────────────────────

    public function index()
    {
        // Login slides: ONE query for both platforms.
        $allSlides = DB::table($this->table)->orderBy('sort_order', 'asc')->get()
            ->map(function ($slide) {
                $slide->image_url = $this->buildUrl($slide->image_url);
                return (array) $slide;
            });
        $webSlides    = $allSlides->where('platform', 'web')->values()->all();
        $mobileSlides = $allSlides->where('platform', 'mobile')->values()->all();

        // Every landing_highlights row the page needs (highlights, music,
        // hero, terrain cards and the section backgrounds) in ONE query,
        // then split by section in memory (was ~12 separate queries).
        $bgSections = collect($this->mediaContexts)->except('hero')->values()->all();
        $rows = DB::table($this->highlightsTable)
            ->whereIn('section', array_merge(['highlight', 'music', 'hero', 'terrain', 'news'], $bgSections))
            ->orderBy('sort_order', 'asc')
            ->get()
            ->groupBy('section');

        // buildUrl() already returns genuinely external links (starting
        // with 'http') unchanged, so it is safe on every media type.
        $withUrl = function ($item) {
            $item->display_url = $this->buildUrl($item->media_url);
            return (array) $item;
        };

        $highlights  = ($rows->get('highlight') ?? collect())->map($withUrl)->values()->all();
        $musicTracks = ($rows->get('music') ?? collect())->map($withUrl)->values()->all();
        $terrainCards = ($rows->get('terrain') ?? collect())->map(fn($c) => (array) $c)->values()->all();

        // News stories (section = 'news'), newest first — same order the public page uses.
        $newsItems = ($rows->get('news') ?? collect())
            ->sortByDesc('created_at')
            ->map(function ($item) {
                $item->display_url = $item->media_url ? $this->buildUrl($item->media_url) : null;
                return (array) $item;
            })->values()->all();

        // Single-row hero content.
        $hero = $rows->get('hero')?->first();
        if ($hero) {
            $hero = (array) $hero;
            // The shared table's column is 'description' — exposed as
            // 'subtitle', the name the admin form and landing page use.
            $hero['subtitle'] = $hero['description'];
            $hero['display_url'] = $hero['media_type'] === 'image' && $hero['media_url']
                ? $this->buildUrl($hero['media_url'])
                : $hero['media_url'];
        }

        // Optional background media + heading text for each section.
        // Missing rows resolve to 'none' so this never breaks the page.
        $sectionBackgrounds = [];
        foreach ($this->mediaContexts as $publicKey => $dbSection) {
            if ($publicKey === 'hero') continue;
            $row = $rows->get($dbSection)?->first();
            $mediaType = $row->media_type ?? 'none';
            $mediaUrl  = $row->media_url ?? null;
            $sectionBackgrounds[$publicKey] = [
                'media_type'      => $mediaType,
                'media_url'       => $mediaUrl,
                'display_url'     => $mediaType === 'image' && $mediaUrl ? $this->buildUrl($mediaUrl) : $mediaUrl,
                'eyebrow'         => $row->eyebrow ?? null,
                'title'           => $row->title ?? null,
                'description'     => $row->description ?? null,
                'updated_by_name' => $row->updated_by_name ?? null,
            ];
        }

        // Media library — every past local upload for all contexts in ONE
        // query (was one per context). The library only holds local
        // uploads, so every entry needs buildUrl().
        $libRows = DB::table('landing_media_library')
            ->whereIn('context', array_values($this->mediaContexts))
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('context');
        $mediaLibrary = [];
        foreach ($this->mediaContexts as $publicKey => $dbContext) {
            $mediaLibrary[$publicKey] = ($libRows->get($dbContext) ?? collect())->map($withUrl)->values()->all();
        }

        // QR preview for the Get-the-App link. The SVG only depends on the
        // URL, so it is generated once and cached instead of on every load.
        $appDownloadUrl = Cache::get('app_download_url') ?: url('/download');
        $appQrPreview = Cache::remember('app_qr_svg:' . md5($appDownloadUrl), 86400, function () use ($appDownloadUrl) {
            try {
                return 'data:image/svg+xml;base64,' . base64_encode(
                    \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(200)->margin(1)->errorCorrection('H')->generate($appDownloadUrl)
                );
            } catch (\Throwable $e) {
                return null; // not cached; the view shows a plain fallback
            }
        });

        $supportEmail = Cache::get('support_email');
        $supportPhone = Cache::get('support_phone');

        return view('admin.slideshow.index', compact('webSlides', 'mobileSlides', 'highlights', 'musicTracks', 'newsItems', 'hero', 'terrainCards', 'sectionBackgrounds', 'mediaLibrary', 'appDownloadUrl', 'appQrPreview', 'supportEmail', 'supportPhone'));
    }


    // ── Admin: store ──────────────────────────────────────────

    public function store(Request $request)
    {
        $request->validate([
            'platform' => 'required|in:web,mobile',
            'title'    => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'tag'      => 'nullable|string|max:100',
            'image'    => 'required|image|mimes:jpeg,jpg,png,webp|max:20480',
        ]);

        $file     = $request->file('image');
        $ext      = strtolower($file->getClientOriginalExtension());
        $fileName = 'slideshow/' . $request->platform . '-' . Str::uuid() . '.' . $ext;

        try {
            $manager = self::imageManager();
            $img     = $manager->read($file);

            if ($request->platform === 'mobile') {
                $img->scale(width: 1080, height: 1920);
            } else {
                $img->scale(width: 1920, height: 1080);
            }

            $imageContent = $img->toJpeg(85);
            $path         = Storage::disk('public')->put($fileName, $imageContent);
        } catch (\Throwable $e) {
            // Same class of issue as the highlights upload — a file can
            // pass the 'image' validation rule but still fail here.
            return back()->withErrors(['image' => 'This file could not be processed as an image. Please try a different photo.']);
        }

        if (!$path) {
            return back()->withErrors(['image' => 'Failed to upload image.']);
        }

        // Store only relative path
        $imageUrl     = $fileName;
        $maxSortOrder = DB::table($this->table)
            ->where('platform', $request->platform)
            ->max('sort_order') ?? 0;
        $sortOrder = $maxSortOrder + 1;

        $user  = auth()->user();
        $saved = DB::table($this->table)->insert([
            'id'              => (string) Str::uuid(),
            'platform'        => $request->platform,
            'title'           => $request->title,
            'subtitle'        => $request->subtitle,
            'tag'             => $request->tag,
            'image_url'       => $imageUrl,
            'sort_order'      => $sortOrder,
            'is_active'       => true,
            'created_by_id'   => $user->id,
            'created_by_name' => $user->full_name,
            'updated_by_id'   => $user->id,
            'updated_by_name' => $user->full_name,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        if (!$saved) {
            Storage::disk('public')->delete($fileName);
            return back()->withErrors(['image' => 'Image uploaded but record failed to save.']);
        }

        return back()
            ->with('success', 'Slide "' . $request->title . '" added to ' . ucfirst($request->platform) . ' slideshow!')
            ->with('active_tab', $request->platform);
    }

    // ── Admin: update ─────────────────────────────────────────

    public function update(Request $request, string $id)
    {
        $request->validate([
            'platform' => 'required|in:web,mobile',
            'title'    => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'tag'      => 'nullable|string|max:100',
        ]);

        $user = auth()->user();
        
        DB::table($this->table)
            ->where('id', $id)
            ->update([
                'title'           => $request->title,
                'subtitle'        => $request->subtitle,
                'tag'             => $request->tag,
                'updated_by_id'   => $user->id,
                'updated_by_name' => $user->full_name,
                'updated_at'      => now(),
            ]);

        return back()
            ->with('success', 'Slide updated.')
            ->with('active_tab', $request->platform);
    }

    // ── Admin: toggle ─────────────────────────────────────────

    public function toggle(Request $request, string $id)
    {
        $request->validate([
            'is_active' => 'required|boolean',
            'platform'  => 'required|in:web,mobile',
        ]);

        $user = auth()->user();
        
        DB::table($this->table)
            ->where('id', $id)
            ->update([
                'is_active'       => $request->boolean('is_active'),
                'updated_by_id'   => $user->id,
                'updated_by_name' => $user->full_name,
                'updated_at'      => now(),
            ]);

        return response()->json(['success' => true]);
    }

    // ── Admin: reorder ────────────────────────────────────────

    public function reorder(Request $request)
    {
        $request->validate([
            'platform' => 'required|in:web,mobile',
            'order'    => 'required|array',
            'order.*'  => 'string',
        ]);

        $this->applyOrder($this->table, $request->order);

        return response()->json(['success' => true]);
    }

    // ── Admin: delete ─────────────────────────────────────────

    public function destroy(Request $request, string $id)
    {
        $platform = $request->query('platform', 'web');

        $slide = DB::table($this->table)->where('id', $id)->first();
        
        if ($slide && $slide->image_url) {
            $path = str_starts_with($slide->image_url, 'http')
                ? str_replace('/storage/', '', parse_url($slide->image_url, PHP_URL_PATH))
                : $slide->image_url;
            Storage::disk('public')->delete($path);
        }

        DB::table($this->table)->where('id', $id)->delete();

        return back()
            ->with('success', 'Slide deleted.')
            ->with('active_tab', $platform);
    }

    // ═══════════════════════════════════════════════════════════
    //  Landing Page Highlights — mirrors the slide methods above,
    //  same conventions, targeting landing_highlights instead.
    // ═══════════════════════════════════════════════════════════

    // ── Admin: store highlight ─────────────────────────────────
    public function storeHighlight(Request $request)
    {
        $request->validate([
            'title'       => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'media_type'  => 'required|in:image,video',
            // Image required only when media_type=image; video_file
            // required only when media_type=video — validated below
            // rather than with required_if, so the error messaging can
            // stay specific to which one is actually missing.
            'image'       => 'nullable|image|mimes:jpeg,jpg,png,webp|max:20480',
            // Highlights-only limit: 250MB, paired with a 5-minute-max
            // client-side duration check (see validateVideoFile() /
            // HIGHLIGHT_MAX_VIDEO_MB & HIGHLIGHT_MAX_VIDEO_SECONDS in the
            // view) — deliberately more generous than Hero and the
            // section backgrounds (which stay at 50MB/90s, see
            // updateHero() and updateSectionMedia() below), since
            // Highlights entries are meant to support longer showcase
            // clips, not just short background loops.
            //
            // IMPORTANT — this Laravel-level rule is necessary but not
            // sufficient. PHP itself will reject anything bigger than
            // upload_max_filesize / post_max_size in php.ini *before*
            // this validation ever runs, and most web servers (nginx's
            // client_max_body_size, in particular) impose their own cap
            // in front of PHP too. Both need to be raised to 250M+ (e.g.
            // php.ini: upload_max_filesize=260M, post_max_size=260M,
            // max_execution_time/max_input_time raised as well for
            // slower connections; nginx: client_max_body_size 260M;)
            // or uploads at this size will fail with a generic
            // "file too large" error before reaching this controller
            // at all.
            'video_file'  => 'nullable|mimetypes:video/mp4,video/webm,video/quicktime|max:256000',
        ]);

        if ($request->media_type === 'image' && !$request->hasFile('image')) {
            return back()->withErrors(['image' => 'Please choose a photo to upload.'])->with('active_tab', 'landing');
        }
        if ($request->media_type === 'video' && !$request->hasFile('video_file')) {
            return back()->withErrors(['video_file' => 'Please upload a short clip.'])->with('active_tab', 'landing');
        }

        if ($request->media_type === 'image') {
            $file     = $request->file('image');
            $ext      = strtolower($file->getClientOriginalExtension());
            $fileName = 'landing-highlights/' . Str::uuid() . '.' . $ext;

            try {
                $manager = self::imageManager();
                $img     = $manager->read($file)->scale(width: 1600);
                $path    = Storage::disk('public')->put($fileName, $img->toJpeg(85));
            } catch (\Throwable $e) {
                // A file can pass the 'image' validation rule but still
                // fail here — truncated upload, unusual encoding,
                // corrupted file. Caught explicitly so this returns a
                // clean, specific error instead of a raw 500 crash.
                return back()->withErrors(['image' => 'This file could not be processed as an image. Please try a different photo.'])->with('active_tab', 'landing');
            }

            if (!$path) {
                return back()->withErrors(['image' => 'Failed to upload image.'])->with('active_tab', 'landing');
            }
            $mediaUrl = $fileName;
        } elseif ($request->hasFile('video_file')) {
            // Uploaded clip — stored as-is, no processing/transcoding.
            $videoFile = $request->file('video_file');
            $ext       = strtolower($videoFile->getClientOriginalExtension());
            $fileName  = Str::uuid() . '.' . $ext;

            try {
                // storeAs() streams the file to disk rather than
                // loading it fully into PHP memory first (which
                // file_get_contents() would do) — meaningful for a
                // file that can now be up to 250MB.
                $path = $videoFile->storeAs('landing-highlights', 'video-' . $fileName, 'public');
            } catch (\Throwable $e) {
                return back()->withErrors(['video_file' => 'This video could not be uploaded. Please try a different file.'])->with('active_tab', 'landing');
            }

            if (!$path) {
                return back()->withErrors(['video_file' => 'Failed to upload video clip.'])->with('active_tab', 'landing');
            }
            $mediaUrl = $path;
        }

        $maxSortOrder = DB::table($this->highlightsTable)->where('section', 'highlight')->max('sort_order') ?? 0;
        $user = auth()->user();

        $saved = DB::table($this->highlightsTable)->insert([
            'id'              => (string) Str::uuid(),
            'section'         => 'highlight',
            'title'           => $request->title,
            'description'     => $request->description,
            'media_type'      => $request->media_type,
            'media_url'       => $mediaUrl,
            'sort_order'      => $maxSortOrder + 1,
            'is_active'       => true,
            'created_by_id'   => $user->id,
            'created_by_name' => $user->full_name,
            'updated_by_id'   => $user->id,
            'updated_by_name' => $user->full_name,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        if (!$saved) {
            if ($request->media_type === 'image') {
                Storage::disk('public')->delete($mediaUrl);
            }
            return back()->withErrors(['title' => 'Upload succeeded but the entry failed to save.'])->with('active_tab', 'landing');
        }

        return back()
            ->with('success', 'Highlight "' . $request->title . '" added to the landing page.')
            ->with('active_tab', 'landing');
    }

    // ── Admin: update highlight ────────────────────────────────
    public function updateHighlight(Request $request, string $id)
    {
        $request->validate([
            'title'       => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();

        DB::table($this->highlightsTable)
            ->where('id', $id)
            ->update([
                'title'           => $request->title,
                'description'     => $request->description,
                'updated_by_id'   => $user->id,
                'updated_by_name' => $user->full_name,
                'updated_at'      => now(),
            ]);

        return back()
            ->with('success', 'Highlight updated.')
            ->with('active_tab', 'landing');
    }

    // ── Admin: toggle highlight ─────────────────────────────────
    public function toggleHighlight(Request $request, string $id)
    {
        $request->validate(['is_active' => 'required|boolean']);

        $user = auth()->user();

        DB::table($this->highlightsTable)
            ->where('id', $id)
            ->update([
                'is_active'       => $request->boolean('is_active'),
                'updated_by_id'   => $user->id,
                'updated_by_name' => $user->full_name,
                'updated_at'      => now(),
            ]);

        return response()->json(['success' => true]);
    }

    // ── Admin: reorder highlights ───────────────────────────────
    public function reorderHighlights(Request $request)
    {
        $request->validate([
            'order'   => 'required|array',
            'order.*' => 'string',
        ]);

        $this->applyOrder($this->highlightsTable, $request->order);

        return response()->json(['success' => true]);
    }

    // ── Admin: delete highlight ──────────────────────────────────
    public function destroyHighlight(string $id)
    {
        $item = DB::table($this->highlightsTable)->where('id', $id)->first();

        if ($item && $item->media_type === 'image' && $item->media_url) {
            $path = str_starts_with($item->media_url, 'http')
                ? str_replace('/storage/', '', parse_url($item->media_url, PHP_URL_PATH))
                : $item->media_url;
            Storage::disk('public')->delete($path);
        }

        DB::table($this->highlightsTable)->where('id', $id)->delete();

        return back()
            ->with('success', 'Highlight deleted.')
            ->with('active_tab', 'landing');
    }

    // ── Public: highlights for the landing page itself ──────────
    public function publicHighlights()
    {
        $highlights = $this->publicCache('highlights', fn() => DB::table($this->highlightsTable)
            ->where('section', 'highlight')
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->get()
            ->map(function ($item) {
                // buildUrl() safely handles both cases: a genuine
                // external link (YouTube/Vimeo, starts with 'http') is
                // returned completely unchanged, while a local upload's
                // bare relative path gets the host + /storage/ prefix
                // it needs to actually be playable. This used to only
                // run for images — an uploaded (not linked) highlight
                // video was left as a raw relative path like
                // 'landing-highlights/video-x.mp4', which the browser
                // can't resolve into anything playable. That broken/
                // unloadable video is what breaks the native player's
                // controls on the public page: with no real duration or
                // media info ever loading, the browser can't offer a
                // working seek bar, and in some browsers the whole
                // control bar (including mute) ends up unresponsive too.
                $item->display_url = $this->buildUrl($item->media_url);
                return $item;
            }));

        return response()->json($highlights);
    }

    // ═══════════════════════════════════════════════════════════
    //  Background Music — up to 10 uploaded MP3 tracks, at most
    //  one marked active at a time (the one that plays on the
    //  public landing page). Same table/conventions as Highlights
    //  above (section='music', media_type='audio'), except for the
    //  single-active-track switching logic, which has no equivalent
    //  in the Highlights methods since those allow many active rows
    //  at once.
    // ═══════════════════════════════════════════════════════════

    // ── Admin: upload a new track ────────────────────────────────
    public function storeMusic(Request $request)
    {
        $request->validate([
            'title' => 'nullable|string|max:255',
            // 'mimetypes' inspects the file's REAL content via PHP's
            // fileinfo/finfo extension — not the client-supplied
            // filename or Content-Type header, both of which are
            // trivial to spoof (renaming a .php or .exe to
            // "song.mp3" does not change what 'mimetypes' detects).
            // 'mimes:mp3' is kept alongside as a second, independent
            // check on the actual file extension, so a file must pass
            // BOTH the real-content check and a sane extension before
            // being accepted at all. This is the actual "file
            // detection to prevent unnecessary file injection"
            // safeguard — deliberately two layers rather than trusting
            // either alone.
            'audio' => 'required|file|mimetypes:audio/mpeg,audio/mp3|mimes:mp3|max:' . self::MAX_MUSIC_FILE_KB,
        ], [
            'audio.mimetypes' => 'That file was not detected as a real MP3 — only actual MP3 audio files are accepted.',
            'audio.mimes'     => 'Only .mp3 files are accepted.',
            'audio.max'       => 'That file is larger than the 10MB limit for a track.',
        ]);

        $currentCount = DB::table($this->highlightsTable)->where('section', 'music')->count();
        if ($currentCount >= self::MAX_MUSIC_TRACKS) {
            return back()->withErrors(['audio' => 'You already have ' . self::MAX_MUSIC_TRACKS . ' tracks — delete one before adding another.'])->with('active_tab', 'landing');
        }

        $file = $request->file('audio');

        // Defense-in-depth beyond the validation rule above: re-checks
        // the actual file's detected MIME type directly via finfo on
        // the real bytes now sitting on disk (validation already ran
        // against the temp upload — this confirms the same thing a
        // second time, independent of Laravel's own validator
        // internals, immediately before this file becomes something
        // every visitor to the public landing page will fetch and
        // play).
        $realMime = finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file->getRealPath());
        if (!in_array($realMime, ['audio/mpeg', 'audio/mp3'], true)) {
            return back()->withErrors(['audio' => 'That file could not be verified as a real MP3 file.'])->with('active_tab', 'landing');
        }

        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $fileName     = 'landing-music/' . Str::uuid() . '.mp3';

        try {
            $path = $file->storeAs('landing-music', basename($fileName), 'public');
        } catch (\Throwable $e) {
            return back()->withErrors(['audio' => 'This file could not be uploaded. Please try again.'])->with('active_tab', 'landing');
        }

        if (!$path) {
            return back()->withErrors(['audio' => 'Failed to upload the track.'])->with('active_tab', 'landing');
        }

        $maxSortOrder = DB::table($this->highlightsTable)->where('section', 'music')->max('sort_order') ?? 0;
        $user = auth()->user();

        // New tracks start inactive — uploading a track is not the
        // same decision as choosing to play it on the live site. The
        // admin explicitly picks which one plays via setActiveMusic()
        // below, same separation of concerns as an attraction being
        // uploaded vs. an admin later choosing to feature it.
        $saved = DB::table($this->highlightsTable)->insert([
            'id'              => (string) Str::uuid(),
            'section'         => 'music',
            'title'           => $request->filled('title') ? $request->title : $originalName,
            'media_type'      => 'audio',
            'media_url'       => $path,
            'sort_order'      => $maxSortOrder + 1,
            'is_active'       => false,
            'created_by_id'   => $user->id,
            'created_by_name' => $user->full_name,
            'updated_by_id'   => $user->id,
            'updated_by_name' => $user->full_name,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        if (!$saved) {
            Storage::disk('public')->delete($path);
            return back()->withErrors(['title' => 'Upload succeeded but the entry failed to save.'])->with('active_tab', 'landing');
        }

        return back()
            ->with('success', 'Track uploaded. Select "Set as Playing" to make it the site\'s background music.')
            ->with('active_tab', 'landing');
    }

    // ── Admin: rename a track ─────────────────────────────────────
    public function updateMusic(Request $request, string $id)
    {
        $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $user = auth()->user();

        DB::table($this->highlightsTable)
            ->where('id', $id)
            ->where('section', 'music')
            ->update([
                'title'           => $request->title,
                'updated_by_id'   => $user->id,
                'updated_by_name' => $user->full_name,
                'updated_at'      => now(),
            ]);

        return back()->with('success', 'Track renamed.')->with('active_tab', 'landing');
    }

    // ── Admin: make this the ONE track that plays on the landing page ──
    // Deliberately NOT a toggle like toggleHighlight() — highlights can
    // have many active rows at once (they all show together in the
    // carousel); music must have at most one, since only one track can
    // actually play. Setting one active always means every OTHER music
    // row becomes inactive in the same request, atomically, so the
    // table can never end up with two rows both marked active.
    public function setActiveMusic(string $id)
    {
        $track = DB::table($this->highlightsTable)->where('id', $id)->where('section', 'music')->first();
        if (!$track) {
            return response()->json(['success' => false, 'message' => 'Track not found.'], 404);
        }

        $user = auth()->user();

        DB::transaction(function () use ($id, $user) {
            DB::table($this->highlightsTable)
                ->where('section', 'music')
                ->where('id', '!=', $id)
                ->update(['is_active' => false, 'updated_at' => now()]);

            DB::table($this->highlightsTable)
                ->where('id', $id)
                ->update([
                    'is_active'       => true,
                    'updated_by_id'   => $user->id,
                    'updated_by_name' => $user->full_name,
                    'updated_at'      => now(),
                ]);
        });

        // The client reloads the page after this call (fetch -> reload,
        // not a form redirect), so flash the tab here — without it the
        // reload falls back to the default 'web' tab. Flash data lives
        // for exactly the next request, which is that reload.
        session()->flash('active_tab', 'landing');

        return response()->json(['success' => true]);
    }

    // ── Admin: turn off background music entirely (no track active) ──
    // Distinct from setActiveMusic() — lets the admin silence the site
    // without having to pick a different track or delete anything.
    public function deactivateMusic()
    {
        DB::table($this->highlightsTable)
            ->where('section', 'music')
            ->update(['is_active' => false, 'updated_at' => now()]);

        // Same reason as setActiveMusic() above.
        session()->flash('active_tab', 'landing');

        return response()->json(['success' => true]);
    }

    // ── Admin: delete a track ─────────────────────────────────────
    public function destroyMusic(string $id)
    {
        $track = DB::table($this->highlightsTable)->where('id', $id)->where('section', 'music')->first();

        if ($track && $track->media_url) {
            Storage::disk('public')->delete($track->media_url);
        }

        DB::table($this->highlightsTable)->where('id', $id)->where('section', 'music')->delete();

        return back()->with('success', 'Track deleted.')->with('active_tab', 'landing');
    }

    // ── Public: the one active track, for the landing page's player ──
    // Returns null (not a 404) when nothing is active, so the frontend
    // can distinguish "no music configured" from a genuine error and
    // just render with the speaker button hidden / no audio element.
    public function publicMusic()
    {
        $payload = $this->publicCache('music', function () {
            $track = DB::table($this->highlightsTable)
                ->where('section', 'music')
                ->where('is_active', true)
                ->first();

            if (!$track) {
                return ['track' => null];
            }

            return [
                'track' => [
                    'id'    => $track->id,
                    'title' => $track->title,
                    'url'   => $this->buildUrl($track->media_url),
                ],
            ];
        });

        return response()->json($payload);
    }

    // ── Public API ────────────────────────────────────────────

    public function publicWebSlides()
    {
        return $this->publicSlides('web');
    }

    public function publicMobileSlides()
    {
        return $this->publicSlides('mobile');
    }

    private function publicSlides(string $platform)
    {
        $slides = $this->publicCache('slides:' . $platform, fn() => DB::table($this->table)
            ->where('platform', $platform)
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->select('id', 'title', 'subtitle', 'tag', 'image_url')
            ->get()
            ->map(function ($slide) {
                $slide->image_url = $this->buildUrl($slide->image_url);
                return $slide;
            }));

        return response()->json($slides);
    }

    // ═══════════════════════════════════════════════════════════
    //  Landing Page — Hero & Terrain Cards
    // ═══════════════════════════════════════════════════════════

    // ── Admin: update hero ──────────────────────────────────────
    // Single row, so this is always an update, never a create — the row
    // is seeded once by the migration and never deleted.
    public function updateHero(Request $request)
    {
        $request->validate([
            'eyebrow'    => 'nullable|string|max:255',
            'title'      => 'required|string|max:255',
            'subtitle'   => 'nullable|string|max:1000',
            'media_type' => 'required|in:none,image,video',
            'image'      => 'nullable|image|mimes:jpeg,jpg,png,webp|max:20480',
            // 50MB cap, paired with a 90-second-max client-side duration
            // check — unchanged; the raised 250MB/5-minute limit applies
            // only to the Highlights Gallery (see storeHighlight()).
            'video_file' => 'nullable|mimetypes:video/mp4,video/webm,video/quicktime|max:51200',
        ]);

        $update = [
            'eyebrow'     => $request->eyebrow,
            'title'       => $request->title,
            'description' => $request->subtitle, // 'subtitle' is the Hero-facing name; the shared table's actual column is 'description'
            'media_type'  => $request->media_type,
        ];

        if ($request->media_type === 'image' && $request->hasFile('image')) {
            $file     = $request->file('image');
            $ext      = strtolower($file->getClientOriginalExtension());
            $fileName = 'landing-hero/' . Str::uuid() . '.' . $ext;

            try {
                $manager = self::imageManager();
                $img     = $manager->read($file)->scale(width: 2400);
                $path    = Storage::disk('public')->put($fileName, $img->toJpeg(85));
            } catch (\Throwable $e) {
                return back()->withErrors(['image' => 'This file could not be processed as an image. Please try a different photo.'])->with('active_tab', 'landing');
            }

            if (!$path) {
                return back()->withErrors(['image' => 'Failed to upload image.'])->with('active_tab', 'landing');
            }
            $update['media_url'] = $fileName;
            $this->addToLibrary('hero', 'image', $fileName, $file->getClientOriginalName());
        } elseif ($request->media_type === 'video') {
            if ($request->hasFile('video_file')) {
                $videoFile = $request->file('video_file');
                $ext       = strtolower($videoFile->getClientOriginalExtension());
                $fileName  = Str::uuid() . '.' . $ext;

                try {
                    $path = $videoFile->storeAs('landing-hero', 'video-' . $fileName, 'public');
                } catch (\Throwable $e) {
                    return back()->withErrors(['video_file' => 'This video could not be uploaded. Please try a different file.'])->with('active_tab', 'landing');
                }

                if (!$path) {
                    return back()->withErrors(['video_file' => 'Failed to upload video clip.'])->with('active_tab', 'landing');
                }
                $update['media_url'] = $path;
                $this->addToLibrary('hero', 'video', $path, $videoFile->getClientOriginalName());
            } else {
                // No new clip attached — this used to always block the
                // save (even for plain title/text edits) unless a fresh
                // video was re-uploaded every time. Now it only blocks
                // when there's genuinely no existing video to fall back
                // on; otherwise $update simply omits 'media_url', so the
                // save proceeds and the current clip is left untouched —
                // the same behavior the image branch already had.
                $hasExistingVideo = DB::table($this->highlightsTable)->where('section', 'hero')->value('media_url');
                if (!$hasExistingVideo) {
                    return back()->withErrors(['video_file' => 'Please upload a short clip.'])->with('active_tab', 'landing');
                }
            }
        } elseif ($request->media_type === 'none') {
            $update['media_url'] = null;
        }
        // If media_type is image/video but no NEW file/url was submitted
        // (admin only changed the title, say), the existing media_url is
        // left untouched — $update simply doesn't include that key.

        $user = auth()->user();
        $update['updated_by_id']   = $user->id;
        $update['updated_by_name'] = $user->full_name;

        DB::table($this->highlightsTable)->where('section', 'hero')->limit(1)->update($update);

        return back()->with('success', 'Hero section updated.')->with('active_tab', 'landing');
    }

    // ── Admin: update one terrain card ───────────────────────────
    // No create/delete — always exactly 3 cards (Coastal/Plains/
    // Hinterland), matching the fixed 3-terrain concept the whole
    // "About" section is built around. Only title/description editable.
    public function updateTerrainCard(Request $request, string $id)
    {
        $request->validate([
            'title'       => 'required|string|max:100',
            'description' => 'required|string|max:300',
        ]);

        $user = auth()->user();

        DB::table($this->highlightsTable)
            ->where('id', $id)
            ->where('section', 'terrain')
            ->update([
                'title'           => $request->title,
                'description'     => $request->description,
                'updated_by_id'   => $user->id,
                'updated_by_name' => $user->full_name,
                'updated_at'      => now(),
            ]);

        return back()->with('success', 'Terrain card updated.')->with('active_tab', 'landing');
    }

    // ── Admin: update a section's optional background media ─────
    // Generic handler covering About / Highlights / Spots / Get the App
    // — identical shape to updateHero minus the title/eyebrow fields
    // these sections don't have, so one method replaces four
    // near-duplicate copies. $section is validated against the known
    // whitelist before touching the DB.
    //
    // NOTE: this handles the Highlights *section background* picker
    // (the optional photo/video shown behind the gallery), which is
    // separate from the individual Highlight gallery *items* uploaded
    // via storeHighlight() above. Only the latter got the 250MB/5-minute
    // limit increase — this background picker intentionally stays at
    // the same 50MB/90s cap as Hero and the other section backgrounds.
    public function updateSectionMedia(Request $request, string $section)
    {
        if (!array_key_exists($section, $this->mediaContexts) || $section === 'hero') {
            abort(404);
        }
        $dbSection = $this->mediaContexts[$section];

        $request->validate([
            'eyebrow'    => 'nullable|string|max:255',
            'title'      => 'nullable|string|max:255',
            'description'=> 'nullable|string|max:2000',
            'media_type' => 'required|in:none,image,video',
            'image'      => 'nullable|image|mimes:jpeg,jpg,png,webp|max:20480',
            // 50MB cap, paired with a 90-second-max client-side duration
            // check — applies to all 4 section backgrounds, including
            // 'highlights' (the gallery's own background picker, not
            // its individual items — see the note above).
            'video_file' => 'nullable|mimetypes:video/mp4,video/webm,video/quicktime|max:51200',
        ]);

        // landing_highlights.title has a NOT NULL constraint at the DB
        // level — writing an empty field as null fails outright rather
        // than falling back to a default. So instead of always writing
        // these 3 fields, they're only included in $update when the
        // admin actually filled them in — a blank field is simply left
        // out of the UPDATE entirely, leaving whatever's already stored
        // (or the template's own default, if nothing was ever saved)
        // untouched rather than overwriting it with an invalid null.
        $update = ['media_type' => $request->media_type];
        if ($request->filled('eyebrow'))    $update['eyebrow']    = $request->eyebrow;
        if ($request->filled('title'))      $update['title']      = $request->title;
        // Description can be cleared on purpose: an empty box is saved as ''
        // (not null, so it can't trip a NOT NULL column) and the landing page
        // then treats it as "no sub text".
        if ($request->has('description'))   $update['description']= (string) $request->description;

        if ($request->media_type === 'image' && $request->hasFile('image')) {
            $file     = $request->file('image');
            $ext      = strtolower($file->getClientOriginalExtension());
            $fileName = 'landing-sections/' . $section . '-' . Str::uuid() . '.' . $ext;

            try {
                $manager = self::imageManager();
                $img     = $manager->read($file)->scale(width: 2400);
                $path    = Storage::disk('public')->put($fileName, $img->toJpeg(85));
            } catch (\Throwable $e) {
                return back()->withErrors(['image' => 'This file could not be processed as an image. Please try a different photo.'])->with('active_tab', 'landing');
            }

            if (!$path) {
                return back()->withErrors(['image' => 'Failed to upload image.'])->with('active_tab', 'landing');
            }
            $update['media_url'] = $fileName;
            $this->addToLibrary($dbSection, 'image', $fileName, $file->getClientOriginalName());
        } elseif ($request->media_type === 'video') {
            if ($request->hasFile('video_file')) {
                $videoFile = $request->file('video_file');
                $ext       = strtolower($videoFile->getClientOriginalExtension());
                $fileName  = Str::uuid() . '.' . $ext;

                try {
                    $path = $videoFile->storeAs('landing-sections', $section . '-video-' . $fileName, 'public');
                } catch (\Throwable $e) {
                    return back()->withErrors(['video_file' => 'This video could not be uploaded. Please try a different file.'])->with('active_tab', 'landing');
                }

                if (!$path) {
                    return back()->withErrors(['video_file' => 'Failed to upload video clip.'])->with('active_tab', 'landing');
                }
                $update['media_url'] = $path;
                $this->addToLibrary($dbSection, 'video', $path, $videoFile->getClientOriginalName());
            } else {
                // Same fix as updateHero() above — only block the save
                // when there's no existing video already stored for this
                // section; otherwise let title/eyebrow/description edits
                // through without forcing a re-upload.
                $hasExistingVideo = DB::table($this->highlightsTable)->where('section', $dbSection)->value('media_url');
                if (!$hasExistingVideo) {
                    return back()->withErrors(['video_file' => 'Please upload a short clip.'])->with('active_tab', 'landing');
                }
            }
        } elseif ($request->media_type === 'none') {
            $update['media_url'] = null;
        }
        // If media_type is image/video but no NEW file/url was submitted,
        // the existing media_url is left untouched, same as updateHero.

        $user = auth()->user();
        $update['updated_by_id']   = $user->id;
        $update['updated_by_name'] = $user->full_name;
        $update['updated_at']      = now();

        // The row should already exist from the seed migration, but
        // insert-if-missing as a safety net rather than a hard failure.
        $exists = DB::table($this->highlightsTable)->where('section', $dbSection)->exists();
        if ($exists) {
            DB::table($this->highlightsTable)->where('section', $dbSection)->limit(1)->update($update);
        } else {
            DB::table($this->highlightsTable)->insert(array_merge($update, [
                'id'              => (string) Str::uuid(),
                'section'         => $dbSection,
                'title'           => '',
                'sort_order'      => 0,
                'is_active'       => true,
                'created_by_id'   => $user->id,
                'created_by_name' => $user->full_name,
                'created_at'      => now(),
            ]));
        }

        $label = ucfirst(str_replace('-', ' ', $section));
        return back()->with('success', $label . ' background updated.')->with('active_tab', 'landing');
    }

    // ═══════════════════════════════════════════════════════════
    //  Media Library — tracks every locally-uploaded file across
    //  Hero + the 4 section backgrounds, so replacing one no longer
    //  just orphans the old file on disk. Old uploads stay listed
    //  here until explicitly reused or deleted.
    // ═══════════════════════════════════════════════════════════

    // Called after every successful local file upload (never for
    // external video links — nothing to track/clean up for those,
    // since there's no file of ours sitting on disk).
    private function addToLibrary(string $dbContext, string $mediaType, string $mediaUrl, ?string $originalFilename): void
    {
        if (str_starts_with($mediaUrl, 'http')) return;

        $user = auth()->user();
        DB::table('landing_media_library')->insert([
            'id'                => (string) Str::uuid(),
            'context'           => $dbContext,
            'media_type'        => $mediaType,
            'media_url'         => $mediaUrl,
            'original_filename' => $originalFilename,
            'created_by_id'     => $user->id,
            'created_by_name'   => $user->full_name,
            'created_at'        => now(),
        ]);
    }

    // ── Admin: point a section back at a previously-uploaded asset ──
    public function useLibraryAsset(string $context, string $assetId)
    {
        if (!array_key_exists($context, $this->mediaContexts)) {
            abort(404);
        }
        $dbContext = $this->mediaContexts[$context];

        $asset = DB::table('landing_media_library')->where('id', $assetId)->where('context', $dbContext)->first();
        if (!$asset) {
            return back()->withErrors(['media' => 'That item no longer exists.'])->with('active_tab', 'landing');
        }

        $user = auth()->user();
        $update = [
            'media_type'      => $asset->media_type,
            'media_url'       => $asset->media_url,
            'updated_by_id'   => $user->id,
            'updated_by_name' => $user->full_name,
            'updated_at'      => now(),
        ];

        DB::table($this->highlightsTable)->where('section', $dbContext)->limit(1)->update($update);

        return back()->with('success', 'Now using that item.')->with('active_tab', 'landing');
    }

    // ── Admin: permanently delete a library asset (DB row + disk file) ──
    public function deleteLibraryAsset(string $context, string $assetId)
    {
        if (!array_key_exists($context, $this->mediaContexts)) {
            abort(404);
        }
        $dbContext = $this->mediaContexts[$context];

        $asset = DB::table('landing_media_library')->where('id', $assetId)->where('context', $dbContext)->first();
        if (!$asset) {
            return back()->with('success', 'Already removed.')->with('active_tab', 'landing');
        }

        // If this asset is the one currently active for its section,
        // reset that section back to text-only rather than leaving it
        // pointing at a file that's about to be deleted from disk.
        $current = DB::table($this->highlightsTable)->where('section', $dbContext)->first();
        if ($current && $current->media_url === $asset->media_url) {
            DB::table($this->highlightsTable)->where('section', $dbContext)->limit(1)->update([
                'media_type' => 'none',
                'media_url'  => null,
                'updated_at' => now(),
            ]);
        }

        Storage::disk('public')->delete($asset->media_url);
        DB::table('landing_media_library')->where('id', $assetId)->delete();

        return back()->with('success', 'Deleted from the media library.')->with('active_tab', 'landing');
    }

    // ═══════════════════════════════════════════════════════════
    //  News — stories shown in the landing page's "News Updates"
    //  section and on /news and /news/{id}. Same landing_highlights
    //  table as everything else (section = 'news'):
    //    title -> headline        eyebrow     -> small tag ("Featured news")
    //    description -> story     media_url   -> optional photo
    //    created_at -> the date shown on the page (admin can set it)
    //  Newest story is the featured one. Saving any of these bumps
    //  'landing:ver' (see middleware at the top), so the site updates
    //  immediately.
    // ═══════════════════════════════════════════════════════════

    private function saveNewsPhoto(Request $request): ?string
    {
        if (!$request->hasFile('image')) return null;
        $file     = $request->file('image');
        $fileName = 'landing-news/' . Str::uuid() . '.jpg';
        $img      = self::imageManager()->read($file)->scale(width: 1600);
        Storage::disk('public')->put($fileName, $img->toJpeg(85));
        return $fileName;
    }

    private function deleteNewsPhoto(?string $path): void
    {
        if ($path && !str_starts_with($path, 'http')) {
            Storage::disk('public')->delete($path);
        }
    }

    // ── Admin: add a story ──────────────────────────────────────
    public function storeNews(Request $request)
    {
        $request->validate([
            'title'        => 'required|string|max:255',
            'eyebrow'      => 'nullable|string|max:100',
            'description'  => 'required|string|max:4000',
            'published_at' => 'nullable|date',
            'image'        => 'nullable|image|mimes:jpeg,jpg,png,webp|max:20480',
        ]);

        try {
            $mediaUrl = $this->saveNewsPhoto($request);
        } catch (\Throwable $e) {
            return back()->withErrors(['image' => 'This file could not be processed as an image. Please try a different photo.'])->withInput()->with('active_tab', 'landing');
        }

        $user = auth()->user();
        $date = $request->filled('published_at') ? \Illuminate\Support\Carbon::parse($request->published_at)->setTimeFrom(now()) : now();

        $saved = DB::table($this->highlightsTable)->insert([
            'id'              => (string) Str::uuid(),
            'section'         => 'news',
            'eyebrow'         => $request->eyebrow,
            'title'           => $request->title,
            'description'     => $request->description,
            'media_type'      => $mediaUrl ? 'image' : 'none',
            'media_url'       => $mediaUrl,
            'sort_order'      => 0,
            'is_active'       => true,
            'created_by_id'   => $user->id,
            'created_by_name' => $user->full_name,
            'updated_by_id'   => $user->id,
            'updated_by_name' => $user->full_name,
            'created_at'      => $date,
            'updated_at'      => now(),
        ]);

        if (!$saved) {
            $this->deleteNewsPhoto($mediaUrl);
            return back()->withErrors(['title' => 'The story failed to save.'])->withInput()->with('active_tab', 'landing');
        }

        return back()->with('success', 'News story "' . $request->title . '" published.')->with('active_tab', 'landing');
    }

    // ── Admin: edit a story (text, date, optionally replace/remove the photo) ──
    public function updateNews(Request $request, string $id)
    {
        $request->validate([
            'title'        => 'required|string|max:255',
            'eyebrow'      => 'nullable|string|max:100',
            'description'  => 'required|string|max:4000',
            'published_at' => 'nullable|date',
            'image'        => 'nullable|image|mimes:jpeg,jpg,png,webp|max:20480',
        ]);

        $story = DB::table($this->highlightsTable)->where('id', $id)->where('section', 'news')->first();
        if (!$story) {
            return back()->withErrors(['title' => 'That story no longer exists.'])->with('active_tab', 'landing');
        }

        $user   = auth()->user();
        $update = [
            'eyebrow'         => $request->eyebrow,
            'title'           => $request->title,
            'description'     => $request->description,
            'updated_by_id'   => $user->id,
            'updated_by_name' => $user->full_name,
            'updated_at'      => now(),
        ];
        if ($request->filled('published_at')) {
            $update['created_at'] = \Illuminate\Support\Carbon::parse($request->published_at)->setTimeFrom(now());
        }

        $oldPhoto = $story->media_url;
        if ($request->hasFile('image')) {
            try {
                $new = $this->saveNewsPhoto($request);
            } catch (\Throwable $e) {
                return back()->withErrors(['image' => 'This file could not be processed as an image. Please try a different photo.'])->with('active_tab', 'landing');
            }
            $update['media_type'] = 'image';
            $update['media_url']  = $new;
            $this->deleteNewsPhoto($oldPhoto);
        } elseif ($request->boolean('remove_image')) {
            $update['media_type'] = 'none';
            $update['media_url']  = null;
            $this->deleteNewsPhoto($oldPhoto);
        }

        DB::table($this->highlightsTable)->where('id', $id)->where('section', 'news')->update($update);

        return back()->with('success', 'News story updated.')->with('active_tab', 'landing');
    }

    // ── Admin: show/hide a story on the site ─────────────────────
    public function toggleNews(Request $request, string $id)
    {
        $request->validate(['is_active' => 'required|boolean']);
        $user = auth()->user();

        DB::table($this->highlightsTable)
            ->where('id', $id)->where('section', 'news')
            ->update([
                'is_active'       => $request->boolean('is_active'),
                'updated_by_id'   => $user->id,
                'updated_by_name' => $user->full_name,
                'updated_at'      => now(),
            ]);

        return response()->json(['success' => true]);
    }

    // ── Admin: delete a story (row + photo on disk) ──────────────
    public function destroyNews(string $id)
    {
        $story = DB::table($this->highlightsTable)->where('id', $id)->where('section', 'news')->first();
        if ($story) {
            $this->deleteNewsPhoto($story->media_url);
            DB::table($this->highlightsTable)->where('id', $id)->where('section', 'news')->delete();
        }

        return back()->with('success', 'News story deleted.')->with('active_tab', 'landing');
    }

    // ── Helper: build URL from relative or absolute ───────────

    private function buildUrl(string $imageUrl): string
    {
        if (str_starts_with($imageUrl, 'http')) {
            return $imageUrl;
        }

        // Uploaded mp3 tracks are served straight from /storage/ like
        // images — no special route, so playback never depends on
        // anything beyond the storage symlink. Seeking under
        // php artisan serve (which gives /storage/ files no Range
        // support) is handled client-side in the admin view instead:
        // the mini-bar swaps each track to a blob: URL on first play.

        // Video files go through the Range-capable /media/... route
        // (same one landingpage_index.blade.php's $videoUrl helper uses).
        if (preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $imageUrl)) {
            return request()->getSchemeAndHttpHost() . '/media/' . $imageUrl;
        }

        // Use request host — auto-adapts to web and mobile IPs
        return request()->getSchemeAndHttpHost() . '/storage/' . $imageUrl;
    }

    // ── Admin: App download link (drives the Get the App QR code) ──
    // Stored via Cache::forever, same lightweight pattern as the
    // check-in device-lock toggle — a single setting value doesn't
    // need a dedicated migration/column.
    public function updateAppDownloadUrl(Request $request)
    {
        $request->validate([
            'url' => 'required|url|max:500',
        ]);

        Cache::forever('app_download_url', $request->url);

        return back()->with('success', 'App download link updated.')->with('active_tab', 'landing');
    }

    // ── Admin: Footer support contact (email/phone) ──
    // Same Cache::forever pattern as the app download link above — both
    // fields optional, either can be cleared by submitting it blank.
    public function updateSupportContact(Request $request)
    {
        $request->validate([
            'support_email' => 'nullable|email|max:255',
            'support_phone' => 'nullable|string|max:50',
        ]);

        if ($request->filled('support_email')) {
            Cache::forever('support_email', $request->support_email);
        } else {
            Cache::forget('support_email');
        }

        if ($request->filled('support_phone')) {
            Cache::forever('support_phone', $request->support_phone);
        } else {
            Cache::forget('support_phone');
        }

        return back()->with('success', 'Support contact details updated.')->with('active_tab', 'landing');
    }
}