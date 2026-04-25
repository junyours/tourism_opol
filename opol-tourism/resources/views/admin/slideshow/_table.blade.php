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
                    <th style="width:110px">Tag</th>
                    <th style="width:80px" class="text-center">Active</th>
                    <th style="width:200px">Last updated by</th>
                    <th style="width:110px" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="sortable-{{ $platform }}">
                @foreach($slides as $slide)
                <tr data-id="{{ $slide['id'] }}">
                    <td class="drag-handle text-muted ps-3" style="cursor:grab">
                        <i class="bi bi-grip-vertical"></i>
                    </td>
                    <td>
                        <img src="{{ $slide['image_url'] }}"
                             alt="{{ $slide['title'] }}"
                             style="width:68px;height:46px;object-fit:cover;border-radius:8px;border:1px solid #eee">
                    </td>
                    <td>
                        <div class="fw-semibold">{{ $slide['title'] }}</div>
                        <div class="small text-muted">{{ $slide['subtitle'] ?? '—' }}</div>
                    </td>
                    <td>
                        @if(!empty($slide['tag']))
                            <span class="badge bg-secondary bg-opacity-10 text-secondary fw-normal">
                                {{ $slide['tag'] }}
                            </span>
                        @else
                            <span class="text-muted small">—</span>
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
                                   style="cursor:pointer">
                        </div>
                    </td>

                    {{-- Audit --}}
                    <td>
                        @php
                            $auditName  = $slide['updated_by_name'] ?? $slide['created_by_name'] ?? null;
                            $auditTime  = $slide['updated_at']      ?? $slide['created_at']      ?? null;
                            $auditLabel = !empty($slide['updated_by_name']) ? 'Updated' : 'Added';
                            $initial    = $auditName ? strtoupper(substr($auditName, 0, 1)) : '?';
                            $bgColor    = !empty($slide['updated_by_name']) ? '#E1F5EE' : '#E6F1FB';
                            $txtColor   = !empty($slide['updated_by_name']) ? '#0F6E56' : '#185FA5';
                        @endphp
                        @if($auditName)
                            <div class="d-flex align-items-center gap-2">
                                <div style="width:30px;height:30px;border-radius:50%;
                                            background:{{ $bgColor }};color:{{ $txtColor }};
                                            display:flex;align-items:center;justify-content:center;
                                            font-size:12px;font-weight:700;flex-shrink:0">
                                    {{ $initial }}
                                </div>
                                <div>
                                    <div class="small fw-semibold lh-sm">{{ $auditName }}</div>
                                    <div class="small text-muted lh-sm">
                                        {{ $auditLabel }}
                                        {{ $auditTime ? \Carbon\Carbon::parse($auditTime)->diffForHumans() : '' }}
                                    </div>
                                </div>
                            </div>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>

                    <td class="text-end pe-3">
                        <button class="btn btn-sm btn-outline-secondary me-1 edit-btn"
                                data-id="{{ $slide['id'] }}"
                                data-platform="{{ $platform }}"
                                data-title="{{ $slide['title'] }}"
                                data-subtitle="{{ $slide['subtitle'] ?? '' }}"
                                data-tag="{{ $slide['tag'] ?? '' }}"
                                title="Edit">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-danger delete-btn"
                                data-id="{{ $slide['id'] }}"
                                data-platform="{{ $platform }}"
                                data-title="{{ $slide['title'] }}"
                                title="Delete">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="text-muted small py-2 text-center mb-0">
        {{ collect($slides)->where('is_active', true)->count() }} active ·
        {{ count($slides) }} total
    </p>
@endif