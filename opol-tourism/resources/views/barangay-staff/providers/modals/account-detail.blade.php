{{-- Include inside @foreach($accounts as $account) --}}
@php $jsId = str_replace('-', '', $account->id); @endphp

<div class="modal fade" id="acctModal{{ $account->id }}" tabindex="-1">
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
                        {{ strtoupper(substr($name, 0, 1)) }}
                    </div>
                    <div>
                        <h5 class="modal-title mb-0" style="color:#fff;">{{ $name }}</h5>
                    </div>
                </div>

                @if(!$isApproved)
                <div style="position:absolute;left:50%;transform:translateX(-50%);text-align:center;pointer-events:none;">
                    <div style="font-size:0.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:0.07em;font-weight:700;">Submitted</div>
                    <div style="font-size:0.88rem;color:#fff;font-weight:600;line-height:1.3;">{{ $account->created_at->format('M d, Y') }}</div>
                    <div style="font-size:0.75rem;color:#cbd5e1;">{{ $account->created_at->format('h:i A') }}</div>
                </div>
                @endif
            </div>

            {{-- ══ BODY (scrollable middle section) ══ --}}
            <div class="modal-body" id="acctScrollBody{{ $jsId }}"
                 style="flex:1 1 auto;overflow-y:auto;padding:0;">

                {{-- Main info + documents --}}
                <div id="acctMainBody{{ $jsId }}" style="padding:24px 24px 20px 24px;">

                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Email</span>
                                <span class="detail-val">{{ $email }}</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Phone</span>
                                <span class="detail-val">{{ $phone ?? '—' }}</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Barangay</span>
                                <span class="detail-val">{{ $account->barangay?->name ?? '—' }}</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="detail-item">
                                <span class="detail-label">Status</span>
                                <span class="status-badge status-{{ $sc }}">{{ ucfirst($account->approval_status) }}</span>
                            </div>
                        </div>
                        @if($account->approval_status === 'rejected' && $account->rejection_reason)
                        <div class="col-12">
                            <div class="detail-item">
                                <span class="detail-label text-danger">Rejection Reason</span>
                                <span class="detail-val text-danger">{{ $account->rejection_reason }}</span>
                            </div>
                        </div>
                        @endif
                    </div>

                    {{-- Documents --}}
                    @php $docs = $account->providerDocuments ?? collect(); @endphp
                    @if($docs->count() > 0)
                    <div style="border-top:1px solid #f1f5f9;padding-top:16px;">
                        <div style="font-size:0.75rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.06em;margin-bottom:12px;">
                            <i class="bi bi-file-earmark-image me-1"></i>Submitted Documents
                        </div>
                        <div class="row g-3">
                            @foreach($docs as $i => $doc)
                            @php
                                // Host-relative path (e.g. /storage/...) so the file loads from
                                // whichever host the admin opened (127.0.0.1 or ngrok). A full
                                // Storage::url() bakes in APP_URL and breaks on the other host.
                                $rawDocUrl = $doc->file_url;
                                $docUrl    = $rawDocUrl
                                    ? (parse_url(preg_match('#^https?://#i', $rawDocUrl) ? $rawDocUrl : Storage::url($rawDocUrl), PHP_URL_PATH) ?: '')
                                    : '';
                                $docLabel  = $i === 0 ? 'Barangay Clearance' : 'Valid ID';
                                $isImage   = in_array($doc->file_type ?? '', ['image/jpeg','image/jpg','image/png','image/webp']);
                            @endphp
                            <div class="col-12 col-sm-6">
                                <div style="border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#f8fafc;">
                                    <div style="padding:8px 14px;background:#f1f5f9;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;">
                                        <div style="font-size:0.78rem;font-weight:700;color:#475569;">
                                            <i class="bi bi-{{ $i === 0 ? 'file-text' : 'card-heading' }} me-1 text-teal"></i>
                                            {{ $docLabel }}
                                        </div>
                                        <button type="button"
                                                onclick="event.stopPropagation(); openLightbox_{{ $jsId }}('{{ $docUrl }}', '{{ $docLabel }}', {{ $isImage ? 'true' : 'false' }});"
                                                style="background:none;border:none;padding:0;font-size:0.75rem;color:#0ea5e9;font-weight:600;cursor:pointer;">
                                            <i class="bi bi-arrows-fullscreen me-1"></i>View
                                        </button>
                                    </div>
                                    @if($isImage && $docUrl)
                                        <div onclick="event.stopPropagation(); openLightbox_{{ $jsId }}('{{ $docUrl }}', '{{ $docLabel }}', true);"
                                             style="display:block;cursor:zoom-in;">
                                            <img src="{{ $docUrl }}"
                                                 alt="{{ $docLabel }}"
                                                 style="width:100%;height:180px;object-fit:cover;display:block;transition:opacity 0.15s;"
                                                 onmouseover="this.style.opacity='0.85'"
                                                 onmouseout="this.style.opacity='1'">
                                        </div>
                                    @else
                                        <div style="padding:28px;text-align:center;">
                                            <i class="bi bi-file-earmark fs-1 text-muted"></i>
                                            <div style="margin-top:8px;">
                                                <button type="button"
                                                        onclick="event.stopPropagation(); openLightbox_{{ $jsId }}('{{ $docUrl }}', '{{ $docLabel }}', false);"
                                                        class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye me-1"></i>View File
                                                </button>
                                            </div>
                                            <div style="font-size:0.75rem;color:#94a3b8;margin-top:6px;">{{ $doc->file_name }}</div>
                                        </div>
                                    @endif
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
                <div id="acctRejectPanel{{ $jsId }}" style="display:none;padding:0 24px 24px 24px;">
                    <div class="reject-panel-box">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <div style="width:36px;height:36px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                <i class="bi bi-envelope-x" style="color:#dc2626;font-size:1rem;"></i>
                            </div>
                            <div>
                                <div style="font-weight:700;font-size:0.95rem;color:#1e293b;">Rejection Reason</div>
                                <div style="font-size:0.78rem;color:#94a3b8;">
                                    This message will be emailed to the provider.
                                    They can log in, view the reason, and resubmit their application.
                                </div>
                            </div>
                        </div>
                        <textarea id="rejectReasonInput{{ $jsId }}"
                                  class="form-control reject-textarea" rows="4"
                                  placeholder="e.g. Incomplete documents, invalid ID, missing requirements…"
                                  minlength="10" maxlength="500"></textarea>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <div class="form-text">Min 10 · Max 500 characters</div>
                            <div id="rejectCharCount{{ $jsId }}" class="form-text">0 / 500</div>
                        </div>
                        <div id="rejectError{{ $jsId }}"
                             style="display:none;margin-top:10px;padding:10px 14px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;font-size:0.83rem;color:#b91c1c;">
                        </div>
                    </div>
                </div>

                {{-- Approve success --}}
                <div id="acctApprovePanel{{ $jsId }}" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div class="approve-checkmark mb-3"><i class="bi bi-check-circle-fill"></i></div>
                        <h5 style="font-weight:700;color:#15803d;margin-bottom:6px;">Account Approved!</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;">
                            <strong>{{ $name }}</strong> has been approved as a local provider.
                        </p>
                        <p style="color:#64748b;font-size:0.85rem;">
                            A confirmation email has been sent to <strong>{{ $email }}</strong>.
                        </p>
                    </div>
                </div>

                {{-- Reject success --}}
                <div id="acctRejectSuccessPanel{{ $jsId }}" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div style="width:64px;height:64px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                            <i class="bi bi-envelope-x-fill" style="font-size:2rem;color:#dc2626;"></i>
                        </div>
                        <h5 style="font-weight:700;color:#b91c1c;margin-bottom:6px;">Application Rejected</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;">
                            <strong>{{ $name }}</strong> has been notified.
                        </p>
                        <p style="color:#64748b;font-size:0.85rem;">
                            A rejection email with the reason and resubmission instructions
                            has been sent to <strong>{{ $email }}</strong>.
                        </p>
                    </div>
                </div>

            </div>{{-- end modal-body --}}

            {{-- ══ FOOTER (fixed, never scrolls, always visible) ══ --}}
            <div class="modal-footer" style="padding:0;border-top:1px solid #e2e8f0;flex-shrink:0;border-radius:0 0 16px 16px;overflow:hidden;">

                @if(!$isApproved)

                {{-- Main: Approve | Reject --}}
                <div id="acctFooterMain{{ $jsId }}" style="width:100%;display:flex;margin:0;padding:0;">
                    <button type="button" class="footer-half-btn footer-approve-btn"
                            id="approveBtn{{ $jsId }}"
                            onclick="acctApprove_{{ $jsId }}()">
                        <i class="bi bi-check-lg"></i><span>Approve</span>
                    </button>
                    <button type="button" class="footer-half-btn footer-reject-btn"
                            onclick="acctShowReject_{{ $jsId }}()">
                        <i class="bi bi-x-lg"></i><span>Reject</span>
                    </button>
                </div>

                {{-- Reject footer: Back | Send Rejection --}}
                <div id="acctFooterReject{{ $jsId }}" style="display:none;width:100%;display:none;justify-content:space-between;padding:12px 16px;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="action-btn action-view action-btn-lg"
                            onclick="acctHideReject_{{ $jsId }}()">
                        <i class="bi bi-arrow-left"></i> Back
                    </button>
                    <button type="button" class="action-btn action-reject action-btn-lg"
                            id="sendRejectBtn{{ $jsId }}"
                            onclick="acctReject_{{ $jsId }}()">
                        <i class="bi bi-envelope-x"></i><span>Send Rejection!</span>
                    </button>
                </div>

                {{-- Approve success footer --}}
                <div id="acctFooterApprove{{ $jsId }}" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg"
                            data-bs-dismiss="modal" onclick="window.location.reload()">
                        <i class="bi bi-check2"></i> Done
                    </button>
                </div>

                {{-- Reject success footer --}}
                <div id="acctFooterRejectSuccess{{ $jsId }}" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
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
<div id="lightbox_{{ $jsId }}"
     onclick="closeLightbox_{{ $jsId }}()"
     style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,0.88);flex-direction:column;align-items:center;justify-content:center;padding:20px;">

    <div onclick="event.stopPropagation();"
         style="width:100%;max-width:860px;display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;padding:0 4px;">
        <div id="lightboxLabel_{{ $jsId }}" style="color:#fff;font-size:0.9rem;font-weight:700;opacity:0.9;"></div>
        <div style="display:flex;align-items:center;gap:10px;">
            <a id="lightboxDownload_{{ $jsId }}" href="#" download onclick="event.stopPropagation();"
               style="display:inline-flex;align-items:center;gap:6px;padding:7px 16px;background:rgba(255,255,255,0.15);border:1.5px solid rgba(255,255,255,0.3);border-radius:8px;color:#fff;font-size:0.82rem;font-weight:600;text-decoration:none;transition:background 0.15s;"
               onmouseover="this.style.background='rgba(255,255,255,0.28)'"
               onmouseout="this.style.background='rgba(255,255,255,0.15)'">
                <i class="bi bi-download"></i> Download
            </a>
            <button type="button" onclick="event.stopPropagation(); closeLightbox_{{ $jsId }}();"
                    style="background:rgba(255,255,255,0.15);border:1.5px solid rgba(255,255,255,0.3);border-radius:50%;width:38px;height:38px;display:flex;align-items:center;justify-content:center;cursor:pointer;color:#fff;font-size:1.1rem;transition:background 0.15s;"
                    onmouseover="this.style.background='rgba(255,255,255,0.28)'"
                    onmouseout="this.style.background='rgba(255,255,255,0.15)'">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    {{-- No src attribute on purpose: an empty src="" makes the browser
         request the current page URL as an image on every page load. --}}
    <img id="lightboxImg_{{ $jsId }}" alt="Document Preview"
         onclick="event.stopPropagation();"
         style="max-width:92vw;max-height:80vh;border-radius:10px;box-shadow:0 8px 40px rgba(0,0,0,0.6);object-fit:contain;display:block;">

    <div style="margin-top:14px;font-size:0.75rem;color:rgba(255,255,255,0.4);pointer-events:none;">
        Click outside or press Esc to close
    </div>
