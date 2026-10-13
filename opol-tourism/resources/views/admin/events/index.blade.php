@extends('layouts.app')

@section('title', 'Events & Activities - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid py-4">

            {{-- Header --}}
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold mb-1" style="color:#2d1f1c;font-family:'Playfair Display',serif;">
                        <i class="bi bi-calendar-event me-2" style="color:#e85d4f"></i>Events & Activities
                    </h4>
                    <p class="mb-0 small" style="color:#9b7b6e">
                        Fiestas, festivals, and other events — each one gets a QR code tourists scan to check in.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-toggle="modal" data-bs-target="#statisticsModal">
                        <i class="bi bi-bar-chart-line me-1"></i> Statistics
                    </button>
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-toggle="modal" data-bs-target="#settingsModal" title="Settings">
                        <i class="bi bi-gear"></i>
                    </button>
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#5c4038;" data-bs-toggle="modal" data-bs-target="#archivedModal">
                        <i class="bi bi-archive me-1"></i> Archived
                        @if($stats['archived'] > 0)
                            <span class="badge rounded-pill ms-1" style="background:#9b7b6e;">{{ $stats['archived'] }}</span>
                        @endif
                    </button>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addEventModal">
                        <i class="bi bi-plus-lg me-1"></i> New Event
                    </button>
                </div>
            </div>

            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <strong>Please fix the following:</strong>
                    <ul class="mb-0 mt-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            {{-- Stat pills — 3 columns x 2 rows, color-tinted per card, matching Attractions index --}}
            <style>
                .stat-pill {
                    transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
                    cursor: default;
                }
                .stat-pill:hover {
                    transform: translateY(-3px);
                    box-shadow: 0 6px 14px rgba(0,0,0,.09);
                }
            </style>
            <div class="row g-2 mb-4">
                @foreach([
                    ['label' => 'Total',      'value' => $stats['total'],      'icon' => 'calendar3',      'color' => '#5c4038', 'bg' => 'rgba(92,64,56,.06)',    'border' => 'rgba(92,64,56,.2)'],
                    ['label' => 'Upcoming',   'value' => $stats['upcoming'],   'icon' => 'hourglass-split', 'color' => '#0d9488', 'bg' => 'rgba(13,148,136,.07)',  'border' => 'rgba(13,148,136,.25)'],
                    ['label' => 'Ongoing',    'value' => $stats['ongoing'],    'icon' => 'broadcast',       'color' => '#e85d4f', 'bg' => 'rgba(232,93,79,.07)',   'border' => 'rgba(232,93,79,.25)'],
                    ['label' => 'Ended',      'value' => $stats['past'],       'icon' => 'check2-circle',   'color' => '#9b7b6e', 'bg' => 'rgba(155,123,110,.08)', 'border' => 'rgba(155,123,110,.28)'],
                    ['label' => 'Events',     'value' => $stats['events'],     'icon' => 'stars',           'color' => '#e85d4f', 'bg' => 'rgba(232,93,79,.07)',   'border' => 'rgba(232,93,79,.25)'],
                    ['label' => 'Activities', 'value' => $stats['activities'], 'icon' => 'tree',            'color' => '#0d9488', 'bg' => 'rgba(13,148,136,.07)',  'border' => 'rgba(13,148,136,.25)'],
                ] as $card)
                <div class="col-4">
                    <div class="stat-pill d-flex align-items-center gap-2 px-3 py-2 justify-content-center" style="background:{{ $card['bg'] }};border:1px solid {{ $card['border'] }};border-radius:999px;">
                        <i class="bi bi-{{ $card['icon'] }}" style="color:{{ $card['color'] }};font-size:.9rem;"></i>
                        <span class="small" style="color:#9b7b6e;">{{ $card['label'] }}</span>
                        <span class="fw-bold" style="color:{{ $card['color'] }};font-size:.95rem;">{{ $card['value'] }}</span>
                    </div>
                </div>
                @endforeach
            </div>

            {{-- Filters --}}
            <form method="GET" class="d-flex gap-2 mb-3 flex-wrap">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control" style="max-width:260px;" placeholder="Search by name or location...">
                <select name="type" class="form-select" style="max-width:160px;" onchange="this.form.submit()">
                    <option value="">All types</option>
                    <option value="event"    {{ request('type')==='event' ? 'selected' : '' }}>Event</option>
                    <option value="activity" {{ request('type')==='activity' ? 'selected' : '' }}>Activity</option>
                </select>
                <select name="status" class="form-select" style="max-width:180px;" onchange="this.form.submit()">
                    <option value="">All statuses</option>
                    <option value="upcoming"  {{ request('status')==='upcoming' ? 'selected' : '' }}>Upcoming</option>
                    <option value="ongoing"   {{ request('status')==='ongoing' ? 'selected' : '' }}>Ongoing</option>
                    <option value="past"      {{ request('status')==='past' ? 'selected' : '' }}>Ended</option>
                    <option value="cancelled" {{ request('status')==='cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
                <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-search"></i></button>
                @if(request('search') || request('status') || request('type'))
                    <a href="{{ route('admin.events.index') }}" class="btn btn-link text-decoration-none">Clear</a>
                @endif
            </form>

            {{-- Table --}}
            <div class="card" style="border-radius:14px;border:1px solid #f0e4dc;">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead style="background:#fefcf8;">
                            <tr>
                                <th class="ps-3">Event</th>
                                <th>Type</th>
                                <th>Dates</th>
                                <th>Location</th>
                                <th>Status</th>
                                <th style="white-space:nowrap;">Check-ins</th>
                                <th class="text-end pe-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($events as $event)
                            @php
                                $computed = $event->computed_status;
                                $badgeColor = match($computed) {
                                    'upcoming'  => ['bg' => 'rgba(13,148,136,.1)',  'txt' => '#0d9488'],
                                    'ongoing'   => ['bg' => 'rgba(232,93,79,.1)',   'txt' => '#e85d4f'],
                                    'past'      => ['bg' => 'rgba(155,123,110,.15)','txt' => '#9b7b6e'],
                                    'cancelled' => ['bg' => 'rgba(220,53,69,.1)',   'txt' => '#dc3545'],
                                    default     => ['bg' => '#f0e4dc', 'txt' => '#5c4038'],
                                };
                            @endphp
                            <tr>
                                <td class="ps-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div style="width:48px;height:48px;border-radius:10px;overflow:hidden;background:#f0e4dc;flex-shrink:0;">
                                            @if($event->poster_url)
                                                <img src="{{ $event->poster_url }}" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
                                            @else
                                                <div class="d-flex align-items-center justify-content-center h-100"><i class="bi bi-calendar-event" style="color:#9b7b6e;"></i></div>
                                            @endif
                                        </div>
                                        <a href="{{ route('admin.events.show', $event->id) }}" class="fw-semibold text-decoration-none" style="color:#2d1f1c;">{{ $event->name }}</a>
                                    </div>
                                </td>
                                <td>
                                    @if($event->type === 'activity')
                                        <span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;"><i class="bi bi-tree me-1"></i>Activity</span>
                                    @else
                                        <span class="badge rounded-pill" style="background:rgba(232,93,79,.1);color:#e85d4f;"><i class="bi bi-stars me-1"></i>Event</span>
                                    @endif
                                </td>
                                <td class="small" style="color:#5c4038;">
                                    {{ $event->start_date->format('M d, Y') }}
                                    @if(!$event->start_date->isSameDay($event->end_date))
                                        – {{ $event->end_date->format('M d, Y') }}
                                    @endif
                                </td>
                                <td class="small" style="color:#5c4038;">{{ $event->location ?? '—' }}</td>
                                <td>
                                    <span class="badge rounded-pill" style="background:{{ $badgeColor['bg'] }};color:{{ $badgeColor['txt'] }};font-weight:600;text-transform:capitalize;">
                                        {{ $computed === 'past' ? 'Ended' : $computed }}
                                    </span>
                                </td>
                                <td>
                                    @if($computed === 'past')
                                        <span class="fw-bold" style="color:#0d9488;"><i class="bi bi-people-fill me-1"></i>{{ $event->check_ins_count }}</span>
                                    @else
                                        <span class="small" style="color:#9b7b6e;"><i class="bi bi-people me-1"></i>{{ $event->check_ins_count }}</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex gap-1 justify-content-end">
                                        <a href="{{ route('admin.events.show', $event->id) }}" class="btn btn-sm btn-light" title="View" style="border:1px solid #f0e4dc;"><i class="bi bi-eye"></i></a>
                                        <button type="button" class="btn btn-sm btn-light" title="Edit" style="border:1px solid #f0e4dc;" data-bs-toggle="modal" data-bs-target="#editEventModal-{{ $event->id }}">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        @if($event->qr_code_url)
                                        <button type="button" class="btn btn-sm btn-light poster-btn" title="QR / Poster" style="border:1px solid #f0e4dc;color:#0d9488;"
                                                data-name="{{ $event->name }}"
                                                data-type="{{ $event->type === 'activity' ? 'Activity' : 'Event' }}"
                                                data-date="{{ $event->start_date->format('M d, Y') }}@if(!$event->start_date->isSameDay($event->end_date)) – {{ $event->end_date->format('M d, Y') }}@endif · {{ $event->start_date->format('g:i A') }}"
                                                data-location="{{ $event->location ?? '' }}"
                                                data-venue="{{ $event->venue ?? '' }}"
                                                data-contact="{{ trim(($event->contact_person ?? '') . (($event->contact_person && $event->contact_phone) ? ' · ' : '') . ($event->contact_phone ?? '')) }}"
                                                data-poster="{{ $event->poster_url ?? '' }}"
                                                data-qr="{{ $event->qr_code_url }}">
                                            <i class="bi bi-qr-code"></i>
                                        </button>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-light archive-btn" title="Archive" style="border:1px solid #f0e4dc;color:#e85d4f;"
                                                data-id="{{ $event->id }}" data-name="{{ $event->name }}">
                                            <i class="bi bi-archive"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="7" class="text-center py-5" style="color:#9b7b6e;">No events found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($events->hasPages())
                    <div class="p-3">{{ $events->withQueryString()->links() }}</div>
                @endif
            </div>

        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════
     Add Event Modal
     ═══════════════════════════════════════════════════ --}}
<div class="modal fade" id="addEventModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.events.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="form_context" value="create">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-plus-circle me-2" style="color:#e85d4f"></i>New Event</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" style="max-height:75vh;overflow-y:auto;">
                    @include('admin.events._form', ['event' => null, 'mode' => 'create'])
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════
     Edit Event Modals — one per row on this page
     ═══════════════════════════════════════════════════ --}}
