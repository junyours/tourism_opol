{{--
    Partial: admin/slideshow/_table.blade.php
    Variables: $slides (array), $platform ('web' | 'mobile')
--}}

@if(count($slides) === 0)
    <div class="text-center py-5 text-muted">
        <i class="bi bi-{{ $platform === 'mobile' ? 'phone' : 'display' }}"
           style="font-size:2.5rem;opacity:.35"></i>
        <p class="mt-3 mb-1 fw-semibold">No {{ $platform }} slides yet</p>
        <p class="small">Click "Add Photo" and choose {{ ucfirst($platform) }} to get started.</p>
    </div>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:36px"></th>
                    <th style="width:76px">Preview</th>
                    <th>Title</th>
                    <th style="width:130px">Tag</th>
                    <th style="width:80px" class="text-center">Active</th>
                    <th style="width:200px">Last updated by</th>
                    <th style="width:130px" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="sortable-{{ $platform }}">
                @foreach($slides as $slide)
                <tr data-id="{{ $slide['id'] }}">
                    <td class="drag-handle text-muted ps-3" style="cursor:grab">
                        <i class="bi bi-grip-vertical"></i>
                    </td>
                    <td>
                        <img src="{{ $slide['image_url'] }}" loading="lazy" decoding="async"
                             alt="{{ $slide['title'] }}"
                             style="width:68px;height:46px;object-fit:cover;border-radius:8px;border:1px solid #f0e4dc">
                    </td>
                    <td>
                        <div class="fw-semibold" style="color:#2d1f1c">{{ $slide['title'] }}</div>
                        <div class="small" style="color:#9b7b6e">{{ $slide['subtitle'] ?? '—' }}</div>
                    </td>
                    <td>
                        @if(!empty($slide['tag']))
                            <span style="
                                display: inline-block;
                                padding: 4px 12px;
                                border-radius: 999px;
                                font-size: 0.75rem;
                                font-weight: 700;
                                background: rgba(232,93,79,0.12);
                                color: #c73e2f;
                                border: 1px solid rgba(232,93,79,0.3);
                                letter-spacing: 0.3px;
                                white-space: nowrap;
                            ">
                                {{ $slide['tag'] }}
                            </span>
                        @else
                            <span style="color:#9b7b6e;font-size:0.85rem">—</span>
                        @endif
                    </td>
                    <td class="text-center">
                        <div class="form-check form-switch d-flex justify-content-center mb-0">
                            <input class="form-check-input toggle-active"
                                   type="checkbox"
                                   role="switch"
                                   data-id="{{ $slide['id'] }}"
                                   data-platform="{{ $platform }}"
                                   {{ $slide['is_active'] ? 'checked' : '' }}
                                   style="cursor:pointer; width:2.5em; height:1.25em;">
                        </div>
                    </td>

                    {{-- Audit --}}
                    <td>
                        @php
                            $auditName  = $slide['updated_by_name'] ?? $slide['created_by_name'] ?? null;
                            $auditTime  = $slide['updated_at']      ?? $slide['created_at']      ?? null;
                            $auditLabel = !empty($slide['updated_by_name']) ? 'Updated' : 'Added';
                            $initial    = $auditName ? strtoupper(substr($auditName, 0, 1)) : '?';
                            $bgColor    = !empty($slide['updated_by_name'])
                                ? 'rgba(45,106,79,0.12)'
                                : 'rgba(232,93,79,0.1)';
                            $txtColor   = !empty($slide['updated_by_name']) ? '#2d6a4f' : '#c73e2f';
                        @endphp
                        @if($auditName)
                            <div class="d-flex align-items-center gap-2">
                                <div style="
                                    width:32px;height:32px;border-radius:50%;
                                    background:{{ $bgColor }};color:{{ $txtColor }};
                                    display:flex;align-items:center;justify-content:center;
                                    font-size:12px;font-weight:700;flex-shrink:0;
                                    border: 1px solid {{ $txtColor }}33;
                                ">
                                    {{ $initial }}
                                </div>
                                <div>
                                    <div class="small fw-semibold lh-sm" style="color:#2d1f1c">{{ $auditName }}</div>
                                    <div class="small lh-sm" style="color:#9b7b6e">
                                        {{ $auditLabel }}
                                        {{ $auditTime ? \Carbon\Carbon::parse($auditTime)->diffForHumans() : '' }}
                                    </div>
                                </div>
                            </div>
                        @else
                            <span style="color:#9b7b6e;font-size:0.85rem">—</span>
                        @endif
                    </td>

                    <td class="pe-3">
                        <div class="d-flex align-items-center justify-content-end gap-2">
                            <button class="btn btn-sm edit-btn"
                                    data-id="{{ $slide['id'] }}"
                                    data-platform="{{ $platform }}"
                                    data-title="{{ $slide['title'] }}"
                                    data-subtitle="{{ $slide['subtitle'] ?? '' }}"
                                    data-tag="{{ $slide['tag'] ?? '' }}"
                                    title="Edit"
                                    style="
                                        border: 1.5px solid rgba(45,106,79,0.4);
                                        color: #2d6a4f;
                                        border-radius: 8px;
                                        background: rgba(45,106,79,0.06);
                                        padding: 5px 12px;
                                        white-space: nowrap;
                                    ">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="btn btn-sm delete-btn"
                                    data-id="{{ $slide['id'] }}"
                                    data-platform="{{ $platform }}"
                                    data-title="{{ $slide['title'] }}"
                                    title="Delete"
                                    style="
                                        border: 1.5px solid rgba(232,93,79,0.4);
                                        color: #e85d4f;
                                        border-radius: 8px;
                                        background: rgba(232,93,79,0.06);
                                        padding: 5px 12px;
                                        white-space: nowrap;
                                    ">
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
        {{ collect($slides)->where('is_active', true)->count() }} active ·
        {{ count($slides) }} total
    </p>
@endif