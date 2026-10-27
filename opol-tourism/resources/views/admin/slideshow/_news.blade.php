{{--
    ═══════════════════════════════════════════════════════════
    News — Content Manager card.

    HOW TO USE: in admin/slideshow/index.blade.php, inside the same
    `landing` tab pane, add this line right after the Background Music
    card:

        @include('admin.slideshow._news')

    It expects $newsItems (passed by SlideshowController::index()).
    Self-contained: its own small script, no Bootstrap JS needed.
    ═══════════════════════════════════════════════════════════
--}}
<div class="landing-section-card landing-section-card-news" id="newsAdminCard">
    <div class="landing-section-head" id="section-news">
        <span class="landing-section-num" style="background:#28A9E2;">2</span>
        <div class="flex-grow-1">
            <h6 class="fw-bold mb-0" style="color:#2d1f1c;">News</h6>
            <p class="small mb-0" style="color:#9b7b6e;">Stories for the landing page's News section and the News pages. The newest story is the featured one.</p>
        </div>
        <span class="badge bg-light text-dark border">{{ count($newsItems ?? []) }} {{ count($newsItems ?? []) === 1 ? 'story' : 'stories' }}</span>
    </div>

    <div class="landing-section-body p-3">

        {{-- Add a story --}}
        <form action="{{ route('admin.slideshow.news.store') }}" method="POST" enctype="multipart/form-data" class="row g-2 mb-4">
            @csrf
            <div class="col-md-8">
                <label class="form-label small fw-semibold">Headline <span class="text-danger">*</span></label>
                <input type="text" name="title" class="form-control form-control-sm" maxlength="255" required value="{{ old('title') }}" placeholder="e.g. Opol marks Kabaya Festival with a week of events">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Tag <span class="text-muted fw-normal">(optional)</span></label>
                <input type="text" name="eyebrow" class="form-control form-control-sm" maxlength="100" value="{{ old('eyebrow') }}" placeholder="Featured news, Event, Notice…">
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Story <span class="text-danger">*</span></label>
                <textarea name="description" class="form-control form-control-sm" rows="5" maxlength="4000" required placeholder="Write the story. Leave a blank line between paragraphs.">{{ old('description') }}</textarea>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Photo <span class="text-muted fw-normal">(optional)</span></label>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                <small class="text-muted">JPG, PNG, WEBP · up to 20MB</small>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Date shown <span class="text-muted fw-normal">(default today)</span></label>
                <input type="date" name="published_at" class="form-control form-control-sm" value="{{ old('published_at') }}">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg"></i> Publish story</button>
            </div>
        </form>

        @if(empty($newsItems))
            <p class="text-muted small mb-0">No news yet. Until a story is added, the News section stays hidden on the landing page.</p>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:76px">Photo</th>
                            <th>Headline</th>
                            <th style="width:120px">Date</th>
                            <th style="width:80px" class="text-center">Visible</th>
                            <th style="width:130px" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($newsItems as $n)
                        <tr>
                            <td>
                                @if(!empty($n['display_url']))
                                    <img src="{{ $n['display_url'] }}" loading="lazy" decoding="async" alt="" style="width:68px;height:46px;object-fit:cover;border-radius:8px;border:1px solid #f0e4dc">
                                @else
                                    <div style="width:68px;height:46px;border-radius:8px;border:1px dashed #f0e4dc;display:flex;align-items:center;justify-content:center;color:#9b7b6e;"><i class="bi bi-card-text"></i></div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold" style="color:#2d1f1c">{{ $n['title'] }}</div>
                                <div class="small" style="color:#9b7b6e">
                                    @if(!empty($n['eyebrow']))<span class="me-1">{{ $n['eyebrow'] }} ·</span>@endif
                                    {{ \Illuminate\Support\Str::limit(strip_tags($n['description'] ?? ''), 70) }}
                                </div>
                            </td>
                            <td class="small" style="color:#5c4038">{{ !empty($n['created_at']) ? \Carbon\Carbon::parse($n['created_at'])->format('M j, Y') : '—' }}</td>
                            <td class="text-center">
                                <div class="form-check form-switch d-flex justify-content-center mb-0">
                                    <input class="form-check-input news-toggle" type="checkbox" role="switch" data-id="{{ $n['id'] }}" {{ $n['is_active'] ? 'checked' : '' }} style="cursor:pointer;width:2.5em;height:1.25em;">
                                </div>
                            </td>
                            <td class="pe-3">
                                <div class="d-flex align-items-center justify-content-end gap-2">
                                    <button type="button" class="btn btn-sm news-edit-btn" data-target="newsEdit_{{ $n['id'] }}" title="Edit"
                                            style="border:1.5px solid rgba(45,106,79,0.4);color:#2d6a4f;border-radius:8px;background:rgba(45,106,79,0.06);padding:5px 12px;">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form action="{{ route('admin.slideshow.news.destroy', $n['id']) }}" method="POST" class="m-0" onsubmit="return confirm('Delete this story? This cannot be undone.');">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm" title="Delete"
                                                style="border:1.5px solid rgba(232,93,79,0.4);color:#e85d4f;border-radius:8px;background:rgba(232,93,79,0.06);padding:5px 12px;">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <tr id="newsEdit_{{ $n['id'] }}" class="d-none">
                            <td colspan="5" style="background:#fdfaf8;">
                                <form action="{{ route('admin.slideshow.news.update', $n['id']) }}" method="POST" enctype="multipart/form-data" class="row g-2 p-2">
                                    @csrf @method('PUT')
                                    <div class="col-md-8">
                                        <label class="form-label small fw-semibold">Headline</label>
                                        <input type="text" name="title" class="form-control form-control-sm" maxlength="255" required value="{{ $n['title'] }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold">Tag</label>
                                        <input type="text" name="eyebrow" class="form-control form-control-sm" maxlength="100" value="{{ $n['eyebrow'] ?? '' }}">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label small fw-semibold">Story</label>
                                        <textarea name="description" class="form-control form-control-sm" rows="6" maxlength="4000" required>{{ $n['description'] }}</textarea>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label small fw-semibold">Replace photo</label>
                                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm">
                                        @if(!empty($n['display_url']))
                                            <div class="form-check mt-1">
                                                <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="rmImg_{{ $n['id'] }}">
                                                <label class="form-check-label small" for="rmImg_{{ $n['id'] }}">Remove the current photo</label>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold">Date shown</label>
                                        <input type="date" name="published_at" class="form-control form-control-sm" value="{{ !empty($n['created_at']) ? \Carbon\Carbon::parse($n['created_at'])->format('Y-m-d') : '' }}">
                                    </div>
                                    <div class="col-md-3 d-flex align-items-end gap-2">
                                        <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-check-lg"></i> Save</button>
                                        <button type="button" class="btn btn-light btn-sm news-edit-cancel" data-target="newsEdit_{{ $n['id'] }}">Cancel</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<script>
(function () {
    var card = document.getElementById('newsAdminCard'); if (!card) return;
    card.querySelectorAll('.news-edit-btn').forEach(function (b) {
        b.addEventListener('click', function () { var r = document.getElementById(b.dataset.target); if (r) r.classList.toggle('d-none'); });
    });
    card.querySelectorAll('.news-edit-cancel').forEach(function (b) {
        b.addEventListener('click', function () { var r = document.getElementById(b.dataset.target); if (r) r.classList.add('d-none'); });
    });
    card.querySelectorAll('.news-toggle').forEach(function (t) {
        t.addEventListener('change', function () {
            var on = t.checked;
            fetch("{{ url('admin/slideshow/news') }}/" + t.dataset.id + "/toggle", {
                method: 'PUT',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ is_active: on ? 1 : 0 })
            }).then(function (r) { return r.json(); }).then(function (j) { if (!j.success) { t.checked = !on; alert('Could not update this story.'); } })
              .catch(function () { t.checked = !on; alert('Network error. Please try again.'); });
        });
    });
})();
</script>