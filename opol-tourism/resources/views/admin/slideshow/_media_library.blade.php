{{--
    Reusable media-library list — shown under a section's picker so
    previous uploads aren't just silently overwritten and orphaned on
    disk. Each item gets a "reuse" icon (points that section back at
    this file) and a "delete" icon (removes the DB row AND the file on
    disk, together — actually erases it, not just unlinks it).

    Expects:
      $libraryItems   - array of ['id','media_type','media_url','display_url','original_filename', ...]
      $libraryContext - one of hero|about|highlights|spots|get-app
--}}
@if(!empty($libraryItems))
<div class="mt-3 pt-3" style="border-top:1px dashed #f0e4dc;">
    <p class="small fw-semibold mb-2" style="color:#5c4038;">
        <i class="bi bi-collection me-1"></i>Previously uploaded ({{ count($libraryItems) }}) — reuse or delete
    </p>
    <div class="d-flex flex-wrap gap-2">
        @foreach($libraryItems as $item)
        <div class="d-flex align-items-center gap-2 p-2" style="border:1px solid #f0e4dc;border-radius:10px;background:#fff;">
            @if($item['media_type'] === 'image')
                <img src="{{ $item['display_url'] }}" alt="" loading="lazy" decoding="async" style="width:44px;height:32px;object-fit:cover;border-radius:6px;flex-shrink:0;">
            @else
                <div style="width:44px;height:32px;border-radius:6px;background:#0a1a24;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <i class="bi bi-play-fill" style="color:#2dd4bf;font-size:.8rem;"></i>
                </div>
            @endif
            <span class="small" style="color:#5c4038;max-width:100px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $item['original_filename'] ?? '' }}">
                {{ $item['original_filename'] ?? 'Untitled' }}
            </span>

            <form method="POST" action="{{ route('admin.slideshow.media.use', [$libraryContext, $item['id']]) }}" class="m-0">
                @csrf
                @method('PUT')
                <button type="submit" class="btn btn-sm btn-light p-1 d-flex align-items-center" title="Use this" style="border-color:#f0e4dc;">
                    <i class="bi bi-arrow-repeat" style="color:#0d9488;font-size:.85rem;"></i>
                </button>
            </form>

            <button type="button" class="btn btn-sm btn-light p-1 d-flex align-items-center lib-delete-btn" title="Delete permanently"
                    style="border-color:#f0e4dc;"
                    data-action="{{ route('admin.slideshow.media.delete', [$libraryContext, $item['id']]) }}">
                <i class="bi bi-trash3" style="color:#e85d4f;font-size:.85rem;"></i>
            </button>
        </div>
        @endforeach
    </div>
</div>
@endif