@foreach($events as $event)
<div class="modal fade" id="editEventModal-{{ $event->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.events.update', $event->id) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <input type="hidden" name="form_context" value="edit-{{ $event->id }}">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-pencil-square me-2" style="color:#0d9488"></i>Edit Event</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" style="max-height:75vh;overflow-y:auto;">
                    @include('admin.events._form', ['event' => $event, 'mode' => 'edit'])
                </div>
            </form>
        </div>
    </div>
</div>
@endforeach

{{-- ═══════════════════════════════════════════════════
     Statistics Modal — past events by attendance
     ═══════════════════════════════════════════════════ --}}
<div class="modal fade" id="statisticsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-bar-chart-line me-2" style="color:#0d9488"></i>Attendance Statistics</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @if($topEvents->isNotEmpty())
                <div class="mb-4">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-trophy-fill" style="color:#e8a13d;font-size:.9rem;"></i>
                        <span class="fw-bold small text-uppercase" style="color:#9b7b6e;letter-spacing:.04em;">Top Attendance</span>
                    </div>
                    <div class="row g-3">
                        @foreach($topEvents as $i => $top)
                        @php
                            $medalColors = ['#e8a13d', '#a8a8a8', '#c98a4b'];
                            $medalColor = $medalColors[$i] ?? '#9b7b6e';
                        @endphp
                        <div class="col-md-4">
                            <a href="{{ route('admin.events.show', $top->id) }}" class="text-decoration-none">
                                <div class="d-flex align-items-center gap-3 p-3" style="background:#fefcf8;border:1px solid #f0e4dc;border-radius:14px;transition:border-color .15s,transform .12s;">
                                    <div class="d-flex align-items-center justify-content-center" style="width:32px;height:32px;border-radius:50%;background:{{ $medalColor }}18;color:{{ $medalColor }};font-weight:800;font-size:.9rem;flex-shrink:0;">
                                        {{ $i + 1 }}
                                    </div>
                                    <div style="width:40px;height:40px;border-radius:10px;overflow:hidden;background:#f0e4dc;flex-shrink:0;">
                                        @if($top->poster_url)
                                            <img src="{{ $top->poster_url }}" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
                                        @else
                                            <div class="d-flex align-items-center justify-content-center h-100"><i class="bi bi-calendar-event" style="color:#9b7b6e;"></i></div>
                                        @endif
                                    </div>
                                    <div class="flex-fill overflow-hidden">
                                        <div class="fw-semibold text-truncate" style="color:#2d1f1c;font-size:.84rem;">{{ $top->name }}</div>
                                        <div class="small" style="color:#9b7b6e;">
                                            <i class="bi bi-people-fill me-1"></i>{{ $top->check_ins_count }} check-in{{ $top->check_ins_count === 1 ? '' : 's' }}
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

                @if($chartLabels->isEmpty())
                    <p class="text-center py-5" style="color:#9b7b6e;">No ongoing or past events yet — check back once some have started.</p>
                @else
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-bar-chart-line" style="color:#0d9488;font-size:.9rem;"></i>
                        <span class="fw-bold small text-uppercase" style="color:#9b7b6e;letter-spacing:.04em;">Attendance Trend</span>
                    </div>
                    <div style="position:relative;height:320px;">
                        <canvas id="attendanceChart"></canvas>
                    </div>
                    <p class="small text-center mt-2 mb-0" style="color:#9b7b6e;">Most recent {{ $chartLabels->count() }} ongoing/past event{{ $chartLabels->count() === 1 ? '' : 's' }}, in order.</p>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════
     Settings Modal
     ═══════════════════════════════════════════════════ --}}
