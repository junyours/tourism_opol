{{-- ONE shared account review modal for the whole page.
     Filled from the clicked row's data-a payload by openAcct() (see script below).
     Before: a full modal + lightbox + script was rendered for EVERY account row,
     and every document image was downloaded on page load. --}}
<div class="modal fade" id="amModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content review-modal" style="border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,0.18);display:flex;flex-direction:column;max-height:90vh;">

            <div class="modal-header review-modal-header" style="border-bottom:none;position:relative;padding:18px 24px;min-height:72px;flex-shrink:0;">
                <button type="button" data-bs-dismiss="modal"
                        style="position:absolute;top:12px;right:14px;background:rgba(255,255,255,0.12);border:none;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;cursor:pointer;color:#fff;font-size:1rem;line-height:1;transition:background 0.15s;z-index:2;"
                        onmouseover="this.style.background='rgba(255,255,255,0.22)'"
                        onmouseout="this.style.background='rgba(255,255,255,0.12)'">
                    <i class="bi bi-x-lg"></i>
                </button>
                <div class="d-flex align-items-center gap-3">
                    <div class="avatar-circle avatar-primary" id="amAvatar" style="width:46px;height:46px;font-size:1.1rem;"></div>
                    <div><h5 class="modal-title mb-0" id="amName" style="color:#fff;"></h5></div>
                </div>
                <div id="amSubmitted" style="display:none;position:absolute;left:50%;transform:translateX(-50%);text-align:center;pointer-events:none;">
                    <div style="font-size:0.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:0.07em;font-weight:700;">Submitted</div>
                    <div id="amSubDate" style="font-size:0.88rem;color:#fff;font-weight:600;line-height:1.3;"></div>
                    <div id="amSubTime" style="font-size:0.75rem;color:#cbd5e1;"></div>
                </div>
            </div>

            <div class="modal-body" style="flex:1 1 auto;overflow-y:auto;padding:0;">

                <div id="amMainBody" style="padding:24px 24px 20px 24px;">
                    <div class="row g-3 mb-4">
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Email</span><span class="detail-val" id="amEmail"></span></div></div>
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Phone</span><span class="detail-val" id="amPhone"></span></div></div>
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Barangay</span><span class="detail-val" id="amBarangay"></span></div></div>
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Status</span><span class="status-badge" id="amStatus"></span></div></div>
                        <div class="col-12" id="amReasonWrap" style="display:none;">
                            <div class="detail-item">
                                <span class="detail-label text-danger">Rejection Reason</span>
                                <span class="detail-val text-danger" id="amReason"></span>
                            </div>
                        </div>
                    </div>

                    <div style="border-top:1px solid #f1f5f9;padding-top:16px;">
                        <div style="font-size:0.75rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.06em;margin-bottom:12px;">
                            <i class="bi bi-file-earmark-image me-1"></i>Submitted Documents
                        </div>
                        <div id="amDocs"></div>
                    </div>
                </div>

                <div id="amRejectPanel" style="display:none;padding:0 24px 24px 24px;">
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
                        <textarea id="amRejectInput" class="form-control reject-textarea" rows="4"
                                  placeholder="e.g. Incomplete documents, invalid ID, missing requirements…"
                                  minlength="10" maxlength="500"></textarea>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <div class="form-text">Min 10 · Max 500 characters</div>
                            <div id="amRejectCount" class="form-text">0 / 500</div>
                        </div>
                        <div id="amRejectError"
                             style="display:none;margin-top:10px;padding:10px 14px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;font-size:0.83rem;color:#b91c1c;"></div>
                    </div>
                </div>

                <div id="amApprovePanel" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div class="approve-checkmark mb-3"><i class="bi bi-check-circle-fill"></i></div>
                        <h5 style="font-weight:700;color:#15803d;margin-bottom:6px;">Account Approved!</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;"><strong class="am-name"></strong> has been approved as a local provider.</p>
                        <p style="color:#64748b;font-size:0.85rem;">A confirmation email has been sent to <strong class="am-email"></strong>.</p>
                    </div>
                </div>

                <div id="amRejectSuccessPanel" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div style="width:64px;height:64px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                            <i class="bi bi-envelope-x-fill" style="font-size:2rem;color:#dc2626;"></i>
                        </div>
                        <h5 style="font-weight:700;color:#b91c1c;margin-bottom:6px;">Application Rejected</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;"><strong class="am-name"></strong> has been notified.</p>
                        <p style="color:#64748b;font-size:0.85rem;">
                            A rejection email with the reason and resubmission instructions
                            has been sent to <strong class="am-email"></strong>.
                        </p>
                    </div>
                </div>
            </div>

            <div class="modal-footer" style="padding:0;border-top:1px solid #e2e8f0;flex-shrink:0;border-radius:0 0 16px 16px;overflow:hidden;">
                <div id="amFooterMain" style="width:100%;display:flex;margin:0;padding:0;">
                    <button type="button" class="footer-half-btn footer-approve-btn" id="amApproveBtn">
                        <i class="bi bi-check-lg"></i><span>Approve</span>
                    </button>
                    <button type="button" class="footer-half-btn footer-reject-btn" id="amShowRejectBtn">
                        <i class="bi bi-x-lg"></i><span>Reject</span>
                    </button>
                </div>
                <div id="amFooterReject" style="display:none;width:100%;justify-content:space-between;padding:12px 16px;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="action-btn action-view action-btn-lg" id="amHideRejectBtn">
                        <i class="bi bi-arrow-left"></i> Back
                    </button>
                    <button type="button" class="action-btn action-reject action-btn-lg" id="amSendRejectBtn">
                        <i class="bi bi-envelope-x"></i><span>Send Rejection!</span>
                    </button>
                </div>
                <div id="amFooterApprove" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg" data-bs-dismiss="modal" onclick="window.location.reload()">
                        <i class="bi bi-check2"></i> Done
                    </button>
                </div>
                <div id="amFooterRejectSuccess" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg" data-bs-dismiss="modal" onclick="window.location.reload()">
                        <i class="bi bi-check2"></i> Done
                    </button>
                </div>
                <div id="amFooterClose" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var cur = null;
    var approveHtml = $('amApproveBtn').innerHTML;
    var rejectHtml  = $('amSendRejectBtn').innerHTML;

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.content : '';
    }
    function footer(name) {
        ['Main', 'Reject', 'Approve', 'RejectSuccess', 'Close'].forEach(function (n) {
            var e = $('amFooter' + n);
            if (e) e.style.display = (n === name) ? 'flex' : 'none';
        });
    }
    function showErr(msg) { var e = $('amRejectError'); e.textContent = msg; e.style.display = ''; }
    function busy(btn, on, html) {
        btn.disabled = on;
        btn.innerHTML = on ? '<span class="spinner-border spinner-border-sm me-1"></span> Processing…' : html;
    }

    function renderDocs(docs) {
        var box = $('amDocs');
        if (!docs.length) {
            box.innerHTML = '<div style="padding:20px;text-align:center;background:#f8fafc;border-radius:10px;border:1px dashed #e2e8f0;">' +
                '<i class="bi bi-file-earmark-x text-muted fs-4"></i>' +
                '<div style="font-size:0.82rem;color:#94a3b8;margin-top:6px;">No documents uploaded</div></div>';
            return;
        }
        var html = '<div class="row g-3">';
        docs.forEach(function (d, i) {
            html += '<div class="col-12 col-sm-6"><div style="border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#f8fafc;">' +
                '<div style="padding:8px 14px;background:#f1f5f9;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;">' +
                '<div style="font-size:0.78rem;font-weight:700;color:#475569;"><i class="bi bi-' + (i === 0 ? 'file-text' : 'card-heading') + ' me-1 text-teal"></i>' + esc(d.label) + '</div>' +
                '<button type="button" data-doc="' + i + '" style="background:none;border:none;padding:0;font-size:0.75rem;color:#0ea5e9;font-weight:600;cursor:pointer;"><i class="bi bi-arrows-fullscreen me-1"></i>View</button>' +
                '</div>';
            if (d.isImage && d.url) {
                html += '<div data-doc="' + i + '" style="display:block;cursor:zoom-in;"><img src="' + esc(d.url) + '" alt="' + esc(d.label) + '" loading="lazy" decoding="async" style="width:100%;height:180px;object-fit:cover;display:block;"></div>';
            } else {
                html += '<div style="padding:28px;text-align:center;"><i class="bi bi-file-earmark fs-1 text-muted"></i>' +
                    '<div style="margin-top:8px;"><button type="button" data-doc="' + i + '" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye me-1"></i>View File</button></div>' +
                    '<div style="font-size:0.75rem;color:#94a3b8;margin-top:6px;">' + esc(d.fileName) + '</div></div>';
            }
            html += '</div></div>';
        });
        $('amDocs').innerHTML = html + '</div>';
    }

    $('amDocs').addEventListener('click', function (e) {
        var t = e.target.closest('[data-doc]');
        if (!t || !cur) return;
        var d = cur.docs[+t.dataset.doc];
        if (d) openLightbox(d.url, d.label, d.isImage);
    });

    window.openAcct = function (d) {
        cur = d;
        $('amAvatar').textContent = (d.name || '?').charAt(0).toUpperCase();
        $('amName').textContent   = d.name;
        $('amEmail').textContent  = d.email;
        $('amPhone').textContent  = d.phone || '—';
        $('amBarangay').textContent = d.barangay || '—';
        var st = $('amStatus');
        st.className = 'status-badge status-' + d.sc;
        st.textContent = d.status.charAt(0).toUpperCase() + d.status.slice(1);

        $('amReasonWrap').style.display = (d.status === 'rejected' && d.reason) ? '' : 'none';
        $('amReason').textContent = d.reason || '';

        $('amSubmitted').style.display = d.isApproved ? 'none' : '';
        $('amSubDate').textContent = d.date;
        $('amSubTime').textContent = d.time;

        document.querySelectorAll('#amModal .am-name').forEach(function (e) { e.textContent = d.name; });
        document.querySelectorAll('#amModal .am-email').forEach(function (e) { e.textContent = d.email; });

        renderDocs(d.docs || []);

        // reset to the review state
        $('amMainBody').style.display = '';
        ['amRejectPanel', 'amApprovePanel', 'amRejectSuccessPanel'].forEach(function (id) { $(id).style.display = 'none'; });
        $('amRejectInput').value = '';
        $('amRejectCount').textContent = '0 / 500';
        $('amRejectError').style.display = 'none';
        busy($('amApproveBtn'), false, approveHtml);
        busy($('amSendRejectBtn'), false, rejectHtml);
        footer(d.isApproved ? 'Close' : 'Main');

        bootstrap.Modal.getOrCreateInstance($('amModal')).show();
    };

    $('amRejectInput').addEventListener('input', function () {
        $('amRejectCount').textContent = this.value.length + ' / 500';
    });
    $('amShowRejectBtn').addEventListener('click', function () {
        $('amRejectPanel').style.display = '';
        footer('Reject');
        $('amRejectError').style.display = 'none';
        setTimeout(function () { $('amRejectInput').focus(); }, 60);
    });
    $('amHideRejectBtn').addEventListener('click', function () {
        $('amRejectPanel').style.display = 'none';
        footer('Main');
    });

    function send(url, fd) {
        fd.append('_method', 'PATCH');
        fd.append('_token', csrf());
        return fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
    }

    $('amApproveBtn').addEventListener('click', function () {
        var btn = this;
        busy(btn, true);
        var fd = new FormData();
        fd.append('notify_email', '1');
        send(cur.approveUrl, fd).then(function () {
            $('amMainBody').style.display = 'none';
            $('amApprovePanel').style.display = '';
            footer('Approve');
        }).catch(function (err) { busy(btn, false, approveHtml); alert('Approve failed: ' + err.message); });
    });

    $('amSendRejectBtn').addEventListener('click', function () {
        var btn = this;
        var reason = $('amRejectInput').value.trim();
        if (reason.length < 10)  { showErr('Please enter at least 10 characters.'); return; }
        if (reason.length > 500) { showErr('Maximum 500 characters.'); return; }
        $('amRejectError').style.display = 'none';
        busy(btn, true);
        var fd = new FormData();
        fd.append('rejection_reason', reason);
        fd.append('notify_email', '1');
        send(cur.rejectUrl, fd).then(function () {
            $('amMainBody').style.display = 'none';
            $('amRejectPanel').style.display = 'none';
            $('amRejectSuccessPanel').style.display = '';
            footer('RejectSuccess');
        }).catch(function (err) { busy(btn, false, rejectHtml); showErr('Failed: ' + err.message + '. Please try again.'); });
    });
})();
</script>

