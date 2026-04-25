@extends('layouts.app')
@section('title', 'Tour Guide Ratings')

@section('content')
<div class="d-flex">
    @include('components.sidebar')

    <div class="main-content flex-grow-1">
        <div class="d-flex align-items-center gap-3 mb-4">
            <a href="{{ route('admin.tourguides.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div>
                <h2 class="fw-bold mb-1">⭐ Tour Guide Ratings</h2>
                <p class="text-muted mb-0">All tourist reviews and ratings</p>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                @if($ratings->isEmpty())
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-star" style="font-size:3rem"></i>
                        <p class="mt-2">No ratings yet.</p>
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
                                    <th>Review</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ratings as $r)
                                <tr>
                                    <td>{{ $r->tourist->full_name ?? '—' }}</td>
                                    {{-- ✅ Fixed: guide comes through booking relationship --}}
                                    <td>{{ $r->booking->tourGuide->full_name ?? '—' }}</td>
                                    <td>{{ $r->booking->package->name ?? '—' }}</td>
                                    <td>
                                        @for($i = 1; $i <= 5; $i++)
                                            <i class="bi bi-star-fill {{ $i <= $r->rating ? 'text-warning' : 'text-muted opacity-25' }}" style="font-size:13px"></i>
                                        @endfor
                                    </td>
                                    {{-- ✅ Fixed: was $r->review, correct column is comment --}}
                                    <td>{{ $r->comment ? Str::limit($r->comment, 80) : '—' }}</td>
                                    <td class="text-muted small">{{ \Carbon\Carbon::parse($r->created_at)->format('M d, Y') }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-3 py-2">{{ $ratings->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
