{{--
    Partial: admin/slideshow/_highlights_table.blade.php
    Variables: $highlights (array)
--}}

@if(count($highlights) === 0)
    <div class="text-center py-5 text-muted">
        <i class="bi bi-stars" style="font-size:2.5rem;opacity:.35"></i>
        <p class="mt-3 mb-1 fw-semibold">No landing page highlights yet</p>
        <p class="small">Click "Add Highlight" below to feature a photo or video on the public landing page.</p>
    </div>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:36px"></th>
                    <th style="width:76px">Preview</th>
                    <th>Title</th>
                    <th style="width:90px">Type</th>
                    <th style="width:80px" class="text-center">Active</th>
                    <th style="width:200px">Last updated by</th>
                    <th style="width:130px" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="sortable-highlights">
                @foreach($highlights as $item)
                <tr data-id="{{ $item['id'] }}">
                    <td class="drag-handle text-muted ps-3" style="cursor:grab">
                        <i class="bi bi-grip-vertical"></i>
                    </td>
                    <td>
                        @if($item['media_type'] === 'image')
                            <img src="{{ $item['display_url'] }}" loading="lazy" decoding="async"
                                 alt="{{ $item['title'] }}"
                                 style="width:68px;height:46px;object-fit:cover;border-radius:8px;border:1px solid #f0e4dc">
                        @else
                            <div style="width:68px;height:46px;border-radius:8px;border:1px solid #f0e4dc;background:#0a1a24;display:flex;align-items:center;justify-content:center;">
                                <i class="bi bi-play-circle-fill" style="color:#2dd4bf;font-size:1.1rem;"></i>
                            </div>
                        @endif
                    </td>
                    <td>
                        <div class="fw-semibold" style="color:#2d1f1c">{{ $item['title'] }}</div>
                        <div class="small" style="color:#9b7b6e">{{ \Illuminate\Support\Str::limit($item['description'] ?? '—', 50) }}</div>
                    </td>
                    <td>
                        <span style="
                            display:inline-flex;align-items:center;gap:5px;
                            padding:4px 10px;border-radius:999px;font-size:0.72rem;font-weight:700;
                            background: {{ $item['media_type'] === 'video' ? 'rgba(45,212,191,0.12)' : 'rgba(232,93,79,0.12)' }};
                            color: {{ $item['media_type'] === 'video' ? '#1a8a7d' : '#c73e2f' }};
                        ">
                            <i class="bi bi-{{ $item['media_type'] === 'video' ? 'camera-reels' : 'image' }}"></i>
                            {{ ucfirst($item['media_type']) }}
                        </span>
                    </td>
                    <td class="text-center">
                        <div class="form-check form-switch d-flex justify-content-center mb-0">
                            <input class="form-check-input toggle-highlight-active"
                                   type="checkbox"
                                   role="switch"
                                   data-id="{{ $item['id'] }}"
                                   {{ $item['is_active'] ? 'checked' : '' }}
                                   style="cursor:pointer; width:2.5em; height:1.25em;">
                        </div>
                    </td>
                    <td>
                        @php
                            $auditName  = $item['updated_by_name'] ?? $item['created_by_name'] ?? null;
                            $auditTime  = $item['updated_at']      ?? $item['created_at']      ?? null;
                            $auditLabel = !empty($item['updated_by_name']) ? 'Updated' : 'Added';
                            $initial    = $auditName ? strtoupper(substr($auditName, 0, 1)) : '?';
                            $bgColor    = !empty($item['updated_by_name']) ? 'rgba(45,106,79,0.12)' : 'rgba(232,93,79,0.1)';
                            $txtColor   = !empty($item['updated_by_name']) ? '#2d6a4f' : '#c73e2f';
                        @endphp
                        @if($auditName)
                            <div class="d-flex align-items-center gap-2">
                                <div style="width:32px;height:32px;border-radius:50%;background:{{ $bgColor }};color:{{ $txtColor }};display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0;border:1px solid {{ $txtColor }}33;">
                                    {{ $initial }}
                                </div>
                                <div>
                                    <div class="small fw-semibold lh-sm" style="color:#2d1f1c">{{ $auditName }}</div>
                                    <div class="small lh-sm" style="color:#9b7b6e">
                                        {{ $auditLabel }} {{ $auditTime ? \Carbon\Carbon::parse($auditTime)->diffForHumans() : '' }}
                                    </div>
                                </div>
                            </div>
                        @else
                            <span style="color:#9b7b6e;font-size:0.85rem">—</span>
                        @endif
                    </td>
                    <td class="pe-3">
                        <div class="d-flex align-items-center justify-content-end gap-2">
                            <button class="btn btn-sm edit-highlight-btn"
                                    data-id="{{ $item['id'] }}"
                                    data-title="{{ $item['title'] }}"
                                    data-description="{{ $item['description'] ?? '' }}"
                                    title="Edit"
                                    style="border:1.5px solid rgba(45,106,79,0.4);color:#2d6a4f;border-radius:8px;background:rgba(45,106,79,0.06);padding:5px 12px;white-space:nowrap;">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="btn btn-sm delete-highlight-btn"
                                    data-id="{{ $item['id'] }}"
                                    data-title="{{ $item['title'] }}"
                                    title="Delete"
                                    style="border:1.5px solid rgba(232,93,79,0.4);color:#e85d4f;border-radius:8px;background:rgba(232,93,79,0.06);padding:5px 12px;white-space:nowrap;">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="small py-2 text-center mb-0" style="color:#9b7b6e">
        {{ collect($highlights)->where('is_active', true)->count() }} active ·
        {{ count($highlights) }} total
    </p>
@endif