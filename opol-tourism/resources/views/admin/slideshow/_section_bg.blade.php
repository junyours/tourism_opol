{{--
    Reusable section-background picker — same Text-only / Photo / Video
    pattern as the Hero section's own picker, condensed and made generic
    so it can be included once per section instead of copy-pasted 4
    times. Each instance posts independently to its own $bgKey via
    admin.slideshow.section.update, so saving one section's background
    never touches another's.

    Expects:
      $bgKey   - one of about|highlights|spots|get-app
      $bgLabel - display label, e.g. "About / Terrain"
      $bg      - ['media_type' => ..., 'media_url' => ..., 'display_url' => ...]
--}}
@php
    $bgIsVideo = ($bg['media_type'] ?? 'none') === 'video';
    $bgVideoIsUpload = $bgIsVideo && !empty($bg['media_url']) && !str_starts_with($bg['media_url'], 'http');
    // Sanitized for use in HTML id attributes (get-app -> get_app).
    $bgIdSafe = str_replace('-', '_', $bgKey);
@endphp

<div class="sec-bg-card p-3 rounded-3 mb-4" data-section-media="{{ $bgKey }}">
    <div class="d-flex align-items-center gap-2 mb-2">
        <i class="bi bi-image" style="color:#9b7b6e;font-size:.9rem;"></i>
        <span class="small fw-bold" style="color:#5c4038;">{{ $bgLabel }} — Section Background</span>
        <span class="small" style="color:#9b7b6e;">(optional)</span>
    </div>

    <form method="POST" action="{{ route('admin.slideshow.section.update', $bgKey) }}" enctype="multipart/form-data" class="landing-edit-card">
        @csrf
        @method('PUT')

        <div class="hero-media-row mb-2">
            <label class="hero-media-card sec-media-card {{ ($bg['media_type'] ?? 'none') === 'none' ? 'active-media-sm' : '' }}" for="secMediaNone_{{ $bgIdSafe }}">
                <input class="d-none sec-media-radio" type="radio" name="media_type" value="none" id="secMediaNone_{{ $bgIdSafe }}" {{ ($bg['media_type'] ?? 'none') === 'none' ? 'checked' : '' }}>
                <i class="bi bi-fonts"></i>
                <span>Text only</span>
            </label>
            <label class="hero-media-card sec-media-card {{ ($bg['media_type'] ?? '') === 'image' ? 'active-media-sm' : '' }}" for="secMediaImage_{{ $bgIdSafe }}">
                <input class="d-none sec-media-radio" type="radio" name="media_type" value="image" id="secMediaImage_{{ $bgIdSafe }}" {{ ($bg['media_type'] ?? '') === 'image' ? 'checked' : '' }}>
                <i class="bi bi-image"></i>
                <span>Photo</span>
            </label>
            <label class="hero-media-card sec-media-card {{ ($bg['media_type'] ?? '') === 'video' ? 'active-media-sm' : '' }}" for="secMediaVideo_{{ $bgIdSafe }}">
                <input class="d-none sec-media-radio" type="radio" name="media_type" value="video" id="secMediaVideo_{{ $bgIdSafe }}" {{ ($bg['media_type'] ?? '') === 'video' ? 'checked' : '' }}>
                <i class="bi bi-camera-reels"></i>
                <span>Video</span>
            </label>
        </div>

        <div class="sec-image-field {{ ($bg['media_type'] ?? '') === 'image' ? '' : 'd-none' }}">
            @if(!empty($bg['display_url']) && ($bg['media_type'] ?? '') === 'image')
                <div class="hero-current-photo">
                    <img src="{{ $bg['display_url'] }}" alt="Current {{ $bgLabel }} background">
                    <span><i class="bi bi-check-circle-fill"></i> Current photo</span>
                </div>
            @endif
            <div class="hero-upload-zone sec-upload-zone" data-input="secImg_{{ $bgIdSafe }}">
                <div class="sec-upload-preview">
                    <i class="bi bi-cloud-upload"></i>
                    <p class="mb-0">Click or drag a photo{{ !empty($bg['display_url']) ? ' to replace it' : '' }}</p>
                    <p class="hero-upload-hint mb-0">Leave empty to keep the current photo · JPG, PNG, WEBP</p>
                </div>
            </div>
            <input type="file" id="secImg_{{ $bgIdSafe }}" name="image" accept="image/jpeg,image/png,image/webp" class="d-none sec-image-input">
        </div>

        <div class="sec-video-field {{ $bgIsVideo ? '' : 'd-none' }}">
            <div class="video-source-toggle">
                <button type="button" class="video-source-btn sec-video-link-btn {{ !$bgVideoIsUpload ? 'active' : '' }}" data-mode="link">
                    <i class="bi bi-link-45deg"></i> Paste a Link
                </button>
                <button type="button" class="video-source-btn sec-video-upload-btn {{ $bgVideoIsUpload ? 'active' : '' }}" data-mode="upload">
                    <i class="bi bi-cloud-upload"></i> Upload a Clip
                </button>
            </div>

            <div class="sec-video-link-mode {{ $bgVideoIsUpload ? 'd-none' : '' }}">
                <div class="hero-video-input">
                    <i class="bi bi-link-45deg"></i>
                    <input type="url" name="video_url" value="{{ ($bgIsVideo && !$bgVideoIsUpload) ? ($bg['media_url'] ?? '') : '' }}" placeholder="https://youtube.com/watch?v=...">
                </div>
                <p class="hero-upload-hint mt-1 mb-0">YouTube or Vimeo — set to "Unlisted", not "Private", or it won't play here.</p>
            </div>

            <div class="sec-video-upload-mode {{ $bgVideoIsUpload ? '' : 'd-none' }}">
                @if($bgVideoIsUpload)
                    <div class="hero-current-photo">
                        <div style="width:70px;height:48px;border-radius:6px;background:#0a1a24;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <i class="bi bi-play-fill" style="color:#2dd4bf;"></i>
                        </div>
                        <span><i class="bi bi-check-circle-fill"></i> Current clip uploaded</span>
                    </div>
                @endif
                <div class="hero-upload-zone sec-video-upload-zone" data-input="secVid_{{ $bgIdSafe }}">
                    <div class="sec-video-upload-preview">
                        <i class="bi bi-camera-reels"></i>
                        <p class="mb-0">Click or drag a short clip{{ $bgVideoIsUpload ? ' to replace it' : '' }}</p>
                        <p class="hero-upload-hint mb-0">MP4, WebM, MOV · max 50MB · keep it short</p>
                    </div>
                </div>
                <input type="file" id="secVid_{{ $bgIdSafe }}" name="video_file" accept="video/mp4,video/webm,video/quicktime" class="d-none sec-video-input">
            </div>
        </div>

        <button type="submit" class="btn btn-sm btn-primary px-3 mt-2"><i class="bi bi-check-lg me-1"></i> Save Background</button>
        @if(!empty($bg['updated_by_name']))
            <span class="small ms-2" style="color:#9b7b6e">Last updated by {{ $bg['updated_by_name'] }}</span>
        @endif
    </form>

    @include('admin.slideshow._media_library', ['libraryItems' => $mediaLibrary[$bgKey] ?? [], 'libraryContext' => $bgKey])
</div>