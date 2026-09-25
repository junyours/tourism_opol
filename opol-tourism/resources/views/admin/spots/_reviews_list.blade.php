{{-- admin/spots/_reviews_list.blade.php
     Fragment only — no <html>/@extends here. Rendered both on the normal
     page load (via @include) and returned as `html` inside the JSON
     response show() sends for AJAX search/pagination/delete calls, so the
     reviews section never needs a full page reload. --}}
@if($reviews->count() > 0)
    <div class="list-group list-group-flush review-list">
        @foreach($reviews as $review)
            @php
                $reviewerName = $review->is_anonymous ? ($review->anonymous_name ?: 'Anonymous') : ($review->full_name ?? 'Anonymous');
                $initials = collect(explode(' ', trim($reviewerName)))->map(fn($p) => mb_substr($p, 0, 1))->take(2)->implode('');
            @endphp
            <div class="list-group-item review-row" id="review-{{ $review->id }}">
                <div class="d-flex align-items-center gap-2">
                    <div class="review-avatar flex-shrink-0">{{ strtoupper($initials) ?: '?' }}</div>
                    <div class="flex-grow-1" style="min-width:0;">
                        <div class="d-flex align-items-center gap-2 flex-wrap review-meta">
                            <span class="fw-semibold small">{{ $reviewerName }}</span>
                            <span class="text-warning review-stars">
                                @for($i = 1; $i <= 5; $i++)
                                    <i class="bi {{ $i <= $review->rating ? 'bi-star-fill' : 'bi-star' }}"></i>
                                @endfor
                            </span>
                            @if($review->flagged)
                                <i class="bi bi-flag-fill text-danger" title="Flagged"></i>
                            @endif
                            <span class="text-muted review-date">
                                {{ \Carbon\Carbon::parse($review->created_at)->format('M d, Y') }}
                            </span>
                        </div>
                        <div class="text-muted small text-truncate review-snippet">
                            @if($review->title)<span class="fw-semibold text-body">{{ $review->title }}</span> — @endif
                            {{ $review->comment ?: 'No written comment.' }}
                        </div>
                    </div>
                    <div class="d-flex gap-1 flex-shrink-0">
                        <button type="button" class="btn btn-sm btn-icon btn-outline-secondary" title="View full review"
                            onclick="openReviewModal(this)"
                            data-name="{{ $reviewerName }}"
                            data-rating="{{ $review->rating }}"
                            data-title="{{ $review->title }}"
                            data-comment="{{ $review->comment }}"
                            data-date="{{ \Carbon\Carbon::parse($review->created_at)->format('M d, Y h:i A') }}"
                            data-flagged="{{ $review->flagged ? '1' : '0' }}"
                            data-flagged-reason="{{ $review->flagged_reason }}"
                            data-images='@json($review->image_urls)'
                            data-delete-url="{{ route('admin.spots.reviews.destroy', [$spot->id, $review->id]) }}">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-icon btn-outline-danger js-delete-review" title="Delete review"
                            data-url="{{ route('admin.spots.reviews.destroy', [$spot->id, $review->id]) }}">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="p-3">
        {{ $reviews->links('pagination::bootstrap-5') }}
    </div>
@else
    <p class="text-muted text-center py-4 mb-0">
        @if(request('reviews_search'))
            No reviews match "{{ request('reviews_search') }}".
        @else
            No reviews yet.
        @endif
    </p>
@endif