@extends('layouts.app')
@section('title', 'Tour Guide Ratings')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="d-flex align-items-center gap-3 mb-4">
            <a href="{{ route('admin.tourguides.packages') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <h2 class="fw-bold mb-1">⭐ Tour Guide Ratings</h2>
                <p class="text-muted mb-0">All tourist reviews and ratings</p>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Search --}}
        <form method="GET" action="{{ route('admin.tourguides.ratings') }}" class="d-flex gap-2 mb-3" style="max-width:420px;">
            <input type="text" name="search" value="{{ request('search') }}"
                   class="form-control form-control-sm" placeholder="Search by tourist, guide, or review text...">
            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
            @if(request('search'))
                <a href="{{ route('admin.tourguides.ratings') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg"></i></a>
            @endif
        </form>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                @if($ratings->isEmpty())
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-star" style="font-size:3rem"></i>
                        <p class="mt-2">
                            @if(request('search'))
                                No ratings match your search.
                            @else
                                No ratings yet.
                            @endif
                        </p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tourist</th>
                                    <th>Tour Guide</th>
                                    <th>Package</th>
                                    <th>Rating</th>
                                    <th style="width:280px;">Review</th>
                                    <th>Date</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ratings as $r)
                                @php $ratingId = 'tgr_' . $r->id; @endphp
                                <tr>
                                    <td>{{ $r->tourist->full_name ?? '—' }}</td>
                                    <td>{{ $r->booking->tourGuide->full_name ?? '—' }}</td>
                                    <td>{{ $r->booking->package->name ?? '—' }}</td>
                                    <td>
                                        @for($i = 1; $i <= 5; $i++)
                                            <i class="bi bi-star-fill {{ $i <= $r->rating ? 'text-warning' : 'text-muted opacity-25' }}" style="font-size:13px"></i>
                                        @endfor
                                    </td>
                                    <td>
                                        @if($r->comment)
                                            {{-- Inline expand instead of Str::limit() with no way to
                                                 read the rest — same pattern used on the service
                                                 detail page's own review list. --}}
                                            <div id="{{ $ratingId }}_snippet" style="max-height:2.6em;overflow:hidden;font-size:.85rem;">
                                                {{ $r->comment }}
                                            </div>
                                            @if(strlen($r->comment) > 90)
                                                <button type="button" class="btn btn-link btn-sm p-0" style="font-size:.72rem;"
                                                        onclick="tgrToggle('{{ $ratingId }}')" id="{{ $ratingId }}_toggle">
                                                    Show more
                                                </button>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-muted small">{{ \Carbon\Carbon::parse($r->created_at)->format('M d, Y') }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('admin.tourguides.ratings.destroy', $r->id) }}"
                                              onsubmit="return confirm('Permanently delete this rating? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-3 py-2">{{ $ratings->onEachSide(1)->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
function tgrToggle(id) {
    var snippet = document.getElementById(id + '_snippet');
    var toggle  = document.getElementById(id + '_toggle');
    if (!snippet) return;
    var expanded = snippet.style.maxHeight === 'none';
    snippet.style.maxHeight = expanded ? '2.6em' : 'none';
    if (toggle) toggle.textContent = expanded ? 'Show more' : 'Show less';
}
</script>
@endsection