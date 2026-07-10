@php
    $roleMenus = [
        'admin' => [
            ['route' => 'admin.dashboard',                 'icon' => 'speedometer2',   'label' => 'Dashboard'],
            ['route' => 'admin.users.index',               'icon' => 'people',         'label' => 'Users'],
            ['route' => 'admin.spots.index',               'icon' => 'geo-alt',        'label' => 'Tourist Attractions'],
            ['route' => 'admin.tour-guide-bookings.index', 'icon' => 'box-seam',       'label' => ' Tour Bookings'],
            ['route' => 'admin.tourguides.packages',       'icon' => 'bag-check',      'label' => ' Tour Packages'],
            ['route' => 'admin.map.index',                 'icon' => 'map',            'label' => 'Map'],
            ['route' => 'admin.reports.index',             'icon' => 'bar-chart-line', 'label' => 'Reports'],
            ['route' => 'admin.slideshow.index',           'icon' => 'images',         'label' => 'Slideshow Manager'],
        ],
        'barangay_staff' => [
            ['route' => 'barangay.dashboard',       'icon' => 'speedometer2',  'label' => 'Dashboard',          'badge' => null],
            ['route' => 'barangay.map.index',       'icon' => 'map',           'label' => 'Map',                'badge' => null],
            ['route' => 'barangay.listings.index',  'icon' => 'grid',          'label' => 'Listing Management', 'badge' => null],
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

    $pendingProviders = 0;
    if ($currentRole === 'barangay_staff' && $user->barangay_id) {
        $pendingProviders = \App\Models\User::where('barangay_id', $user->barangay_id)
            ->whereIn('role', ['local_provider'])
            ->where('approval_status', 'pending')
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->count();
    }
@endphp

<div class="sidebar">
    <div class="text-center mb-3">
        <div style="width:110px;height:110px;display:flex;align-items:center;justify-content:center;margin:0 auto 10px;">
            <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism"
                 style="width:100px;height:100px;object-fit:contain;">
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