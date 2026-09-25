@php
    $roleMenus = [
        'admin' => [
            ['route' => 'admin.dashboard',                 'icon' => 'speedometer2',   'label' => 'Dashboard'],
            ['route' => 'admin.users.index',               'icon' => 'people',         'label' => 'Users'],
            ['route' => 'admin.spots.index',               'icon' => 'geo-alt',        'label' => 'Tourist Attractions'],
            ['route' => 'admin.events.index',               'icon' => 'calendar-event', 'label' => 'Events & Activities'],
            ['route' => 'admin.tour-guide-bookings.index', 'icon' => 'box-seam',       'label' => ' Tour Bookings'],
            ['route' => 'admin.tourguides.packages',       'icon' => 'bag-check',      'label' => ' Tour Packages'],
            ['route' => 'admin.map.index',                 'icon' => 'map',            'label' => 'Map'],
            ['route' => 'admin.reports.index',             'icon' => 'bar-chart-line', 'label' => 'Reports'],
            ['route' => 'admin.slideshow.index',           'icon' => 'images',         'label' => 'Content Manager'],
        ],
        'barangay_staff' => [
            ['route' => 'barangay.dashboard',       'icon' => 'speedometer2',  'label' => 'Dashboard',          'badge' => null],
            ['route' => 'barangay.map.index',       'icon' => 'map',           'label' => 'Map',                'badge' => null],
            ['route' => 'barangay.listings.index',  'icon' => 'grid',          'label' => 'Listing Management', 'badge' => null],
            ['route' => 'barangay.bookings.index',  'icon' => 'binoculars',    'label' => 'Bookings Monitor',   'badge' => null],
            ['route' => 'barangay.approvals.index', 'icon' => 'person-check',  'label' => 'Provider Approvals', 'badge' => 'pending_providers'],
        ],
    ];

    $user        = auth()->user();
    $currentRole = null;

    if ($user->hasRole('admin')) {
        $currentRole = 'admin';
    } elseif ($user->hasRole('barangay_staff')) {
        $currentRole = 'barangay_staff';
    }

    $menuItems = $menuItems ?? ($currentRole ? $roleMenus[$currentRole] : []);

    $roleDisplay = match($user->role) {
        'admin'          => 'Administrator',
        'barangay_staff' => 'Barangay Staff - ' . ($user->barangay?->name ?? ''),
        default          => 'User',
    };

    // Provider Approvals badge = pending provider ACCOUNTS + pending
    // transportation SERVICES (the two tabs on the approvals page).
    $pendingAccounts = 0;
    $pendingServices = 0;
    if ($currentRole === 'barangay_staff' && $user->barangay_id) {
        $pendingAccounts = \App\Models\User::where('barangay_id', $user->barangay_id)
            ->whereIn('role', ['local_provider'])
            ->where('approval_status', 'pending')
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->count();

        $pendingServices = \App\Models\Service::where('barangay_id', $user->barangay_id)
            ->where('status', 'pending')
            ->count();
    }
    $pendingProviders = $pendingAccounts + $pendingServices;
@endphp

<style>
    /* Scoped fix for the sidebar overflowing the viewport once a 9th
       nav item (Events & Activities) was added — Logout was being
       pushed entirely below the visible screen with no way to reach
       it. Tightens vertical spacing so everything fits on a normal
       laptop screen, and adds overflow-y:auto as a safety net for
       anything still taller than the viewport (e.g. very short
       screens, browser zoom) so nothing is ever fully unreachable.
       !important is used deliberately here since the base .sidebar/
       .nav-link styles live in an external stylesheet this file
       doesn't have access to edit directly. */
    .sidebar {
        display: flex !important;
        flex-direction: column !important;
        height: 100vh !important;
        overflow-y: auto !important;
        padding-top: 14px !important;
        padding-bottom: 10px !important;
    }
    .sidebar .nav-link {
        padding-top: 8px !important;
        padding-bottom: 8px !important;
        font-size: 0.92rem !important;
    }
    .sidebar hr { margin-top: 8px !important; margin-bottom: 8px !important; }
    .sidebar .text-center.mb-3 { margin-bottom: 10px !important; }
</style>

<div class="sidebar">
    <div class="text-center mb-3">
        <div style="width:80px;height:80px;display:flex;align-items:center;justify-content:center;margin:0 auto 8px;">
            <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism"
                 style="width:72px;height:72px;object-fit:contain;">
        </div>
        <h5 class="mb-1" style="font-family:'Playfair Display',serif;font-size:0.95rem;font-weight:700;"></h5>
        <p class="small mb-0" style="font-size:0.85rem;">{{ $user->full_name }}</p>
        <small class="text-white-50" style="font-size:0.75rem;">{{ $roleDisplay }}</small>
    </div>

    <hr class="bg-white opacity-25 my-2">

    <nav class="nav flex-column">
        @if(count($menuItems) > 0)
            @foreach($menuItems as $item)
                @if(Route::has($item['route']))
                    @php
                        $routeParts  = explode('.', $item['route']);
                        $groupPrefix = implode('.', array_slice($routeParts, 0, 2));
                        $badgeCount  = 0;
                        if (!empty($item['badge']) && $item['badge'] === 'pending_providers') {
                            $badgeCount = $pendingProviders;
                        }
                        $href = route($item['route']);
                        if (!empty($item['badge']) && $item['badge'] === 'pending_providers') {
                            $href = route($item['route'], ['tab' => 'accounts']);
                        }
                    @endphp
                    <a class="nav-link {{ request()->routeIs($groupPrefix . '.*') || request()->routeIs($item['route']) ? 'active' : '' }}"
                       href="{{ $href }}">
                        <i class="bi bi-{{ $item['icon'] }} me-2"></i>
                        {{ $item['label'] }}
                        @if($badgeCount > 0)
                            <span class="badge bg-warning text-dark ms-auto" style="font-size:0.7rem;">
                                {{ $badgeCount > 99 ? '99+' : $badgeCount }}
                            </span>
                        @endif
                    </a>
                @else
                    <a class="nav-link disabled text-white-50" href="#" onclick="return false;">
                        <i class="bi bi-{{ $item['icon'] }} me-2"></i>
                        {{ $item['label'] }}
                        <small class="text-warning">(Route missing)</small>
                    </a>
                @endif
            @endforeach
        @else
            <div class="text-center text-white-50 py-3">
                <small>No menu items</small>
            </div>
        @endif

        <hr class="bg-white opacity-25 my-2">

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="nav-link border-0 bg-transparent text-start w-100">
                <i class="bi bi-box-arrow-right me-2"></i> Logout
            </button>
        </form>
    </nav>
</div>