<style>
.footer-half-btn { flex: 1; padding: 16px 10px; font-size: 0.88rem; font-weight: 700; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 7px; transition: filter 0.15s; margin: 0; white-space: nowrap; }
.footer-half-btn:hover:not(:disabled) { filter: brightness(0.95); }
.footer-half-btn:disabled { opacity: 0.65; cursor: not-allowed; }
.footer-approve-btn { background: #f0fdf4; color: #15803d; border-right: 1px solid #d1fae5; }
.footer-reject-btn  { background: #fef2f2; color: #b91c1c; }
.reject-panel-box { background: #fff5f5; border: 1.5px solid #fecaca; border-radius: 12px; padding: 20px; }
.reject-textarea { border: 1.5px solid #fca5a5; border-radius: 8px; font-size: 0.875rem; resize: vertical; transition: border-color 0.15s; width: 100%; }
.reject-textarea:focus { border-color: #ef4444; box-shadow: 0 0 0 3px rgba(239,68,68,0.1); outline: none; }
.approve-success-box { padding: 24px 16px 8px; }
.approve-checkmark { width: 64px; height: 64px; background: #dcfce7; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto; }
.approve-checkmark i { font-size: 2rem; color: #16a34a; }
.action-btn-lg { padding: 10px 22px !important; font-size: 0.9rem !important; border-radius: 10px !important; }
@media (max-width: 480px) {
    .footer-half-btn { font-size: 0.8rem; padding: 14px 6px; gap: 5px; }
    .reject-panel-box { padding: 14px; }
    .action-btn-lg { padding: 9px 14px !important; font-size: 0.82rem !important; }
}
</style>