<div class="modal fade" id="settingsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-gear me-2" style="color:#5c4038"></i>Check-in Settings</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-start gap-3 p-3" style="border:1.5px solid #f0e4dc;border-radius:12px;">
                    <div>
                        <div class="fw-semibold mb-1" style="color:#2d1f1c;">Public Check-in Lock</div>
                        @if($deviceLockEnabled)
                            <div class="small" style="color:#9b7b6e;">
                                <span class="badge rounded-pill mb-1" style="background:rgba(232,93,79,.1);color:#e85d4f;">
                                    <i class="bi bi-lock-fill me-1"></i>No Scan Again
                                </span>
                                <br>Once a phone successfully checks in, it's locked out for that event — no resubmitting, no rescanning. This is the correct setting for real events.
                            </div>
                        @else
                            <div class="small" style="color:#9b7b6e;">
                                <span class="badge rounded-pill mb-1" style="background:rgba(217,164,6,.15);color:#b8860b;">
                                    <i class="bi bi-unlock me-1"></i>Scan Again Allowed
                                </span>
                                <br><strong>Testing mode.</strong> The same phone can check in again and again. A "Scan Again" button appears after every submission. Remember to turn this back on before a real event.
                            </div>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('admin.events.toggleDeviceLock') }}">
                        @csrf
                        <button type="submit" class="btn btn-sm {{ $deviceLockEnabled ? 'btn-outline-secondary' : 'btn-primary' }}" style="white-space:nowrap;">
                            {{ $deviceLockEnabled ? 'Turn Off' : 'Turn On' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════
     Archived Events Modal — replaces the old separate page
     ═══════════════════════════════════════════════════ --}}