</div>

<script>
(function () {
    var ID          = '{{ $jsId }}';
    var APPROVE_URL = '{{ route("barangay.approvals.accounts.approve", $account->id) }}';
    var REJECT_URL  = '{{ route("barangay.approvals.accounts.reject",  $account->id) }}';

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
        var e = elp('rejectError');
        if (!e) return;
        e.textContent = msg;
        e.style.display = '';
    }

    function setFooter(show) {
        var footers = ['acctFooterMain','acctFooterReject','acctFooterApprove','acctFooterRejectSuccess'];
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
        // removeAttribute instead of src = '' — an empty src can make the
        // browser re-request the current page URL as an image.
        if (img) { img.removeAttribute('src'); img.style.display = 'block'; }
        document.body.style.overflow = '';
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') window['closeLightbox_' + ID]();
    });

    /* ── Character counter ── */
    var ta = elp('rejectReasonInput');
    var cc = elp('rejectCharCount');
    if (ta && cc) {
        ta.addEventListener('input', function () {
            cc.textContent = ta.value.length + ' / 500';
        });
    }

    /* ── Show reject panel ── */
    window['acctShowReject_' + ID] = function () {
        elp('acctRejectPanel').style.display = '';
        setFooter('acctFooterReject');
        elp('rejectError').style.display = 'none';
        if (ta) setTimeout(function () { ta.focus(); }, 60);
    };

    /* ── Hide reject panel ── */
    window['acctHideReject_' + ID] = function () {
        elp('acctRejectPanel').style.display = 'none';
        setFooter('acctFooterMain');
    };

    /* ── APPROVE ── */
    window['acctApprove_' + ID] = function () {
        setBtn('approveBtn' + ID, true);
        var fd = new FormData();
        fd.append('_method',      'PATCH');
        fd.append('_token',       csrf());
        fd.append('notify_email', '1');
        fetch(APPROVE_URL, { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(function(r) { if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
        .then(function() {
            elp('acctMainBody').style.display     = 'none';
            elp('acctApprovePanel').style.display = '';
            setFooter('acctFooterApprove');
        })
        .catch(function(err) { setBtn('approveBtn'+ID, false); alert('Approve failed: '+err.message); });
    };

    /* ── REJECT ── */
    window['acctReject_' + ID] = function () {
        var reason = ta ? ta.value.trim() : '';
        if (reason.length < 10)  { showErr('Please enter at least 10 characters.'); return; }
        if (reason.length > 500) { showErr('Maximum 500 characters.'); return; }
        elp('rejectError').style.display = 'none';
        setBtn('sendRejectBtn' + ID, true);
        var fd = new FormData();
        fd.append('_method',          'PATCH');
        fd.append('_token',           csrf());
        fd.append('rejection_reason', reason);
        fd.append('notify_email',     '1');
        fetch(REJECT_URL, { method:'POST', body:fd, headers:{'X-Requested-With':'XMLHttpRequest'} })
        .then(function(r) { if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
        .then(function() {
            elp('acctMainBody').style.display           = 'none';
            elp('acctRejectPanel').style.display        = 'none';
            elp('acctRejectSuccessPanel').style.display = '';
            setFooter('acctFooterRejectSuccess');
        })
        .catch(function(err) { setBtn('sendRejectBtn'+ID, false); showErr('Failed: '+err.message+'. Please try again.'); });
    };

})();
</script>

<style>
.footer-half-btn {
    flex: 1;
    padding: 16px 10px;
    font-size: 0.88rem;
    font-weight: 700;
    border: none;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: filter 0.15s;
    margin: 0;
    white-space: nowrap;
}
.footer-half-btn:hover:not(:disabled) { filter: brightness(0.95); }
.footer-half-btn:disabled { opacity: 0.65; cursor: not-allowed; }

.footer-approve-btn {
    background: #f0fdf4;
    color: #15803d;
    border-right: 1px solid #d1fae5;
}
.footer-reject-btn {
    background: #fef2f2;
    color: #b91c1c;
}

.reject-panel-box {
    background: #fff5f5;
    border: 1.5px solid #fecaca;
    border-radius: 12px;
    padding: 20px;
}
.reject-textarea {
    border: 1.5px solid #fca5a5;
    border-radius: 8px;
    font-size: 0.875rem;
    resize: vertical;
    transition: border-color 0.15s;
    width: 100%;
}
.reject-textarea:focus {
    border-color: #ef4444;
    box-shadow: 0 0 0 3px rgba(239,68,68,0.1);
    outline: none;
}

.approve-success-box { padding: 24px 16px 8px; }
.approve-checkmark {
    width: 64px; height: 64px;
    background: #dcfce7;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto;
}
.approve-checkmark i { font-size: 2rem; color: #16a34a; }

.action-btn-lg {
    padding: 10px 22px !important;
    font-size: 0.9rem !important;
    border-radius: 10px !important;
}

@media (max-width: 480px) {
    .footer-half-btn { font-size: 0.8rem; padding: 14px 6px; gap: 5px; }
    .reject-panel-box { padding: 14px; }
    .action-btn-lg { padding: 9px 14px !important; font-size: 0.82rem !important; }
}
</style>