@extends('layouts.app')

@section('title', $event->name . ' - Opol Tourism')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="container-fluid pt-3 pb-4">

            <div class="d-flex justify-content-between align-items-center mb-3">
                <a href="{{ route('admin.events.index') }}" class="btn btn-light btn-sm" style="border:1px solid #f0e4dc;"><i class="bi bi-arrow-left"></i></a>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;" data-bs-toggle="modal" data-bs-target="#editEventModal"><i class="bi bi-pencil me-1"></i> Edit</button>
                    <button type="button" class="btn btn-light" style="border:1px solid #f0e4dc;color:#e85d4f;" data-bs-toggle="modal" data-bs-target="#archiveModal">
                        <i class="bi bi-archive me-1"></i> Archive
                    </button>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-8">

                    {{-- ══════════════════════════════════════
                         SLIDESHOW — featured + gallery images
                         Same mechanic as Tourist Attractions' show page
                    ══════════════════════════════════════ --}}
                    @php
                        $allImages = [];
                        if ($event->poster_url) {
                            $allImages[] = [
                                'url'     => $event->poster_url,
                                'caption' => $event->name,
                                'tag'     => $event->type_label ?? null,
                            ];
                        }
                        if ($event->images && count($event->images) > 0) {
                            foreach ($event->images as $img) {
                                $allImages[] = [
                                    'url'     => $img,
                                    'caption' => $event->name . ' — Gallery',
                                    'tag'     => 'Gallery',
                                ];
                            }
                        }
                    @endphp

                    @if(count($allImages) > 0)
                    <div class="card mb-4 overflow-hidden border-0 shadow-sm">
                        <div class="spot-slideshow" id="spotSlideshow">

                            <div class="spot-slides" id="spotSlides">
                                @foreach($allImages as $i => $img)
                                    <div class="spot-slide {{ $i === 0 ? 'active' : '' }}" data-index="{{ $i }}">
                                        <img src="{{ $img['url'] }}" alt="{{ $img['caption'] }}" decoding="async" @if($i > 0) loading="lazy" @else fetchpriority="high" @endif>
                                        <div class="spot-slide-overlay"></div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="position-absolute top-0 start-0 m-3" style="z-index:20;">
                                @if($event->type === 'activity')
                                    <span class="badge fs-6" style="background:#0d9488;">Activity</span>
                                @else
                                    <span class="badge fs-6" style="background:#e85d4f;">Event</span>
                                @endif
                            </div>

                            <div class="position-absolute top-0 end-0 m-3" style="z-index:20;">
                                <span class="badge bg-secondary fs-6 text-capitalize">{{ $event->computed_status === 'past' ? 'Ended' : $event->computed_status }}</span>
                            </div>

                            <div class="spot-caption" id="spotCaption"></div>

                            @if(count($allImages) > 1)
                            <div class="spot-dots" id="spotDots">
                                @foreach($allImages as $i => $img)
                                    <button class="spot-dot {{ $i === 0 ? 'active' : '' }}" data-goto="{{ $i }}"></button>
                                @endforeach
                            </div>
                            @endif

                            <div class="spot-progress" id="spotProgress"></div>

                            @if(count($allImages) > 1)
                            <button class="spot-arrow spot-arrow-prev" id="spotPrev">
                                <i class="bi bi-chevron-left"></i>
                            </button>
                            <button class="spot-arrow spot-arrow-next" id="spotNext">
                                <i class="bi bi-chevron-right"></i>
                            </button>
                            @endif

                        </div><!-- /.spot-slideshow -->

                        @if(count($allImages) > 1)
                        <div class="spot-thumbs" id="spotThumbs">
                            @foreach($allImages as $i => $img)
                                <div class="spot-thumb {{ $i === 0 ? 'active' : '' }}" data-goto="{{ $i }}">
                                    <img src="{{ $img['url'] }}" alt="thumb {{ $i + 1 }}" loading="lazy" decoding="async">
                                </div>
                            @endforeach
                        </div>
                        @endif

                    </div><!-- /.card -->
                    @else
                    <div class="card mb-4">
                        <div class="card-body bg-light rounded d-flex align-items-center justify-content-center" style="height:250px;">
                            <div class="text-center text-muted">
                                <i class="bi bi-image display-1"></i>
                                <p class="mt-2">No photos yet</p>
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#editEventModal">
                                    <i class="bi bi-upload"></i> Add Photos
                                </button>
                            </div>
                        </div>
                    </div>
                    @endif

                    <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-3" style="color:#2d1f1c;">Details</h6>
                            @if($event->description)
                                <p class="mb-3" style="color:#5c4038;">{{ $event->description }}</p>
                            @endif
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="small fw-semibold" style="color:#9b7b6e;">DATE</div>
                                    <div style="color:#2d1f1c;">
                                        {{ $event->start_date->format('M d, Y g:i A') }}
                                        @if(!$event->start_date->isSameDay($event->end_date))
                                            <br>to {{ $event->end_date->format('M d, Y g:i A') }}
                                        @else
                                            – {{ $event->end_date->format('g:i A') }}
                                        @endif
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="small fw-semibold" style="color:#9b7b6e;">LOCATION</div>
                                    <div style="color:#2d1f1c;">{{ $event->location ?? '—' }}</div>
                                    @if($event->venue)<div class="small" style="color:#9b7b6e;">{{ $event->venue }}</div>@endif
                                </div>
                                @if($event->contact_person || $event->contact_phone || $event->contact_email)
                                <div class="col-md-6">
                                    <div class="small fw-semibold" style="color:#9b7b6e;">CONTACT</div>
                                    <div style="color:#2d1f1c;">{{ $event->contact_person ?? '—' }}</div>
                                    @if($event->contact_phone)<div class="small" style="color:#9b7b6e;">{{ $event->contact_phone }}</div>@endif
                                    @if($event->contact_email)<div class="small" style="color:#9b7b6e;">{{ $event->contact_email }}</div>@endif
                                </div>
                                @endif
                                @if($event->max_attendees)
                                <div class="col-md-6">
                                    <div class="small fw-semibold" style="color:#9b7b6e;">CAPACITY</div>
                                    <div style="color:#2d1f1c;">{{ $event->max_attendees }} max attendees</div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Recent check-ins --}}
                    <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Check-ins</h6>
                                <span class="badge rounded-pill" style="background:rgba(13,148,136,.1);color:#0d9488;font-size:.85rem;">
                                    {{ $attendeeCount }} total
                                </span>
                            </div>
                            @if($recentCheckIns->isEmpty())
                                <p class="small mb-0" style="color:#9b7b6e;">No one has checked in yet.</p>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0">
                                        <thead><tr><th>Name</th><th>Sex</th><th>Origin</th><th>Type</th><th>Time</th></tr></thead>
                                        <tbody>
                                            @foreach($recentCheckIns as $c)
                                            <tr>
                                                <td>{{ $c->name }}</td>
                                                <td>{{ $c->sex ?? '—' }}</td>
                                                <td class="text-capitalize">{{ str_replace('_',' ',$c->origin ?? '—') }}@if(($c->origin ?? null) === 'foreign' && !empty($c->country ?? null)) <span class="text-muted">· {{ $c->country }}</span>@endif</td>
                                                <td class="text-capitalize">{{ str_replace('_',' ',$c->visit_type) }}</td>
                                                <td class="small" style="color:#9b7b6e;">{{ \Carbon\Carbon::parse($c->checked_in_at)->format('M d, g:i A') }}</td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if($recentCheckIns->hasPages())
                                    <div class="mt-3">{{ $recentCheckIns->links() }}</div>
                                @endif
                            @endif
                        </div>
                    </div>

                </div>

                <div class="col-lg-4">
                    <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
                        <div class="card-body p-4 text-center">
                            <h6 class="fw-bold mb-3" style="color:#2d1f1c;">Check-in QR Code</h6>
                            @if($event->qr_code_url)
                                <img src="{{ $event->qr_code_url }}" style="width:100%;max-width:220px;border:1px solid #f0e4dc;border-radius:12px;padding:12px;background:#fff;">
                                <div class="d-grid gap-2 mt-3">
                                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#posterModal">
                                        <i class="bi bi-file-earmark-image me-1"></i> View / Download Poster
                                    </button>
                                    <form method="POST" action="{{ route('admin.events.regenerateQR', $event->id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-light btn-sm w-100" style="border:1px solid #f0e4dc;">
                                            <i class="bi bi-arrow-clockwise me-1"></i> Regenerate QR
                                        </button>
                                    </form>
                                </div>
                            @else
                                <p class="small" style="color:#9b7b6e;">QR not generated yet.</p>
                                <form method="POST" action="{{ route('admin.events.regenerateQR', $event->id) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">Generate QR</button>
                                </form>
                            @endif
                        </div>
                    </div>

                    {{-- Demographics — fills the leftover sidebar space
                         below the QR card. CSS-only horizontal bars
                         rather than a canvas chart, since this column
                         is narrow and a real chart library would be
                         overkill for two small breakdowns. --}}
                    @if(true)
                    <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-3" style="color:#2d1f1c;">Attendee Breakdown</h6>

                            <div class="text-center mb-3 pb-3" style="border-bottom:1px solid #f0e4dc;">
                                <div class="fw-bold" style="font-size:1.6rem;color:#0d9488;">{{ $attendeeCount }}</div>
                                <div class="small" style="color:#9b7b6e;">Total Check-ins</div>
                            </div>

                            <div class="small fw-semibold mb-2" style="color:#9b7b6e;text-transform:uppercase;letter-spacing:.03em;font-size:.7rem;">By Sex</div>
                            @php
                                $sexRows = [
                                    ['label' => 'Male',   'count' => $maleCount,   'color' => '#0d6efd', 'icon' => 'bi-gender-male'],
                                    ['label' => 'Female', 'count' => $femaleCount, 'color' => '#e85d4f', 'icon' => 'bi-gender-female'],
                                ];
                                $unspecifiedSex = $attendeeCount - $maleCount - $femaleCount;
                            @endphp
                            @foreach($sexRows as $row)
                            <div class="mb-2">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span style="color:#5c4038;"><i class="bi {{ $row['icon'] }} me-1"></i>{{ $row['label'] }}</span>
                                    <span class="fw-semibold" style="color:#2d1f1c;">{{ $row['count'] }}</span>
                                </div>
                                <div style="height:6px;border-radius:99px;background:#f0e4dc;overflow:hidden;">
                                    <div style="height:100%;border-radius:99px;background:{{ $row['color'] }};width:{{ $attendeeCount > 0 ? round($row['count'] / $attendeeCount * 100) : 0 }}%;"></div>
                                </div>
                            </div>
                            @endforeach
                            @if($unspecifiedSex > 0)
                                <div class="small mb-3" style="color:#9b7b6e;">{{ $unspecifiedSex }} unspecified</div>
                            @endif

                            <div class="small fw-semibold mb-2 mt-3" style="color:#9b7b6e;text-transform:uppercase;letter-spacing:.03em;font-size:.7rem;">By Origin</div>
                            @php
                                $originLabels = [
                                    'opol'             => 'Opol',
                                    'misamis_oriental' => 'Misamis Oriental',
                                    'other_province'   => 'Other Province',
                                    'foreign'          => 'Foreign Country',
                                ];
                                $originColors = [
                                    'opol'             => '#0d9488',
                                    'misamis_oriental' => '#0d6efd',
                                    'other_province'   => '#e8a13d',
                                    'foreign'          => '#e85d4f',
                                ];
                            @endphp
                            @foreach($originLabels as $key => $label)
                            @php $count = $originCounts[$key] ?? 0; @endphp
                            <div class="mb-2">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span style="color:#5c4038;">{{ $label }}</span>
                                    <span class="fw-semibold" style="color:#2d1f1c;">{{ $count }}</span>
                                </div>
                                <div style="height:6px;border-radius:99px;background:#f0e4dc;overflow:hidden;">
                                    <div style="height:100%;border-radius:99px;background:{{ $originColors[$key] }};width:{{ $attendeeCount > 0 ? round($count / $attendeeCount * 100) : 0 }}%;"></div>
                                </div>
                            </div>
                            @endforeach

                        </div>
                    </div>

                    {{-- Foreign attendees by country — own card, top 5, "View all" opens the full list --}}
                    <div class="card mb-3" style="border-radius:14px;border:1px solid #f0e4dc;">
                        <div class="card-body p-4">
                            @php
                                $topCountries = $countryRows->take(5);
                                $maxCountry   = $countryRows->max('total') ?: 1;
                            @endphp
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="fw-bold mb-0" style="color:#2d1f1c;">Foreign Visitors by Country</h6>
                                @if($countryRows->count() > 5)
                                    <button type="button" class="btn btn-sm btn-light py-0 px-2" style="border:1px solid #f0e4dc;color:#e85d4f;font-size:.7rem;font-weight:700;border-radius:999px;" data-bs-toggle="modal" data-bs-target="#countryModal">View all</button>
                                @endif
                            </div>
                            @forelse($topCountries as $row)
                            <div class="mb-2">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span style="color:#5c4038;">{{ $row->country }}</span>
                                    <span class="fw-semibold" style="color:#2d1f1c;">{{ $row->total }}</span>
                                </div>
                                <div style="height:6px;border-radius:99px;background:#f0e4dc;overflow:hidden;">
                                    <div style="height:100%;border-radius:99px;background:#e85d4f;width:{{ round($row->total / $maxCountry * 100) }}%;"></div>
                                </div>
                            </div>
                            @empty
                                <div class="small" style="color:#9b7b6e;">No country data yet.</div>
                            @endforelse
                        </div>
                    </div>
                    @endif
                </div>
            </div>

        </div>
    </div>
