<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TourGuideRating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class UserController extends Controller
{
    /**
     * Get allowed roles based on authenticated user's role.
     */
    private function getAllowedRoles(string $authRole): array
    {
        return match($authRole) {
            'admin'          => ['barangay_staff', 'tour_guide'],
            'barangay_staff' => ['tour_guide'],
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

        $users = $query->with('barangay')->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        // Attach avg_rating to tour guide users — ONE query for the whole page
        // (was one query per guide).
        if (in_array($tab, ['tour_guide', 'all'])) {
            $guideIds = $users->getCollection()->where('role', 'tour_guide')->pluck('id')->all();
            $avgByGuide = [];

            if (!empty($guideIds)) {
                $ratings = TourGuideRating::whereHas('booking', fn($q) => $q->whereIn('tour_guide_id', $guideIds))
                    ->with('booking:id,tour_guide_id')
                    ->get();

                foreach ($ratings->groupBy(fn($r) => $r->booking->tour_guide_id) as $gid => $rows) {
                    $avgByGuide[$gid] = $rows->avg('rating');
                }
            }

            $users->getCollection()->transform(function ($user) use ($avgByGuide) {
                if ($user->role === 'tour_guide') {
                    $user->avg_rating = $avgByGuide[$user->id] ?? 0;
                }
                return $user;
            });
        }

        $allRoleNames = ['admin', 'barangay_staff', 'tour_guide', 'tourist', 'local_provider'];

        // One grouped query instead of one count per role.
        $counts = ['all' => 0, 'archived' => 0];
        foreach ($allRoleNames as $roleName) {
            $counts[$roleName] = 0;
        }
        foreach (User::selectRaw('role, is_archived, COUNT(*) as c')->groupBy('role', 'is_archived')->get() as $row) {
            if ($row->is_archived === null) continue;
            if ($row->is_archived) {
                $counts['archived'] += $row->c;
            } else {
                $counts['all'] += $row->c;
                $counts[$row->role] = ($counts[$row->role] ?? 0) + $row->c;
            }
        }

        // Which users on this page are currently locked out of logging in
        // (3 wrong passwords). One cache read for the page, not one per user.
        $lockedIds = [];
        $ipKeys    = [];
        foreach ($users as $u) {
            $ipKeys['login-lock-ips:' . strtolower($u->email)] = $u;
        }
        foreach (Cache::many(array_keys($ipKeys)) as $key => $ips) {
            if (empty($ips)) continue;
            $u = $ipKeys[$key];
            foreach ($ips as $ip) {
                if (RateLimiter::tooManyAttempts('login-lock:' . strtolower($u->email) . '|' . $ip, 3)) {
                    $lockedIds[] = $u->id;
                    break;
                }
            }
        }

        $barangays        = DB::table('barangays')->orderBy('display_order')->get(['id', 'name']);
        $allowedRoleNames = $this->getAllowedRoles($authUser->role);

        $allowedRoles = collect();
        foreach ($allowedRoleNames as $roleName) {
            $displayName = match($roleName) {
                'barangay_staff' => 'Barangay Staff',
                'tour_guide'     => 'Tour Guide',
                default          => ucfirst(str_replace('_', ' ', $roleName)),
            };
            $allowedRoles->push((object)[
                'name'         => $roleName,
                'display_name' => $displayName,
            ]);
        }

        return view('admin.users.index', compact(
            'users', 'counts', 'tab', 'search', 'barangays', 'allowedRoles', 'lockedIds'
        ));
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request)
    {
        $authUser     = auth()->user();
        $allowedRoles = $this->getAllowedRoles($authUser->role);

        $rules = [
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:profiles,email',
            'role'     => 'required|in:' . implode(',', $allowedRoles),
            'phone'    => 'nullable|string|max:20',
            'password' => 'required|string|min:8|confirmed',
        ];

        if ($request->role === 'barangay_staff') {
            $rules['barangay_id'] = 'required|integer|exists:barangays,id';
        }

        // guide_rate is the tour guide's exceeding-per-hour rate — only
        // meaningful (and only validated) when creating a tour_guide.
        if ($request->role === 'tour_guide') {
            $rules['guide_rate'] = 'nullable|numeric|min:0';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $role = $request->role;

        User::create([
    'id'                   => Str::uuid(),
    'email'                => $request->email,
    'full_name'            => $request->name,
    'role'                 => $role,
    'barangay_id'          => $role === 'barangay_staff' ? $request->barangay_id : null,
    'phone'                => $request->phone,
    'guide_rate'           => $role === 'tour_guide' ? ($request->guide_rate ?? 50) : null,
    'password'             => Hash::make($request->password),
    'is_active'            => true,
    'is_archived'          => false,
    'email_verified'       => true,
    'must_change_password' => true,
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

        $editableRoles = array_unique(array_merge($allowedRoles, [$user->role]));

        $rules = [
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|unique:profiles,email,' . $user->id,
            'role'        => 'required|in:' . implode(',', $editableRoles),
            'barangay_id' => 'required_if:role,barangay_staff|nullable|integer|exists:barangays,id',
            'phone'       => 'nullable|string|max:20',
        ];

        // guide_rate is the tour guide's exceeding-per-hour rate — only
        // validated when the account being saved is (or is becoming) a
        // tour_guide.
        if ($request->role === 'tour_guide') {
            $rules['guide_rate'] = 'nullable|numeric|min:0';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $user->update([
            'full_name'   => $request->name,
            'email'       => $request->email,
            'role'        => $request->role,
            'phone'       => $request->phone,
            'barangay_id' => $request->role === 'barangay_staff' ? $request->barangay_id : null,
            // Only tour_guide accounts carry a rate — switching a guide to
            // another role clears it, same pattern as barangay_id above.
            'guide_rate'  => $request->role === 'tour_guide' ? ($request->guide_rate ?? 50) : null,
            'is_active'   => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.users.index', ['tab' => $request->input('tab', 'all')])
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

        $newStatus  = !$user->is_active;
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
    $user->update([
        'password'             => Hash::make($tempPassword),
        'must_change_password' => true,
    ]);

    return back()->with('success', "Password reset for {$user->full_name}. Temporary password: {$tempPassword}");
}

    /**
     * Clear a user's login lock (3 wrong passwords) so they can sign in again right away.
     * Works for both the mobile app and the web login.
     */
    public function clearLock(User $user)
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        \App\Http\Controllers\Api\AuthApiController::clearLoginLock($user->email);

        return back()->with('success', "Login lock cleared for {$user->full_name}. They can sign in again now.");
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
                'avatar'      => $u->avatar_url
                                   ?? 'https://ui-avatars.com/api/?name=' . urlencode($u->full_name) . '&background=667eea&color=fff&size=128',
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