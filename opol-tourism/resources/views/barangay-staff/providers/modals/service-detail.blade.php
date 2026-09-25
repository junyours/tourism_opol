{{-- Include inside @foreach($services as $service) --}}
@php $svcJsId = str_replace('-', '', $service->id); @endphp

<div class="modal fade" id="svcModal{{ $service->id }}" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content review-modal" style="border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,0.18);display:flex;flex-direction:column;max-height:90vh;">

            {{-- ══ HEADER (fixed, never scrolls) ══ --}}
            <div class="modal-header review-modal-header" style="border-bottom:none;position:relative;padding:18px 24px;min-height:72px;flex-shrink:0;">

                <button type="button" data-bs-dismiss="modal"
                        style="position:absolute;top:12px;right:14px;background:rgba(255,255,255,0.12);border:none;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;cursor:pointer;color:#fff;font-size:1rem;line-height:1;transition:background 0.15s;z-index:2;"
                        onmouseover="this.style.background='rgba(255,255,255,0.22)'"
                        onmouseout="this.style.background='rgba(255,255,255,0.12)'">
                    <i class="bi bi-x-lg"></i>
                </button>

                <div class="d-flex align-items-center gap-3">
                    <div class="avatar-circle avatar-primary" style="width:46px;height:46px;font-size:1.1rem;">
                        <i class="bi bi-truck"></i>
                    </div>
                    <div>
                        <h5 class="modal-title mb-0" style="color:#fff;">{{ $svcName }}</h5>
                    </div>
                </div>

                @if(!$isApproved)
                <div style="position:absolute;left:50%;transform:translateX(-50%);text-align:center;pointer-events:none;">
                    <div style="font-size:0.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:0.07em;font-weight:700;">Submitted</div>
                    <div style="font-size:0.88rem;color:#fff;font-weight:600;line-height:1.3;">{{ $service->updated_at->format('M d, Y') }}</div>
                    <div style="font-size:0.75rem;color:#cbd5e1;">{{ $service->updated_at->format('h:i A') }}</div>
                </div>
                @endif
            </div>

            {{-- ══ BODY (scrollable middle section) ══ --}}
            <div class="modal-body" id="svcScrollBody{{ $svcJsId }}"
                 style="flex:1 1 auto;overflow-y:auto;padding:0;">

                {{-- Main info + documents --}}
                <div id="svcMainBody{{ $svcJsId }}" style="padding:24px 24px 20px 24px;">

                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Provider</span>
                                <span class="detail-val">{{ $provName }}</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Vehicle Type</span>
                                <span class="detail-val">{{ $vehicleLabel }}</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Barangay</span>
                                <span class="detail-val">{{ $service->barangay?->name ?? '—' }}</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Status</span>
                                <span class="status-badge status-{{ $sc }}">{{ ucfirst($service->status) }}</span>
                            </div>
                        </div>
                        @if($service->status === 'rejected' && $service->rejection_reason)
                        <div class="col-12">
                            <div class="detail-item">
                                <span class="detail-label text-danger">Rejection Reason</span>
                                <span class="detail-val text-danger">{{ $service->rejection_reason }}</span>
                            </div>
                        </div>
                        @endif
                    </div>

                    {{-- Documents — license + vehicle registration, same
                         "Submitted Documents" pattern as account-detail.blade.php
                         uses for clearance/ID, just two fixed slots instead of
                         a loop over an arbitrary collection. --}}
                    @php
                        $svcDocs = [];
                        if ($service->license_image) {
                            $svcDocs[] = [
                                'label' => "Driver's License",
                                'icon'  => 'file-text',
                                'url'   => str_starts_with($service->license_image, 'http') ? $service->license_image : asset('storage/' . $service->license_image),
                                'expiry' => $service->license_expiry,
                            ];
                        }
                        if ($service->vehicle_registration_image) {
                            $svcDocs[] = [
                                'label' => 'Vehicle Registration (CR)',
                                'icon'  => 'card-heading',
                                'url'   => str_starts_with($service->vehicle_registration_image, 'http') ? $service->vehicle_registration_image : asset('storage/' . $service->vehicle_registration_image),
                                'expiry' => $service->vehicle_registration_expiry,
                            ];
                        }
                    @endphp
                    @if(count($svcDocs) > 0)
                    <div style="border-top:1px solid #f1f5f9;padding-top:16px;">
                        <div style="font-size:0.75rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.06em;margin-bottom:12px;">
                            <i class="bi bi-file-earmark-image me-1"></i>Submitted Documents
                        </div>
                        <div class="row g-3">
                            @foreach($svcDocs as $i => $doc)
                            @php
                                $docExpired = $doc['expiry'] && $doc['expiry']->isPast();
                            @endphp
                            <div class="col-12 col-sm-6">
                                <div style="border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#f8fafc;">
                                    <div style="padding:8px 14px;background:#f1f5f9;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;">
                                        <div style="font-size:0.78rem;font-weight:700;color:#475569;">
                                            <i class="bi bi-{{ $doc['icon'] }} me-1 text-teal"></i>
                                            {{ $doc['label'] }}
                                        </div>
                                        {{-- json_encode() so labels containing ' (e.g. Driver's License)
                                             don't break the inline JS string. --}}
                                        <button type="button"
                                                onclick="event.stopPropagation(); openLightbox_{{ $svcJsId }}({{ json_encode($doc['url']) }}, {{ json_encode($doc['label']) }}, true);"
                                                style="background:none;border:none;padding:0;font-size:0.75rem;color:#0ea5e9;font-weight:600;cursor:pointer;">
                                            <i class="bi bi-arrows-fullscreen me-1"></i>View
                                        </button>
                                    </div>
                                    <div onclick="event.stopPropagation(); openLightbox_{{ $svcJsId }}({{ json_encode($doc['url']) }}, {{ json_encode($doc['label']) }}, true);"
                                         style="display:block;cursor:zoom-in;">
                                        <img src="{{ $doc['url'] }}"
                                             alt="{{ $doc['label'] }}"
                                             style="width:100%;height:180px;object-fit:cover;display:block;transition:opacity 0.15s;"
                                             onmouseover="this.style.opacity='0.85'"
                                             onmouseout="this.style.opacity='1'">
                                    </div>
                                    <div style="padding:8px 14px;border-top:1px solid #e2e8f0;font-size:0.75rem;color:{{ $docExpired ? '#ef4444' : '#64748b' }};font-weight:600;">
                                        Expires: {{ $doc['expiry']?->format('M d, Y') ?? '—' }}
                                        @if($docExpired) (expired) @endif
                                    </div>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    @else
                    <div style="border-top:1px solid #f1f5f9;padding-top:16px;">
                        <div style="font-size:0.75rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.06em;margin-bottom:8px;">
                            <i class="bi bi-file-earmark-image me-1"></i>Submitted Documents
                        </div>
                        <div style="padding:20px;text-align:center;background:#f8fafc;border-radius:10px;border:1px dashed #e2e8f0;">
                            <i class="bi bi-file-earmark-x text-muted fs-4"></i>
                            <div style="font-size:0.82rem;color:#94a3b8;margin-top:6px;">No documents uploaded</div>
                        </div>
                    </div>
                    @endif
                </div>

                {{-- Reject reason panel --}}
                <div id="svcRejectPanel{{ $svcJsId }}" style="display:none;padding:0 24px 24px 24px;">
                    <div class="reject-panel-box">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <div style="width:36px;height:36px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                <i class="bi bi-envelope-x" style="color:#dc2626;font-size:1rem;"></i>
                            </div>
                            <div>
                                <div style="font-weight:700;font-size:0.95rem;color:#1e293b;">Rejection Reason</div>
                                <div style="font-size:0.78rem;color:#94a3b8;">
                                    The provider will see this reason and can resubmit corrected credentials.
                                </div>
                            </div>
                        </div>
                        <textarea id="svcRejectReasonInput{{ $svcJsId }}"
                                  class="form-control reject-textarea" rows="4"
                                  placeholder="e.g. License photo is unreadable, or vehicle registration has expired…"
                                  minlength="10" maxlength="500"></textarea>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <div class="form-text">Min 10 · Max 500 characters</div>
                            <div id="svcRejectCharCount{{ $svcJsId }}" class="form-text">0 / 500</div>
                        </div>
                        <div id="svcRejectError{{ $svcJsId }}"
                             style="display:none;margin-top:10px;padding:10px 14px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;font-size:0.83rem;color:#b91c1c;">
                        </div>
                    </div>
                </div>

                {{-- Approve success --}}
                <div id="svcApprovePanel{{ $svcJsId }}" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div class="approve-checkmark mb-3"><i class="bi bi-check-circle-fill"></i></div>
                        <h5 style="font-weight:700;color:#15803d;margin-bottom:6px;">Credentials Approved!</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;">
                            <strong>{{ $svcName }}</strong> can now accept bookings.
                        </p>
                    </div>
                </div>

                {{-- Reject success --}}
                <div id="svcRejectSuccessPanel{{ $svcJsId }}" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div style="width:64px;height:64px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                            <i class="bi bi-envelope-x-fill" style="font-size:2rem;color:#dc2626;"></i>
                        </div>
                        <h5 style="font-weight:700;color:#b91c1c;margin-bottom:6px;">Credentials Rejected</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;">
                            <strong>{{ $svcName }}</strong>'s provider has been notified and can resubmit.
                        </p>
                    </div>
                </div>

            </div>{{-- end modal-body --}}

            {{-- ══ FOOTER (fixed, never scrolls, always visible) ══ --}}
            <div class="modal-footer" style="padding:0;border-top:1px solid #e2e8f0;flex-shrink:0;border-radius:0 0 16px 16px;overflow:hidden;">

                @if($isPending)

                {{-- Main: Approve | Reject --}}
                <div id="svcFooterMain{{ $svcJsId }}" style="width:100%;display:flex;margin:0;padding:0;">
                    <button type="button" class="footer-half-btn footer-approve-btn"
                            id="svcApproveBtn{{ $svcJsId }}"
                            onclick="svcApprove_{{ $svcJsId }}()">
                        <i class="bi bi-check-lg"></i><span>Approve</span>
                    </button>
                    <button type="button" class="footer-half-btn footer-reject-btn"
                            onclick="svcShowReject_{{ $svcJsId }}()">
                        <i class="bi bi-x-lg"></i><span>Reject</span>
                    </button>
                </div>

                {{-- Reject footer: Back | Send Rejection --}}
                <div id="svcFooterReject{{ $svcJsId }}" style="display:none;width:100%;display:none;justify-content:space-between;padding:12px 16px;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="action-btn action-view action-btn-lg"
                            onclick="svcHideReject_{{ $svcJsId }}()">
                        <i class="bi bi-arrow-left"></i> Back
                    </button>
                    <button type="button" class="action-btn action-reject action-btn-lg"
                            id="svcSendRejectBtn{{ $svcJsId }}"
                            onclick="svcReject_{{ $svcJsId }}()">
                        <i class="bi bi-envelope-x"></i><span>Send Rejection!</span>
                    </button>
                </div>

                {{-- Approve success footer --}}
                <div id="svcFooterApprove{{ $svcJsId }}" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg"
                            data-bs-dismiss="modal" onclick="window.location.reload()">
                        <i class="bi bi-check2"></i> Done
                    </button>
                </div>

                {{-- Reject success footer --}}
                <div id="svcFooterRejectSuccess{{ $svcJsId }}" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg"
                            data-bs-dismiss="modal" onclick="window.location.reload()">
                        <i class="bi bi-check2"></i> Done
                    </button>
                </div>

                @else

                <div style="width:100%;display:flex;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg" data-bs-dismiss="modal">
                        Close
                    </button>
                </div>

                @endif

            </div>{{-- end modal-footer --}}

        </div>
    </div>
</div>

{{-- ══ LIGHTBOX ══ --}}
<div id="lightbox_{{ $svcJsId }}"
     onclick="closeLightbox_{{ $svcJsId }}()"
     style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,0.88);flex-direction:column;align-items:center;justify-content:center;padding:20px;">

    <div onclick="event.stopPropagation();"
         style="width:100%;max-width:860px;display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;padding:0 4px;">
        <div id="lightboxLabel_{{ $svcJsId }}" style="color:#fff;font-size:0.9rem;font-weight:700;opacity:0.9;"></div>
        <div style="display:flex;align-items:center;gap:10px;">
            <a id="lightboxDownload_{{ $svcJsId }}" href="#" download onclick="event.stopPropagation();"
               style="display:inline-flex;align-items:center;gap:6px;padding:7px 16px;background:rgba(255,255,255,0.15);border:1.5px solid rgba(255,255,255,0.3);border-radius:8px;color:#fff;font-size:0.82rem;font-weight:600;text-decoration:none;transition:background 0.15s;"
               onmouseover="this.style.background='rgba(255,255,255,0.28)'"
               onmouseout="this.style.background='rgba(255,255,255,0.15)'">
                <i class="bi bi-download"></i> Download
            </a>
            <button type="button" onclick="event.stopPropagation(); closeLightbox_{{ $svcJsId }}();"
                    style="background:rgba(255,255,255,0.15);border:1.5px solid rgba(255,255,255,0.3);border-radius:50%;width:38px;height:38px;display:flex;align-items:center;justify-content:center;cursor:pointer;color:#fff;font-size:1.1rem;transition:background 0.15s;"
                    onmouseover="this.style.background='rgba(255,255,255,0.28)'"
                    onmouseout="this.style.background='rgba(255,255,255,0.15)'">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    <img id="lightboxImg_{{ $svcJsId }}" alt="Document Preview"
         onclick="event.stopPropagation();"
         style="max-width:92vw;max-height:80vh;border-radius:10px;box-shadow:0 8px 40px rgba(0,0,0,0.6);object-fit:contain;display:block;">

    <div style="margin-top:14px;font-size:0.75rem;color:rgba(255,255,255,0.4);pointer-events:none;">
        Click outside or press Esc to close
    </div>