</div>

{{-- All countries of foreign attendees --}}
<div class="modal fade" id="countryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" style="color:#2d1f1c;"><i class="bi bi-globe-americas me-2" style="color:#e85d4f"></i>Foreign Visitors by Country</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="max-height:60vh;overflow-y:auto;">
                @foreach($countryRows as $i => $row)
                <div class="d-flex justify-content-between small py-2" style="border-bottom:1px solid #f0e4dc;">
                    <span style="color:#5c4038;"><span style="color:#9b7b6e;display:inline-block;width:22px;">{{ $i + 1 }}</span>{{ $row->country }}</span>
                    <span class="fw-semibold" style="color:#2d1f1c;">{{ $row->total }}</span>
                </div>
                @endforeach
            </div>
            <div class="modal-footer small" style="color:#9b7b6e;justify-content:flex-start;">
                {{ $countryRows->count() }} {{ \Illuminate\Support\Str::plural('country', $countryRows->count()) }} · {{ $countryRows->sum('total') }} foreign {{ \Illuminate\Support\Str::plural('attendee', $countryRows->sum('total')) }}
            </div>
        </div>
    </div>
</div>

{{-- Poster modal — same "print just this modal" technique as the
     Attractions QR poster modal: a @media print rule hides everything
     on the page except this modal's content, so window.print() from
     here only prints the poster, not the whole admin page behind it. --}}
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
                <div style="position:relative;width:100%;height:260px;">
                    @if($event->poster_url)
                        <img src="{{ $event->poster_url }}" style="width:100%;height:260px;object-fit:cover;">
                    @else
                        <div style="width:100%;height:260px;background:linear-gradient(135deg,#7a1a1a,#c73e2f);"></div>
                    @endif
                    {{-- Gradient scrim so the overlaid title stays legible
                         over any photo, same technique as the slideshow's
                         own caption gradient. --}}
                    <div style="position:absolute;inset:0;background:linear-gradient(to top, rgba(0,0,0,.82) 0%, rgba(0,0,0,.15) 55%, transparent 100%);"></div>

                    <div class="d-flex align-items-center gap-1 poster-no-print" style="position:absolute;top:10px;right:10px;">
                        <button type="button" class="btn poster-icon-btn poster-icon-btn-onphoto" onclick="downloadEventPoster('posterModalBody', '{{ \Illuminate\Support\Str::slug($event->name) }}')" title="Download Poster">
                            <i class="bi bi-download"></i>
                        </button>
                        <button type="button" class="btn poster-icon-btn poster-icon-btn-onphoto" data-bs-dismiss="modal" aria-label="Close" title="Close">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>

                    {{-- Title, hero-style, sitting directly on the image --}}
                    <div style="position:absolute;left:0;right:0;bottom:0;padding:16px 20px;">
                        <div class="text-uppercase small fw-bold mb-1" style="color:#ff9a8d;letter-spacing:.06em;font-size:.68rem;">Wonderful Opol — {{ $event->type_label ?? 'Event' }}</div>
                        <h4 class="fw-bold mb-0" style="color:#fff;text-shadow:0 1px 6px rgba(0,0,0,.4);">{{ $event->name }}</h4>
                    </div>
                </div>
                <div class="px-4 pt-3 pb-2">
                    <div class="d-flex gap-2 mb-1" style="font-size:.85rem;">
                        <span>📅</span>
                        <span style="color:#5c4038;">
                            <strong>{{ $event->start_date->format('M d, Y') }}</strong>
                            @if(!$event->start_date->isSameDay($event->end_date))
                                – <strong>{{ $event->end_date->format('M d, Y') }}</strong>
                            @endif
                            · {{ $event->start_date->format('g:i A') }}
                        </span>
                    </div>
                    @if($event->location)
                    <div class="d-flex gap-2 mb-1" style="font-size:.85rem;">
                        <span>📍</span>
                        <span style="color:#5c4038;"><strong>{{ $event->location }}</strong>@if($event->venue) — {{ $event->venue }}@endif</span>
                    </div>
                    @endif
                    @if($event->contact_person || $event->contact_phone)
                    <div class="d-flex gap-2" style="font-size:.85rem;">
                        <span>☎️</span>
                        <span style="color:#5c4038;">{{ $event->contact_person }}@if($event->contact_phone) · {{ $event->contact_phone }}@endif</span>
                    </div>
                    @endif
                </div>

                @if($event->qr_code_url)
                <div class="text-center py-3" style="border-top:1.5px dashed #f0e4dc;">
                    <img src="{{ $event->qr_code_url }}" style="width:170px;height:170px;">
                    <div class="fw-bold small mt-2" style="color:#0d9488;">Scan to Check In</div>
                    <div class="small px-4" style="color:#9b7b6e;">Point your phone's camera at this code to record your attendance.</div>
                </div>
                @endif

                <div class="text-center py-2 poster-no-print" style="background:#fefcf8;color:#9b7b6e;font-size:.75rem;">Opol Tourism Office · Misamis Oriental, Philippines</div>
            </div>
        </div>
    </div>
