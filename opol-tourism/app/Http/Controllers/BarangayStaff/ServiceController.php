<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Category;
use App\Services\SupabaseStorageService;
use App\Support\UnavailableNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ServiceController extends Controller
{
    protected $storage;

    public function __construct(SupabaseStorageService $storage)
    {
        $this->storage = $storage;
    }

    public function index()
    {
        $user     = Auth::user();
        $services = Service::with('category')
            // FIXED: use barangay_id instead of barangay string
            ->where('barangay_id', $user->barangay_id)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        return view('barangay-staff.services.index', compact('services', 'categories'));
    }

    public function archived()
    {
        $user     = Auth::user();
        $services = Service::with('category')
            // FIXED: use barangay_id instead of barangay string
            ->where('barangay_id', $user->barangay_id)
            ->where('is_archived', true)
            ->orderBy('updated_at', 'desc')
            ->get();
        return view('barangay-staff.services.archived', compact('services'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'category_id'    => 'required|integer|exists:categories,id',
            'price_min'      => 'nullable|numeric|min:0',
            'price_max'      => 'nullable|numeric|min:0',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone'  => 'nullable|string|max:50',
            'contact_email'  => 'nullable|email',
            'image'          => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        $user     = Auth::user();
        $imageUrl = null;

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file     = $request->file('image');
            $path     = 'services/' . Str::uuid() . '.' . $file->getClientOriginalExtension();
            $imageUrl = $this->storage->upload(
                file_get_contents($file->getRealPath()),
                $path,
                $file->getMimeType()
            );
        }

        Service::create([
            'name'           => $request->name,
            'slug'           => Str::slug($request->name) . '-' . Str::random(6),
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price_min'      => $request->price_min,
            'price_max'      => $request->price_max,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            // FIXED: use barangay_id FK instead of barangay string
            'barangay_id'    => $user->barangay_id,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $imageUrl,
            'status'         => 'approved',
            'is_active'      => true,
            'is_archived'    => false,
            'created_by'     => $user->id,
            'approved_by'    => $user->id,
            'approved_at'    => now(),
        ]);

        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service added successfully!');
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'category_id'    => 'required|integer|exists:categories,id',
            'price_min'      => 'nullable|numeric|min:0',
            'price_max'      => 'nullable|numeric|min:0',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'contact_person' => 'nullable|string|max:255',
            'contact_phone'  => 'nullable|string|max:50',
            'contact_email'  => 'nullable|email',
            'image'          => 'nullable|image|mimes:jpeg,jpg,png|max:2048',
        ]);

        $service  = Service::findOrFail($id);
        $imageUrl = $service->image_url;

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file   = $request->file('image');
            $path   = 'services/' . Str::uuid() . '.' . $file->getClientOriginalExtension();
            $newUrl = $this->storage->upload(
                file_get_contents($file->getRealPath()),
                $path,
                $file->getMimeType()
            );
            if ($newUrl) $imageUrl = $newUrl;
        }

        $service->update([
            'name'           => $request->name,
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price_min'      => $request->price_min,
            'price_max'      => $request->price_max,
            'latitude'       => $request->latitude,
            'longitude'      => $request->longitude,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'image_url'      => $imageUrl,
        ]);

        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service updated successfully!');
    }

    public function destroy($id)
    {
        $service = Service::findOrFail($id);
        $service->update(['is_archived' => true]);
        UnavailableNotifier::forService((string) $service->id);
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service archived successfully!');
    }

    public function toggle($id)
    {
        $service = Service::findOrFail($id);
        $service->update(['is_active' => !$service->is_active]);
        if (!$service->is_active) {
            UnavailableNotifier::forService((string) $service->id);
        }
        return redirect()->route('barangay.listings.index')
            ->with('success', 'Service ' . ($service->is_active ? 'activated' : 'deactivated') . ' successfully!');
    }

    public function restore($id)
    {
        Service::findOrFail($id)->update(['is_archived' => false]);
        return redirect()->route('barangay.listings.archived')
            ->with('success', 'Service restored successfully!');
    }

    public function forceDelete($id)
    {
        $service = Service::findOrFail($id);
        UnavailableNotifier::forService((string) $service->id);   // before the delete, while the name is still known
        $service->delete();
        return redirect()->route('barangay.listings.archived')
            ->with('success', 'Service permanently deleted!');
    }
}