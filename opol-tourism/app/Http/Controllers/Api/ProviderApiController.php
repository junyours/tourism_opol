<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Service;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\PendingApproval;

class ProviderApiController extends Controller
{
    // ── Stats ─────────────────────────────────────────────────────────────────
    public function stats()
    {
        $user = Auth::user();

        $products = Product::where('provider_id', $user->id)->where('is_archived', false)->count();
        $services = Service::where('created_by', $user->id)->where('is_archived', false)->count();
        $pending  = Product::where('provider_id', $user->id)->where('status', 'pending')->where('is_archived', false)->count()
                  + Service::where('created_by', $user->id)->where('status', 'pending')->where('is_archived', false)->count();
        $approved = Product::where('provider_id', $user->id)->where('status', 'approved')->where('is_archived', false)->count()
                  + Service::where('created_by', $user->id)->where('status', 'approved')->where('is_archived', false)->count();

        $totalBookings = DB::table('provider_bookings')->where('provider_id', $user->id)->count();
        $newBookings   = DB::table('provider_bookings')->where('provider_id', $user->id)->whereDate('created_at', today())->count();

        return response()->json([
            'products'     => $products,
            'services'     => $services,
            'pending'      => $pending,
            'approved'     => $approved,
            'bookings'     => $totalBookings,
            'new_bookings' => $newBookings,
        ]);
    }

    // ── Categories ────────────────────────────────────────────────────────────
    public function categories(Request $request)
    {
        $query = Category::where('is_active', true)->where('is_archived', false);
        if ($request->has('type')) $query->where('type', $request->type);
        return response()->json($query->orderBy('name')->get());
    }

    // ── Products ──────────────────────────────────────────────────────────────
    public function myProducts()
    {
        $user = Auth::user();

        $products = Product::with(['category', 'barangay'])
            ->where('provider_id', $user->id)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($products);
    }

    public function storeProduct(Request $request)
    {
        $request->validate([
            'name'  => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
        ]);

        $user = Auth::user();

        $product = Product::create([
            'name'           => $request->name,
            'slug'           => Str::slug($request->name) . '-' . Str::random(6),
            'description'    => $request->description,
            'category_id'    => $request->category_id,
            'price'          => $request->price,
            'unit'           => $request->unit,
            'stock_quantity' => $request->stock_quantity,
            'provider_id'    => $user->id,
            'provider_type'  => 'local_provider',
            'barangay_id'    => $request->barangay_id ?? $user->barangay_id,
            'location'       => $request->location,
            'locations'      => $request->locations ? json_encode($request->locations) : '[]',
            'image_url'      => $request->image_url,
            'contact_person' => $request->contact_person,
            'contact_phone'  => $request->contact_phone,
            'contact_email'  => $request->contact_email,
            'status'         => 'pending',
            'is_active'      => true,
            'is_archived'    => false,
            'created_by'     => $user->id,
        ]);

        PendingApproval::create([
            'entity_type'  => 'product',
            'entity_id'    => $product->id,
            'submitted_by' => $user->id,
            'status'       => 'pending',
            'data'         => $product->toArray(),
        ]);

        return response()->json($product, 201);
    }

    public function showProduct($id)
    {
        $user    = Auth::user();
        $product = Product::with(['category', 'barangay'])
            ->where('id', $id)
            ->where('provider_id', $user->id)
            ->firstOrFail();
        return response()->json($product);
    }

    public function updateProduct(Request $request, $id)
    {
        $user    = Auth::user();
        $product = Product::where('id', $id)->where('provider_id', $user->id)->firstOrFail();

        $product->update([
            'name'           => $request->name           ?? $product->name,
            'description'    => $request->description    ?? $product->description,
            'category_id'    => $request->category_id    ?? $product->category_id,
            'barangay_id'    => $request->barangay_id    ?? $product->barangay_id,
            'price'          => $request->price          ?? $product->price,
            'unit'           => $request->unit           ?? $product->unit,
            'stock_quantity' => $request->stock_quantity  ?? $product->stock_quantity,
            'location'       => $request->location       ?? $product->location,
            'locations'      => $request->locations ? json_encode($request->locations) : $product->locations,
            'image_url'      => $request->image_url      ?? $product->image_url,
            'contact_person' => $request->contact_person ?? $product->contact_person,
            'contact_phone'  => $request->contact_phone  ?? $product->contact_phone,
            'contact_email'  => $request->contact_email  ?? $product->contact_email,
            'is_active'      => $request->has('is_active') ? $request->is_active : $product->is_active,
            'available_until'=> $request->has('available_until') ? $request->available_until : $product->available_until,
        ]);

        return response()->json($product->fresh(['category', 'barangay']));
    }