</div>

{{-- Edit Event modal — same shared form partial as index.blade.php's
     per-row modals, just one instance here since this page only has
     the one $event in scope. --}}
<div class="modal fade" id="editEventModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.events.update', $event->id) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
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

{{-- Archive confirmation modal --}}
<div class="modal fade" id="archiveModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(232,93,79,0.1);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                    <i class="bi bi-archive" style="font-size:1.75rem;color:#e85d4f"></i>
                </div>
                <h5 class="fw-bold mb-1" style="color:#2d1f1c;">Archive this event?</h5>
                <p class="small mb-3" style="color:#9b7b6e">It will be hidden from tourists and moved to Archived. You can restore it anytime.</p>
                <form method="POST" action="{{ route('admin.events.archive', $event->id) }}">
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

@if(count($allImages) > 0)
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" defer></script>
<script>
// Renders the poster card to an actual PNG and triggers a real file
// download — replaces the old window.print() approach, which only
// opened the browser's print dialog and made the person manually
// choose "Save as PDF" themselves rather than downloading directly.
async function downloadEventPoster(bodyId, explicitSlug) {
    const el = document.getElementById(bodyId);
    if (!el) return;

    const btnRow = el.querySelector('.poster-no-print');
    const prevVisibility = btnRow ? btnRow.style.visibility : null;
    if (btnRow) btnRow.style.visibility = 'hidden';

    try {
        const canvas = await html2canvas(el, { scale: 2, useCORS: true, backgroundColor: '#ffffff' });
        const slug = explicitSlug || 'event';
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
</script>
<script>
// ── Slideshow — same mechanics as Tourist Attractions' show page ──
(function () {
    const INTERVAL = 4000;

    const slidesWrap = document.getElementById('spotSlides');
    const dotsWrap   = document.getElementById('spotDots');
    const thumbsWrap = document.getElementById('spotThumbs');
    const caption    = document.getElementById('spotCaption');
    const progress   = document.getElementById('spotProgress');
    const prevBtn    = document.getElementById('spotPrev');
    const nextBtn    = document.getElementById('spotNext');

    if (!slidesWrap) return;

    const slideEls = Array.from(slidesWrap.querySelectorAll('.spot-slide'));
    const dotEls   = dotsWrap   ? Array.from(dotsWrap.querySelectorAll('.spot-dot'))     : [];
    const thumbEls = thumbsWrap ? Array.from(thumbsWrap.querySelectorAll('.spot-thumb')) : [];

    const slides = @json($allImages);

    if (!slideEls.length) return;

    let current = 0;
    let timer   = null;

    function showCaption(s) {
        if (!caption) return;
        caption.classList.remove('on');
        setTimeout(() => {
            caption.innerHTML =
                (s.tag ? `<div class="spot-caption-kicker">${s.tag}</div>` : '') +
                `<div class="spot-caption-title">${s.caption}</div>`;
            caption.classList.add('on');
        }, 220);
    }

    function syncDots(n)   { dotEls.forEach((d, i) => d.classList.toggle('active', i === n)); }
    function syncThumbs(n) { thumbEls.forEach((t, i) => t.classList.toggle('active', i === n)); }

    function startProgress() {
        if (!progress) return;
        progress.style.transition = 'none';
        progress.style.width = '0%';
        requestAnimationFrame(() => {
            progress.style.transition = `width ${INTERVAL}ms linear`;
            progress.style.width = '100%';
        });
    }

    function goTo(n) {
        slideEls[current].classList.remove('active');
        current = (n + slideEls.length) % slideEls.length;
        slideEls[current].classList.add('active');
        syncDots(current);
        syncThumbs(current);
        showCaption(slides[current]);
        startProgress();
    }

    function startAuto() {
        clearInterval(timer);
        if (slideEls.length > 1) timer = setInterval(() => goTo(current + 1), INTERVAL);
    }

    dotEls.forEach((d, i) => d.addEventListener('click', () => { goTo(i); startAuto(); }));
    thumbEls.forEach((t, i) => t.addEventListener('click', () => { goTo(i); startAuto(); }));
    prevBtn?.addEventListener('click', () => { goTo(current - 1); startAuto(); });
    nextBtn?.addEventListener('click', () => { goTo(current + 1); startAuto(); });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft')  { goTo(current - 1); startAuto(); }
        if (e.key === 'ArrowRight') { goTo(current + 1); startAuto(); }
    });

    showCaption(slides[0]);
    startProgress();
    startAuto();
})();

