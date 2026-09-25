@if($reviews->isEmpty())
    <div class="text-center text-muted py-3">
        <i class="bi bi-chat-square-text fs-4"></i>
        <p class="mt-2 mb-0 small">
            @if(request('reviews_search'))
                No reviews match your search.
            @else
                No reviews yet.
            @endif
        </p>
    </div>
@else
    @foreach($reviews as $review)
        @php
            $reviewName = $review->reviewer_name ?? 'Tourist';
            $initial    = strtoupper(substr($reviewName, 0, 1));
            $deleteUrl  = route('barangay.services.reviews.destroy', [$service->id, $review->id]);
            $reviewId   = 'svcRev_' . $review->id;
        @endphp
        <div class="review-row d-flex align-items-start gap-2 border-bottom py-2">
            <div class="review-avatar flex-shrink-0 mt-1">{{ $initial }}</div>
            <div class="flex-grow-1 min-w-0">
                <div class="review-meta d-flex align-items-center gap-2 flex-wrap">
                    <span class="fw-semibold text-truncate">{{ $reviewName }}</span>
                    <span class="review-date text-muted">
                        {{ \Carbon\Carbon::parse($review->created_at)->format('M d, Y') }}
                    </span>
                </div>
                <div class="review-stars text-warning">
                    @for($i = 1; $i <= 5; $i++)
                        {{ $i <= $review->rating ? '⭐' : '☆' }}
                    @endfor
                </div>
                @if($review->comment)
                    {{-- Inline expand instead of a separate detail modal —
                         simpler UX either way, and avoids relying on a
                         second modal for something this lightweight. --}}
                    <div class="review-snippet text-muted mt-1" id="{{ $reviewId }}_snippet"
                         style="max-height:2.7em;overflow:hidden;cursor:pointer;"
                         onclick="svcReviewToggle('{{ $reviewId }}')">
                        {{ $review->comment }}
                    </div>
                    @if(strlen($review->comment) > 80)
                        <button type="button" class="btn btn-link btn-sm p-0" style="font-size:.72rem;"
                                onclick="svcReviewToggle('{{ $reviewId }}')" id="{{ $reviewId }}_toggle">
                            Show more
                        </button>
                    @endif
                @endif
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger btn-icon flex-shrink-0"
                    title="Delete"
                    onclick="svcDeleteReview(this, '{{ $deleteUrl }}')">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    @endforeach

    <div class="pt-2" style="font-size:.8rem;">
        {{ $reviews->onEachSide(1)->links() }}
    </div>
@endif