<div class="modal fade" id="archivedModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-archive me-2" style="color:#9b7b6e"></i>Archived Events</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="max-height:70vh;overflow-y:auto;">
                @if($archivedEvents->isEmpty())
                    <p class="text-center py-5" style="color:#9b7b6e;">No archived events.</p>
                @else
                    @foreach($archivedEvents as $archivedEvent)
                    <div class="d-flex align-items-center gap-3 p-2 mb-2" style="border:1px solid #f0e4dc;border-radius:12px;">
                        <div style="width:44px;height:44px;border-radius:10px;overflow:hidden;background:#f0e4dc;flex-shrink:0;">
                            @if($archivedEvent->poster_url)
                                <img src="{{ $archivedEvent->poster_url }}" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;">
                            @endif
                        </div>
                        <div class="flex-fill">
                            <div class="fw-semibold" style="color:#2d1f1c;">{{ $archivedEvent->name }}</div>
                            <div class="small" style="color:#9b7b6e;">{{ $archivedEvent->start_date->format('M d, Y') }} · Archived {{ $archivedEvent->updated_at->format('M d, Y') }}</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-light restore-btn" style="border:1px solid #f0e4dc;color:#0d9488;"
                                data-id="{{ $archivedEvent->id }}" data-name="{{ $archivedEvent->name }}">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Restore
                        </button>
                    </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════
     Poster modal — ONE shared instance for the whole list
     (not per-row like Edit, since content is populated via
     JS from each row's data-* attributes instead of being
     server-rendered per event — much lighter for a list page).
     Same "print just this modal" technique as show.blade.php
     and the Attractions QR poster modal.
     ═══════════════════════════════════════════════════ --}}