// ── Spinner on every processing button ──────────────────────────
// Covers every form on this page: Edit Event modal, Archive confirm,
// Regenerate QR — same pattern as index.blade.php.
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return; // e.g. the date-order / required-photo validators in _form.blade.php blocked this submit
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

<style>
.spot-slideshow { position: relative; overflow: hidden; border-radius: 12px 12px 0 0; background: #1a3a2a; height: 420px; }
.spot-slides { position: absolute; inset: 0; }
.spot-slide  { position: absolute; inset: 0; opacity: 0; transition: opacity 1.4s ease; }
.spot-slide img { width: 100%; height: 100%; object-fit: cover; display: block; }
.spot-slide.active { opacity: 1; }
.spot-slide-overlay {
    position: absolute; inset: 0;
    background: linear-gradient(to top, rgba(0,0,0,.72) 0%, rgba(0,0,0,.12) 50%, transparent 74%);
}
.spot-caption {
    position: absolute; bottom: 36px; left: 20px; right: 80px;
    z-index: 20; color: #fff;
    opacity: 0; transform: translateY(10px);
    transition: opacity .65s ease, transform .65s ease;
}
.spot-caption.on { opacity: 1; transform: translateY(0); }
.spot-caption-kicker {
    font-size: 9px; font-weight: 600; letter-spacing: .15em;
    text-transform: uppercase; color: #e85d4f; margin-bottom: 6px;
}
.spot-caption-title { font-size: 20px; font-weight: 700; line-height: 1.25; text-shadow: 0 1px 4px rgba(0,0,0,.4); }
.spot-dots { position: absolute; bottom: 36px; right: 16px; z-index: 20; display: flex; flex-direction: column; gap: 5px; }
.spot-dot { width: 3px; height: 3px; border-radius: 2px; background: rgba(255,255,255,.3); border: none; padding: 0; cursor: pointer; transition: all .35s ease; }
.spot-dot.active { height: 18px; background: #e85d4f; }
.spot-progress { position: absolute; left: 0; bottom: 0; height: 2px; background: #e85d4f; z-index: 20; width: 0%; }
.spot-arrow {
    position: absolute; top: 50%; transform: translateY(-50%);
    z-index: 20; background: rgba(0,0,0,.35); border: none;
    color: #fff; width: 36px; height: 36px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; cursor: pointer; backdrop-filter: blur(4px);
    transition: background .2s;
}
.spot-arrow:hover { background: rgba(232,93,79,.75); }
.spot-arrow-prev { left: 12px; }
.spot-arrow-next { right: 12px; }
.spot-thumbs { display: flex; gap: 6px; padding: 10px 12px; background: #f8f9fc; overflow-x: auto; border-radius: 0 0 12px 12px; scrollbar-width: thin; }
.spot-thumb { flex-shrink: 0; width: 64px; height: 52px; border-radius: 8px; overflow: hidden; border: 2px solid transparent; cursor: pointer; transition: border-color .2s, transform .2s; opacity: .65; }
.spot-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.spot-thumb:hover { opacity: 1; transform: translateY(-2px); }
.spot-thumb.active { border-color: #e85d4f; opacity: 1; box-shadow: 0 2px 8px rgba(232,93,79,.35); }
</style>
@endif
@endsection