</div>

<script>
(function () {
    var ID          = '{{ $svcJsId }}';
    var APPROVE_URL = '{{ route("barangay.approvals.services.approve", $service->id) }}';
    var REJECT_URL  = '{{ route("barangay.approvals.services.reject",  $service->id) }}';

    function el(id)     { return document.getElementById(id); }
    function elp(pre)   { return document.getElementById(pre + ID); }

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.content : '';
    }

    function setBtn(btnId, loading) {
        var b = el(btnId);
        if (!b) return;
        b.disabled = loading;
        if (loading) {
            b.dataset.orig = b.innerHTML;
            b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing\u2026';
        } else {
            b.innerHTML = b.dataset.orig || b.innerHTML;
        }
    }

    function showErr(msg) {
        var e = elp('svcRejectError');
        if (!e) return;
        e.textContent = msg;
        e.style.display = '';
    }

    function setFooter(show) {
        var footers = ['svcFooterMain','svcFooterReject','svcFooterApprove','svcFooterRejectSuccess'];
        footers.forEach(function(f) {
            var d = elp(f);
            if (!d) return;
            d.style.display = (f === show) ? 'flex' : 'none';
        });
    }

    /* ── Lightbox ── */
    window['openLightbox_' + ID] = function (url, label, isImage) {
        var lb      = el('lightbox_' + ID);
        var img     = el('lightboxImg_' + ID);
        var dlBtn   = el('lightboxDownload_' + ID);
        var lbLabel = el('lightboxLabel_' + ID);
        if (!lb) return;
        if (lbLabel) lbLabel.textContent = label || '';
        if (dlBtn)   { dlBtn.href = url; dlBtn.download = label || 'document'; }
        if (isImage) {
            if (img) { img.src = url; img.style.display = 'block'; }
            lb.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        } else {
            var a = document.createElement('a');
            a.href = url; a.download = label || 'document';
            document.body.appendChild(a); a.click(); document.body.removeChild(a);
        }
    };

    window['closeLightbox_' + ID] = function () {
        var lb  = el('lightbox_' + ID);
        var img = el('lightboxImg_' + ID);
        if (!lb) return;
        lb.style.display = 'none';
        if (img) { img.removeAttribute('src'); img.style.display = 'block'; }
        document.body.style.overflow = '';
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') window['closeLightbox_' + ID]();
    });

    /* ── Character counter ── */
    var ta = elp('svcRejectReasonInput');
    var cc = elp('svcRejectCharCount');
    if (ta && cc) {
        ta.addEventListener('input', function () {
            cc.textContent = ta.value.length + ' / 500';
        });
    }

    /* ── Show reject panel ── */
    window['svcShowReject_' + ID] = function () {
        elp('svcRejectPanel').style.display = '';
        setFooter('svcFooterReject');
        elp('svcRejectError').style.display = 'none';
        if (ta) setTimeout(function () { ta.focus(); }, 60);
    };

    /* ── Hide reject panel ── */
    window['svcHideReject_' + ID] = function () {
        elp('svcRejectPanel').style.display = 'none';
        setFooter('svcFooterMain');
    };

    /* ── APPROVE ── */
    window['svcApprove_' + ID] = function () {
        setBtn('svcApproveBtn' + ID, true);
        var fd = new FormData();
        fd.append('_method', 'PATCH');
        fd.append('_token',  csrf());
        fetch(APPROVE_URL, { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(function(r) { if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
        .then(function() {
            elp('svcMainBody').style.display     = 'none';
            elp('svcApprovePanel').style.display = '';
            setFooter('svcFooterApprove');
        })
        .catch(function(err) { setBtn('svcApproveBtn'+ID, false); alert('Approve failed: '+err.message); });
    };

    /* ── REJECT ── */
    window['svcReject_' + ID] = function () {
        var reason = ta ? ta.value.trim() : '';
        if (reason.length < 10)  { showErr('Please enter at least 10 characters.'); return; }
        if (reason.length > 500) { showErr('Maximum 500 characters.'); return; }
        elp('svcRejectError').style.display = 'none';
        setBtn('svcSendRejectBtn' + ID, true);
        var fd = new FormData();
        fd.append('_method',          'PATCH');
        fd.append('_token',           csrf());
        fd.append('rejection_reason', reason);
        fetch(REJECT_URL, { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(function(r) { if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
        .then(function() {
            elp('svcMainBody').style.display           = 'none';
            elp('svcRejectPanel').style.display        = 'none';
            elp('svcRejectSuccessPanel').style.display = '';
            setFooter('svcFooterRejectSuccess');
        })
        .catch(function(err) { setBtn('svcSendRejectBtn'+ID, false); showErr('Failed: '+err.message+'. Please try again.'); });
    };

})();
</script>