<style>
    /* Custom page size matching the poster card's actual dimensions —
       without this, "Save as PDF" defaults to a full Letter/A4 page and
       the (narrow, modal-md-width) poster just sits small at the top
       with a large blank area below it. Chrome respects @page size
       when the print destination is "Save as PDF", producing a PDF
       sized to the content instead of a full sheet of paper. (Note:
       the date/title/URL/page-number lines some browsers still print
       are their own default print header/footer — a browser print-
       dialog setting, not something CSS can reliably suppress; usually
       under "More settings" → uncheck "Headers and footers".) */
    @page { size: 5.4in 6.9in; margin: 0; }
    @media print {
        body > *:not(#posterModal) { display: none !important; }
        #posterModal {
            position: static !important; display: block !important;
            background: none !important; padding: 0 !important;
        }
        #posterModal .modal-dialog { max-width: 100% !important; margin: 0 !important; }
        #posterModal .modal-content { border: none !important; box-shadow: none !important; }
        #posterModal .poster-no-print { display: none !important; }
    }
    #posterModal .poster-icon-btn {
        width: 32px; height: 32px; padding: 0; border: none; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        transition: background-color .18s ease, transform .12s ease;
        opacity: 1; margin: 0; color: #5c4038;
    }
    #posterModal .poster-icon-btn:hover { background-color: rgba(13,148,136,.1); transform: scale(1.06); }
    #posterModal .poster-icon-btn:active { transform: scale(.94); }
    /* Floating over the photo needs a persistent (not just on-hover)
       translucent backdrop, since the button must stay legible no
       matter how bright or busy the photo underneath is. */
    #posterModal .poster-icon-btn-onphoto {
        background-color: rgba(0,0,0,.38); color: #fff; backdrop-filter: blur(2px);
    }
    #posterModal .poster-icon-btn-onphoto:hover { background-color: rgba(0,0,0,.55); }
</style>
<div class="modal fade" id="posterModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content" style="border-radius:20px;overflow:hidden;">
            <div class="modal-body p-0" id="posterModalBody">
                <div id="posterModalPhotoWrap" style="position:relative;width:100%;height:260px;background:linear-gradient(135deg,#7a1a1a,#c73e2f);">
                    <img id="posterModalPhoto" src="" style="width:100%;height:260px;object-fit:cover;display:none;">
                    {{-- Gradient scrim so the overlaid title stays legible
                         over any photo, same technique as the slideshow's
                         own caption gradient. --}}
                    <div style="position:absolute;inset:0;background:linear-gradient(to top, rgba(0,0,0,.82) 0%, rgba(0,0,0,.15) 55%, transparent 100%);"></div>

                    <div class="d-flex align-items-center gap-1 poster-no-print" style="position:absolute;top:10px;right:10px;">
                        <button type="button" class="btn poster-icon-btn poster-icon-btn-onphoto" onclick="downloadEventPoster('posterModalBody')" title="Download Poster">
                            <i class="bi bi-download"></i>
                        </button>
                        <button type="button" class="btn poster-icon-btn poster-icon-btn-onphoto" data-bs-dismiss="modal" aria-label="Close" title="Close">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>

                    {{-- Title, hero-style, sitting directly on the image —
                         same IDs as before, JS wiring untouched. --}}
                    <div style="position:absolute;left:0;right:0;bottom:0;padding:16px 20px;">
                        <div class="text-uppercase small fw-bold mb-1" id="posterModalType" style="color:#ff9a8d;letter-spacing:.06em;font-size:.68rem;">Wonderful Opol — Event</div>
                        <h4 class="fw-bold mb-0" id="posterModalName" style="color:#fff;text-shadow:0 1px 6px rgba(0,0,0,.4);"></h4>
                    </div>
                </div>
                <div class="px-4 pt-3 pb-2">
                    <div class="d-flex gap-2 mb-1" style="font-size:.85rem;">
                        <span>📅</span>
                        <span id="posterModalDate" style="color:#5c4038;"></span>
                    </div>
                    <div class="d-flex gap-2 mb-1 poster-modal-location" style="display:none;font-size:.85rem;">
                        <span>📍</span>
                        <span id="posterModalLocation" style="color:#5c4038;"></span>
                    </div>
                    <div class="d-flex gap-2 poster-modal-contact" style="display:none;font-size:.85rem;">
                        <span>☎️</span>
                        <span id="posterModalContact" style="color:#5c4038;"></span>
                    </div>
                </div>

                <div class="text-center py-3" style="border-top:1.5px dashed #f0e4dc;">
                    <img id="posterModalQr" src="" style="width:170px;height:170px;">
                    <div class="fw-bold small mt-2" style="color:#0d9488;">Scan to Check In</div>
                    <div class="small px-4" style="color:#9b7b6e;">Point your phone's camera at this code to record your attendance.</div>
                </div>

                <div class="text-center py-2 poster-no-print" style="background:#fefcf8;color:#9b7b6e;font-size:.75rem;">Opol Tourism Office · Misamis Oriental, Philippines</div>
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════
     Archive confirmation modal
     ═══════════════════════════════════════════════════ --}}
