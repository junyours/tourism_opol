<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class SlideshowController extends Controller
{
    private string $table = 'login_slides';

    // ── Admin: index ──────────────────────────────────────────

    public function index()
    {
        $webSlides = DB::table($this->table)
            ->where('platform', 'web')
            ->orderBy('sort_order', 'asc')
            ->get()
            ->map(function($slide) {
                $slide->image_url = $this->buildUrl($slide->image_url);
                return (array) $slide;
            })
            ->toArray();
            
        $mobileSlides = DB::table($this->table)
            ->where('platform', 'mobile')
            ->orderBy('sort_order', 'asc')
            ->get()
            ->map(function($slide) {
                $slide->image_url = $this->buildUrl($slide->image_url);
                return (array) $slide;
            })
            ->toArray();

        return view('admin.slideshow.index', compact('webSlides', 'mobileSlides'));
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

        $manager = new ImageManager(new Driver());
        $img     = $manager->read($file);
        
        if ($request->platform === 'mobile') {
            $img->scale(width: 1080, height: 1920);
        } else {
            $img->scale(width: 1920, height: 1080);
        }
        
        $imageContent = $img->toJpeg(85);
        $path         = Storage::disk('public')->put($fileName, $imageContent);
        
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

        foreach ($request->order as $index => $id) {
            DB::table($this->table)
                ->where('id', $id)
                ->update(['sort_order' => $index + 1]);
        }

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
        $slides = DB::table($this->table)
            ->where('platform', $platform)
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->select('id', 'title', 'subtitle', 'tag', 'image_url')
            ->get()
            ->map(function ($slide) {
                $slide->image_url = $this->buildUrl($slide->image_url);
                return $slide;
            });

        return response()->json($slides);
    }

    // ── Helper: build URL from relative or absolute ───────────

    private function buildUrl(string $imageUrl): string
    {
        if (str_starts_with($imageUrl, 'http')) {
            return $imageUrl;
        }

        // Use request host — auto-adapts to web and mobile IPs
        return request()->getSchemeAndHttpHost() . '/storage/' . $imageUrl;
    }
}