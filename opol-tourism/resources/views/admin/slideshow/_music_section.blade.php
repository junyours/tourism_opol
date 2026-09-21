{{--
    ═══════════════════════════════════════════════════════════
    Background Music — #7 in the Content Manager list.

    HOW TO USE: paste this block into admin/slideshow/index.blade.php
    right after the closing </div> of the "Highlights Gallery" card
    (item #6), inside the same `landing` tab pane. It expects the same
    $musicTracks variable SlideshowController::index() now passes to
    the view (an array of landing_highlights rows with section='music',
    each carrying a display_url already resolved).

    Reuses the exact same .landing-section-card / .landing-section-head
    / form-control / btn conventions as the rest of this page — no new
    CSS classes introduced. If your actual class names differ slightly
    from what's assumed here, only the class names need adjusting; the
    structure and JS logic underneath don't depend on any specific
    styling.
    ═══════════════════════════════════════════════════════════
--}}

<div class="landing-section-card mb-4">
    <div class="landing-section-head d-flex justify-content-between align-items-center">
        <div>
            <h5 class="mb-1">🎵 Background Music</h5>
            <p class="text-muted small mb-0">Up to 10 MP3 tracks. Only one plays on the live site at a time.</p>
        </div>
        <span class="badge bg-light text-dark border">{{ count($musicTracks) }} / 10 tracks</span>
    </div>

    <div class="landing-section-body p-3">

        {{-- Upload form — disabled once at the 10-track cap, matching
             the server-side enforcement in storeMusic(). --}}
        @php $musicAtCap = count($musicTracks) >= 10; @endphp
        <form action="{{ route('admin.slideshow.music.store') }}" method="POST" enctype="multipart/form-data" class="row g-2 align-items-end mb-4">
            @csrf
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Track title <span class="text-muted fw-normal">(optional)</span></label>
                <input type="text" name="title" class="form-control form-control-sm" placeholder="Defaults to the file name" {{ $musicAtCap ? 'disabled' : '' }}>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">MP3 file <span class="text-danger">*</span></label>
                <input type="file" name="audio" accept="audio/mpeg,.mp3" class="form-control form-control-sm" {{ $musicAtCap ? 'disabled' : 'required' }}>
                <small class="text-muted">.mp3 only, 10MB max.</small>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100" {{ $musicAtCap ? 'disabled' : '' }}>
                    <i class="bi bi-upload"></i> Upload
                </button>
            </div>
        </form>

        @if($musicAtCap)
            <div class="alert alert-warning py-2 small mb-3">
                <i class="bi bi-exclamation-triangle"></i> You've reached the 10-track limit — delete a track below before uploading another.
            </div>
        @endif

        @if(count($musicTracks) === 0)
            <p class="text-muted small mb-0">No tracks uploaded yet.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr class="text-muted small">
                            <th style="width:36px;"></th>
                            <th>Title</th>
                            <th style="width:220px;">Preview</th>
                            <th style="width:110px;">Status</th>
                            <th style="width:140px;" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($musicTracks as $track)
                        <tr data-track-id="{{ $track['id'] }}">
                            <td><i class="bi bi-music-note-beamed text-muted"></i></td>
                            <td>
                                <span class="music-title-display fw-semibold">{{ $track['title'] }}</span>
                                <input type="text" class="form-control form-control-sm music-title-input d-none" value="{{ $track['title'] }}">
                            </td>
                            <td>
                                <audio controls preload="none" src="{{ $track['display_url'] }}" style="height:32px;width:100%;"></audio>
                            </td>
                            <td>
                                @if($track['is_active'])
                                    <span class="badge bg-success"><i class="bi bi-play-fill"></i> Playing</span>
                                @else
                                    <span class="badge bg-light text-muted border">Idle</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    @if(!$track['is_active'])
                                        <button type="button" class="btn btn-outline-success music-activate-btn" title="Set as the site's playing track">
                                            <i class="bi bi-play-fill"></i>
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-outline-secondary music-deactivate-btn" title="Turn off background music">
                                            <i class="bi bi-stop-fill"></i>
                                        </button>
                                    @endif
                                    <button type="button" class="btn btn-outline-secondary music-rename-btn" title="Rename">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form action="{{ route('admin.slideshow.music.destroy', $track['id']) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this track? This cannot be undone.');">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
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
    // ── Activate: makes this track the ONE that plays on the live
    // site. Deliberately reloads the page after success rather than
    // patching the DOM in place — every OTHER row's status badge also
    // needs to flip to "Idle" at the same time (server-side,
    // setActiveMusic() already deactivates every other music row in
    // one atomic transaction), and a full reload guarantees this
    // table's display matches that new reality exactly, rather than
    // trying to keep two separate rows' UI states in sync by hand.
    document.querySelectorAll('.music-activate-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const row = this.closest('tr');
            const id  = row.dataset.trackId;
            this.disabled = true;
            fetch(`{{ url('admin/slideshow/music') }}/${id}/activate`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
            })
            .then(r => r.json())
            .then(json => {
                if (json.success) window.location.reload();
                else { this.disabled = false; alert(json.message || 'Could not activate this track.'); }
            })
            .catch(() => { this.disabled = false; alert('Network error. Please try again.'); });
        });
    });

    document.querySelectorAll('.music-deactivate-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            this.disabled = true;
            fetch('{{ route("admin.slideshow.music.deactivate") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
            })
            .then(r => r.json())
            .then(json => {
                if (json.success) window.location.reload();
                else { this.disabled = false; alert(json.message || 'Could not turn off background music.'); }
            })
            .catch(() => { this.disabled = false; alert('Network error. Please try again.'); });
        });
    });

    // ── Rename: swaps the display span for an inline input, submitting
    // a real form on blur/Enter so it goes through the normal
    // updateMusic() controller action (title-only, same validation as
    // every other rename flow on this page) rather than a separate
    // ad-hoc AJAX endpoint.
    document.querySelectorAll('.music-rename-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const row     = this.closest('tr');
            const display = row.querySelector('.music-title-display');
            const input   = row.querySelector('.music-title-input');
            display.classList.add('d-none');
            input.classList.remove('d-none');
            input.focus();
            input.select();

            const commit = () => {
                const newTitle = input.value.trim();
                if (!newTitle || newTitle === display.textContent.trim()) {
                    input.classList.add('d-none');
                    display.classList.remove('d-none');
                    return;
                }
                const id = row.dataset.trackId;
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = `{{ url('admin/slideshow/music') }}/${id}`;
                form.innerHTML = `
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="title" value="${newTitle.replace(/"/g, '&quot;')}">
                `;
                document.body.appendChild(form);
                form.submit();
            };

            input.addEventListener('blur', commit, { once: true });
            input.addEventListener('keydown', e => {
                if (e.key === 'Enter') { e.preventDefault(); input.blur(); }
                if (e.key === 'Escape') {
                    input.value = display.textContent.trim();
                    input.classList.add('d-none');
                    display.classList.remove('d-none');
                }
            });
        });
    });
})();
</script>