<div class="modal fade" id="archiveModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(232,93,79,0.1);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-archive" style="font-size:1.75rem;color:#e85d4f"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#2d1f1c;">Archive this event?</h5>
                <p class="small mb-3" style="color:#9b7b6e">"<span id="archiveEventName"></span>" will be hidden from tourists and moved to Archived. You can restore it anytime.</p>
                <form method="POST" id="archiveForm">
                    @csrf
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                        <button type="submit" class="btn btn-danger">Yes, archive</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════
     Restore confirmation modal — opened from inside the
     Archived modal above (closes that one first, since
     Bootstrap doesn't stack modals cleanly by default)
     ═══════════════════════════════════════════════════ --}}
<div class="modal fade" id="restoreModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(13,148,136,0.1);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-arrow-counterclockwise" style="font-size:1.75rem;color:#0d9488"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#2d1f1c;">Restore this event?</h5>
                <p class="small mb-3" style="color:#9b7b6e">"<span id="restoreEventName"></span>" will become visible to tourists again.</p>
                <form method="POST" id="restoreForm">
                    @csrf
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal" style="border-color:#f0e4dc;color:#5c4038;border-radius:10px;">Cancel</button>
                        <button type="submit" class="btn btn-primary">Yes, restore</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js" defer></script>
<script>
// Chart is built the first time the Statistics modal is actually
// opened, not on page load — Chart.js can't correctly size a canvas
// that's sitting inside a display:none Bootstrap modal, so building it
// eagerly on page load produces a squashed/blank chart.
let attendanceChartInstance = null;
document.getElementById('statisticsModal')?.addEventListener('shown.bs.modal', function () {
    if (attendanceChartInstance) return; // already built, don't recreate on every open
    const canvas = document.getElementById('attendanceChart');
    if (!canvas) return;

    const labels = @json($chartLabels);
    const data   = @json($chartData);

    attendanceChartInstance = new Chart(canvas, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Check-ins',
                data: data,
                borderColor: '#0d9488',
                backgroundColor: 'rgba(13,148,136,0.12)',
                pointBackgroundColor: '#0d9488',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                borderWidth: 2.5,
                tension: 0.35,
                fill: true,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } },
                x: { ticks: { autoSkip: false, maxRotation: 40, minRotation: 0 } },
            },
        },
    });
});
</script>
<script>
// Renders the poster card to an actual PNG and triggers a real file
// download — replaces the old window.print() approach, which only
// opened the browser's print dialog and made the person manually
// choose "Save as PDF" themselves rather than downloading directly.
async function downloadEventPoster(bodyId, explicitSlug) {
    const el = document.getElementById(bodyId);
    if (!el) return;

    // Hide the floating download/close buttons during capture so they
    // don't get baked into the downloaded image.
    const btnRow = el.querySelector('.poster-no-print');
    const prevVisibility = btnRow ? btnRow.style.visibility : null;
    if (btnRow) btnRow.style.visibility = 'hidden';

    try {
        const canvas = await html2canvas(el, { scale: 2, useCORS: true, backgroundColor: '#ffffff' });
        let slug = explicitSlug;
        if (!slug) {
            const nameEl = document.getElementById('posterModalName');
            const rawName = (nameEl?.textContent || 'event').trim();
            slug = rawName.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '') || 'event';
        }

        const link = document.createElement('a');
        link.download = `poster-${slug}.png`;
        link.href = canvas.toDataURL('image/png');
        link.click();
    } catch (err) {
        console.error('Poster download failed', err);
        alert('Could not generate the poster image. Please try again.');
    } finally {
        if (btnRow) btnRow.style.visibility = prevVisibility || '';
    }
}