    public function deleteProduct($id)
    {
        $user    = Auth::user();
        $product = Product::where('id', $id)->where('provider_id', $user->id)->firstOrFail();
        $product->delete();
        return response()->json(['message' => 'Product deleted.']);
    }

    // ── Services ──────────────────────────────────────────────────────────────
    public function myServices()
    {
        $user = Auth::user();

        $services = Service::with(['category', 'barangay'])
            ->where('created_by', $user->id)
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($services);
    }

    public function storeService(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $user = Auth::user();

        $service = Service::create([
            'name'            => $request->name,
            'slug'            => Str::slug($request->name) . '-' . Str::random(6),
            'description'     => $request->description,
            'category_id'     => $request->category_id,
            'price_min'       => $request->price_min,
            'price_max'       => $request->price_max,
            'unit'            => $request->unit,
            'provider_name'   => $request->provider_name,
            'barangay_id'     => $request->barangay_id ?? $user->barangay_id,
            'address'         => $request->address,
            'image_url'       => $request->image_url,
            'contact_person'  => $request->contact_person,
            'contact_phone'   => $request->contact_phone,
            'contact_email'   => $request->contact_email,
            'operating_hours' => $request->operating_hours ? json_encode($request->operating_hours) : null,
            'status'          => 'pending',
            'is_active'       => true,
            'is_archived'     => false,
            'created_by'      => $user->id,
        ]);

        PendingApproval::create([
            'entity_type'  => 'service',
            'entity_id'    => $service->id,
            'submitted_by' => $user->id,
            'status'       => 'pending',
            'data'         => $service->toArray(),
        ]);

        return response()->json($service, 201);
    }

    public function showService($id)
    {
        $user    = Auth::user();
        $service = Service::with(['category', 'barangay'])
            ->where('id', $id)
            ->where('created_by', $user->id)
            ->firstOrFail();
        return response()->json($service);
    }

    public function updateService(Request $request, $id)
    {
        $user    = Auth::user();
        $service = Service::where('id', $id)->where('created_by', $user->id)->firstOrFail();

        $service->update([
            'name'            => $request->name           ?? $service->name,
            'description'     => $request->description    ?? $service->description,
            'category_id'     => $request->category_id    ?? $service->category_id,
            'barangay_id'     => $request->barangay_id    ?? $service->barangay_id,
            'price_min'       => $request->price_min      ?? $service->price_min,
            'price_max'       => $request->price_max      ?? $service->price_max,
            'unit'            => $request->unit           ?? $service->unit,
            'provider_name'   => $request->provider_name  ?? $service->provider_name,
            'address'         => $request->address        ?? $service->address,
            'image_url'       => $request->image_url      ?? $service->image_url,
            'contact_person'  => $request->contact_person ?? $service->contact_person,
            'contact_phone'   => $request->contact_phone  ?? $service->contact_phone,
            'contact_email'   => $request->contact_email  ?? $service->contact_email,
            'operating_hours' => $request->operating_hours ? json_encode($request->operating_hours) : $service->operating_hours,
            'is_active'       => $request->has('is_active') ? $request->is_active : $service->is_active,
            'available_until' => $request->has('available_until') ? $request->available_until : $service->available_until,
        ]);

        return response()->json($service->fresh(['category', 'barangay']));
    }

    public function deleteService($id)
    {
        $user    = Auth::user();
        $service = Service::where('id', $id)->where('created_by', $user->id)->firstOrFail();
        $service->delete();
        return response()->json(['message' => 'Service deleted.']);
    }

    // ── Bookings ──────────────────────────────────────────────────────────────
    public function myBookings()
    {
        $user = Auth::user();

        $bookings = DB::table('provider_bookings')
            ->join('profiles', 'provider_bookings.tourist_id', '=', 'profiles.id')
            ->where('provider_bookings.provider_id', $user->id)
            ->orderBy('provider_bookings.created_at', 'desc')
            ->select(
                'provider_bookings.*',
                'profiles.full_name as tourist_name',
                'profiles.email as tourist_email',
                'profiles.phone as tourist_phone',
            )
            ->get();

        return response()->json($bookings);
    }

    public function updateBookingStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:confirmed,cancelled',
        ]);

        $user    = Auth::user();
        $booking = DB::table('provider_bookings')
            ->where('id', $id)
            ->where('provider_id', $user->id)
            ->first();

        if (!$booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        DB::table('provider_bookings')->where('id', $id)->update([
            'status'        => $request->status,
            'cancel_reason' => $request->cancel_reason,
            'updated_at'    => now(),
        ]);

        return response()->json(['message' => 'Booking status updated.']);
    }
}