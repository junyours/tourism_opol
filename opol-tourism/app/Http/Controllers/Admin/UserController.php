<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    /**
     * Get allowed roles based on authenticated user's role
     */
    private function getAllowedRoles(string $authRole): array
    {
        return match($authRole) {
            'admin'          => ['admin', 'barangay_staff', 'tour_guide', 'tourist'],
            'barangay_staff' => ['tour_guide', 'tourist'],
            default          => [],
        };
    }

    /**
     * Display a listing of users.
     */
    public function index(Request $request)
    {
        $authUser = auth()->user();
        $tab      = $request->get('tab', 'all');
        $search   = $request->get('search', '');

        $query = User::query()->where('is_archived', false);

        if ($tab !== 'all') {
            $query->where('role', $tab);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $users = $query->with('barangay')->orderBy('created_at', 'desc')->paginate(20)->withQueryString();

        // Define roles manually
        $allRoleNames = ['admin', 'barangay_staff', 'tour_guide', 'tourist'];
        
        $counts = [
            'all'      => User::where('is_archived', false)->count(),
            'archived' => User::where('is_archived', true)->count(),
        ];

        foreach ($allRoleNames as $roleName) {
            $counts[$roleName] = User::where('role', $roleName)->where('is_archived', false)->count();
        }

        $barangays = DB::table('barangays')->orderBy('display_order')->get(['id', 'name']);
        $allowedRoleNames = $this->getAllowedRoles($authUser->role);

        // Create collection that matches the expected structure in view
        $allowedRoles = collect();
        foreach ($allowedRoleNames as $roleName) {
            $displayName = match($roleName) {
                'admin'          => 'Admin',
                'barangay_staff' => 'Barangay Staff',
                'tour_guide'     => 'Tour Guide',
                'tourist'        => 'Tourist',
                default          => ucfirst($roleName),
            };
            $allowedRoles->push((object)[
                'name' => $roleName,
                'display_name' => $displayName
            ]);
        }

        return view('admin.users.index', compact('users', 'counts', 'tab', 'search', 'barangays', 'allowedRoles'));
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request)
    {
        $authUser     = auth()->user();
        $allowedRoles = $this->getAllowedRoles($authUser->role);

        $rules = [
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|unique:profiles,email',
            'role'        => 'required|in:' . implode(',', $allowedRoles),
            'phone'       => 'nullable|string|max:20',
            'password'    => 'required|string|min:8|confirmed',
        ];

        // Add conditional validation for tourist
        if ($request->role === 'tourist') {
            $rules['sex'] = 'required|in:male,female';
            $rules['origin'] = 'required|string|max:255';
        }

        // Add conditional validation for barangay_staff
        if ($request->role === 'barangay_staff') {
            $rules['barangay_id'] = 'required|integer|exists:barangays,id';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $role = $request->role;

        User::create([
            'id'             => Str::uuid(),
            'email'          => $request->email,
            'full_name'      => $request->name,
            'role'           => $role,
            'barangay_id'    => $role === 'barangay_staff' ? $request->barangay_id : null,
            'phone'          => $request->phone,
            'sex'            => $role === 'tourist' ? $request->sex : null,
            'origin'         => $role === 'tourist' ? $request->origin : null,
            'password'       => Hash::make($request->password),
            'is_active'      => true,
            'is_archived'    => false,
            'email_verified' => true,
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', "User {$request->name} created successfully.");
    }

    /**
     * Update the specified user.
     */
    public function update(Request $request, User $user)
    {
        $authUser     = auth()->user();
        $allowedRoles = $this->getAllowedRoles($authUser->role);

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|unique:profiles,email,' . $user->id,
            'role'        => 'required|in:' . implode(',', $allowedRoles),
            'barangay_id' => 'required_if:role,barangay_staff|nullable|integer|exists:barangays,id',
            'phone'       => 'nullable|string|max:20',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $user->update([
            'full_name'   => $request->name,
            'email'       => $request->email,
            'role'        => $request->role,
            'phone'       => $request->phone,
            'barangay_id' => $request->role === 'barangay_staff' ? $request->barangay_id : null,
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', "User {$user->full_name} updated successfully.");
    }

    /**
     * Toggle user active status.
     */
    public function toggle(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $newStatus = !$user->is_active;
        $user->update(['is_active' => $newStatus]);

        $statusText = $newStatus ? 'activated' : 'deactivated';
        return back()->with('success', "User {$user->full_name} has been {$statusText}.");
    }

    /**
     * Reset user password.
     */
    public function resetPassword(User $user)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        
        $tempPassword = Str::random(10);
        $user->update(['password' => Hash::make($tempPassword)]);
        
        return back()->with('success', "Password reset for {$user->full_name}. Temporary password: {$tempPassword}");
    }

    /**
     * Get archived users (AJAX).
     */
    public function archived()
    {
        $users = User::where('is_archived', true)
            ->with('barangay')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn($u) => [
                'id'          => $u->id,
                'full_name'   => $u->full_name,
                'email'       => $u->email,
                'role'        => $u->role,
                'barangay'    => $u->barangay?->name ?? null,
                'phone'       => $u->phone,
                'sex'         => $u->sex,
                'origin'      => $u->origin,
                'created_at'  => $u->created_at?->format('F d, Y \a\t h:i A'),
                'updated_at'  => $u->updated_at?->format('F d, Y \a\t h:i A'),
                'archived_at' => $u->updated_at?->format('M d, Y'),
            ]);

        return response()->json($users);
    }

    /**
     * Archive a user.
     */
    public function archive(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot archive your own account.');
        }

        $user->update(['is_archived' => true, 'is_active' => false]);
        return back()->with('success', $user->full_name . ' has been archived.');
    }

    /**
     * Restore an archived user.
     */
    public function restore(User $user)
    {
        $user->update(['is_archived' => false, 'is_active' => true]);
        return back()->with('success', $user->full_name . ' has been restored.');
    }

    /**
     * Permanently delete a user.
     */
    public function destroy(User $user)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        
        $name = $user->full_name;
        $user->forceDelete();
        
        return back()->with('success', "{$name} has been permanently deleted.");
    }
}