document.querySelectorAll('.poster-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        const d = this.dataset;
        document.getElementById('posterModalName').textContent = d.name;
        document.getElementById('posterModalType').textContent = 'Wonderful Opol — ' + d.type;
        document.getElementById('posterModalDate').textContent = d.date;
        document.getElementById('posterModalQr').src = d.qr;

        const photoEl = document.getElementById('posterModalPhoto');
        if (d.poster) { photoEl.src = d.poster; photoEl.style.display = 'block'; }
        else { photoEl.style.display = 'none'; }

        const locRow = document.querySelector('.poster-modal-location');
        if (d.location) {
            let locText = d.location;
            if (d.venue) locText += ' — ' + d.venue;
            document.getElementById('posterModalLocation').textContent = locText;
            locRow.style.display = 'flex';
        } else {
            locRow.style.display = 'none';
        }

        const contactRow = document.querySelector('.poster-modal-contact');
        if (d.contact) {
            document.getElementById('posterModalContact').textContent = d.contact;
            contactRow.style.display = 'flex';
        } else {
            contactRow.style.display = 'none';
        }

        new bootstrap.Modal(document.getElementById('posterModal')).show();
    });
});

document.querySelectorAll('.archive-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('archiveEventName').textContent = this.dataset.name;
        document.getElementById('archiveForm').action = `/admin/events/${this.dataset.id}/archive`;
        new bootstrap.Modal(document.getElementById('archiveModal')).show();
    });
});

// Restore buttons live inside the already-open Archived modal — close
// that one first, then open the restore confirmation, since stacking
// two Bootstrap modals at once needs extra setup this page doesn't have.
document.querySelectorAll('.restore-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('restoreEventName').textContent = this.dataset.name;
        document.getElementById('restoreForm').action = `/admin/events/${this.dataset.id}/restore`;

        const archivedModalEl = document.getElementById('archivedModal');
        const archivedModal = bootstrap.Modal.getInstance(archivedModalEl);
        archivedModal?.hide();

        archivedModalEl.addEventListener('hidden.bs.modal', function openRestore() {
            new bootstrap.Modal(document.getElementById('restoreModal')).show();
            archivedModalEl.removeEventListener('hidden.bs.modal', openRestore);
        });
    });
});

// If the page reloaded with validation errors, reopen whichever
// modal (Add, or the specific Edit-{id}) the form was actually
// submitted from — otherwise the errors show at the top of the page
// with no visible connection to the form that caused them.
@if($errors->any() && old('form_context'))
    document.addEventListener('DOMContentLoaded', function () {
        const context = @json(old('form_context'));
        const modalId = context === 'create' ? 'addEventModal' : `editEventModal-${context.replace('edit-', '')}`;
        const el = document.getElementById(modalId);
        if (el) new bootstrap.Modal(el).show();
    });
@endif

// ── Spinner on every processing button ──────────────────────────
// Covers every form on this page automatically: Add Event, every
// per-row Edit Event modal, Archive confirm, Restore confirm — no
// per-form wiring needed, and it'll pick up any form added later too.
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return; // e.g. the date-order validator above blocked this submit
        const btn = this.querySelector('button[type="submit"]');
        if (!btn || btn.disabled) return;
        btn.dataset.originalHtml = btn.innerHTML;
        btn.disabled = true;
        const isDelete = btn.classList.contains('btn-danger');
        const label = isDelete ? 'Processing...' : (this.enctype === 'multipart/form-data' ? 'Uploading...' : 'Saving...');
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status"></span>${label}`;
    });
});
</script>
@endpush
@endsection