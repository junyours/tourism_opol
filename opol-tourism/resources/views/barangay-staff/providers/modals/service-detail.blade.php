{{-- ONE shared service-credential review modal for the whole page.
     Filled from the clicked row's data-s payload by openSvc(). --}}
<div class="modal fade" id="smModal" tabindex="-1">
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
                    <div class="avatar-circle avatar-primary" style="width:46px;height:46px;font-size:1.1rem;"><i class="bi bi-truck"></i></div>
                    <div><h5 class="modal-title mb-0" id="smName" style="color:#fff;"></h5></div>
                </div>
                <div id="smSubmitted" style="display:none;position:absolute;left:50%;transform:translateX(-50%);text-align:center;pointer-events:none;">
                    <div style="font-size:0.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:0.07em;font-weight:700;">Submitted</div>
                    <div id="smSubDate" style="font-size:0.88rem;color:#fff;font-weight:600;line-height:1.3;"></div>
                    <div id="smSubTime" style="font-size:0.75rem;color:#cbd5e1;"></div>
                </div>
            </div>

            <div class="modal-body" style="flex:1 1 auto;overflow-y:auto;padding:0;">

                <div id="smMainBody" style="padding:24px 24px 20px 24px;">
                    <div class="row g-3 mb-4">
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Provider</span><span class="detail-val" id="smProv"></span></div></div>
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Vehicle Type</span><span class="detail-val" id="smVehicle"></span></div></div>
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Barangay</span><span class="detail-val" id="smBarangay"></span></div></div>
                        <div class="col-sm-6"><div class="detail-item"><span class="detail-label">Status</span><span class="status-badge" id="smStatus"></span></div></div>
                        <div class="col-12" id="smReasonWrap" style="display:none;">
                            <div class="detail-item">
                                <span class="detail-label text-danger">Rejection Reason</span>
                                <span class="detail-val text-danger" id="smReason"></span>
                            </div>
                        </div>
                    </div>

                    <div style="border-top:1px solid #f1f5f9;padding-top:16px;">
                        <div style="font-size:0.75rem;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:0.06em;margin-bottom:12px;">
                            <i class="bi bi-file-earmark-image me-1"></i>Submitted Documents
                        </div>
                        <div id="smDocs"></div>
                    </div>
                </div>

                <div id="smRejectPanel" style="display:none;padding:0 24px 24px 24px;">
                    <div class="reject-panel-box">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <div style="width:36px;height:36px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                <i class="bi bi-envelope-x" style="color:#dc2626;font-size:1rem;"></i>
                            </div>
                            <div>
                                <div style="font-weight:700;font-size:0.95rem;color:#1e293b;">Rejection Reason</div>
                                <div style="font-size:0.78rem;color:#94a3b8;">The provider will see this reason and can resubmit corrected credentials.</div>
                            </div>
                        </div>
                        <textarea id="smRejectInput" class="form-control reject-textarea" rows="4"
                                  placeholder="e.g. License photo is unreadable, or vehicle registration has expired…"
                                  minlength="10" maxlength="500"></textarea>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <div class="form-text">Min 10 · Max 500 characters</div>
                            <div id="smRejectCount" class="form-text">0 / 500</div>
                        </div>
                        <div id="smRejectError"
                             style="display:none;margin-top:10px;padding:10px 14px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;font-size:0.83rem;color:#b91c1c;"></div>
                    </div>
                </div>

                <div id="smApprovePanel" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div class="approve-checkmark mb-3"><i class="bi bi-check-circle-fill"></i></div>
                        <h5 style="font-weight:700;color:#15803d;margin-bottom:6px;">Credentials Approved!</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;"><strong class="sm-name"></strong> can now accept bookings.</p>
                    </div>
                </div>

                <div id="smRejectSuccessPanel" style="display:none;padding:16px 24px 20px 24px;text-align:center;">
                    <div class="approve-success-box">
                        <div style="width:64px;height:64px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                            <i class="bi bi-envelope-x-fill" style="font-size:2rem;color:#dc2626;"></i>
                        </div>
                        <h5 style="font-weight:700;color:#b91c1c;margin-bottom:6px;">Credentials Rejected</h5>
                        <p style="color:#64748b;font-size:0.9rem;margin-bottom:4px;"><strong class="sm-name"></strong>'s provider has been notified and can resubmit.</p>
                    </div>
                </div>
            </div>

            <div class="modal-footer" style="padding:0;border-top:1px solid #e2e8f0;flex-shrink:0;border-radius:0 0 16px 16px;overflow:hidden;">
                <div id="smFooterMain" style="width:100%;display:flex;margin:0;padding:0;">
                    <button type="button" class="footer-half-btn footer-approve-btn" id="smApproveBtn">
                        <i class="bi bi-check-lg"></i><span>Approve</span>
                    </button>
                    <button type="button" class="footer-half-btn footer-reject-btn" id="smShowRejectBtn">
                        <i class="bi bi-x-lg"></i><span>Reject</span>
                    </button>
                </div>
                <div id="smFooterReject" style="display:none;width:100%;justify-content:space-between;padding:12px 16px;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="action-btn action-view action-btn-lg" id="smHideRejectBtn">
                        <i class="bi bi-arrow-left"></i> Back
                    </button>
                    <button type="button" class="action-btn action-reject action-btn-lg" id="smSendRejectBtn">
                        <i class="bi bi-envelope-x"></i><span>Send Rejection!</span>
                    </button>
                </div>
                <div id="smFooterApprove" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg" data-bs-dismiss="modal" onclick="window.location.reload()">
                        <i class="bi bi-check2"></i> Done
                    </button>
                </div>
                <div id="smFooterRejectSuccess" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
                    <button type="button" class="action-btn action-view action-btn-lg" data-bs-dismiss="modal" onclick="window.location.reload()">
                        <i class="bi bi-check2"></i> Done
                    </button>
                </div>
                <div id="smFooterClose" style="display:none;width:100%;justify-content:flex-end;padding:12px 16px;">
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
    var approveHtml = $('smApproveBtn').innerHTML;
    var rejectHtml  = $('smSendRejectBtn').innerHTML;

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.content : '';
    }
    function footer(name) {
        ['Main', 'Reject', 'Approve', 'RejectSuccess', 'Close'].forEach(function (n) {
            var e = $('smFooter' + n);
            if (e) e.style.display = (n === name) ? 'flex' : 'none';
        });
    }
    function showErr(msg) { var e = $('smRejectError'); e.textContent = msg; e.style.display = ''; }
    function busy(btn, on, html) {
        btn.disabled = on;
        btn.innerHTML = on ? '<span class="spinner-border spinner-border-sm me-1"></span> Processing…' : html;
    }

    function renderDocs(docs) {
        var box = $('smDocs');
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
                '<div style="font-size:0.78rem;font-weight:700;color:#475569;"><i class="bi bi-' + esc(d.icon) + ' me-1 text-teal"></i>' + esc(d.label) + '</div>' +
                '<button type="button" data-doc="' + i + '" style="background:none;border:none;padding:0;font-size:0.75rem;color:#0ea5e9;font-weight:600;cursor:pointer;"><i class="bi bi-arrows-fullscreen me-1"></i>View</button>' +
                '</div>' +
                '<div data-doc="' + i + '" style="display:block;cursor:zoom-in;"><img src="' + esc(d.url) + '" alt="' + esc(d.label) + '" loading="lazy" decoding="async" style="width:100%;height:180px;object-fit:cover;display:block;"></div>' +
                '<div style="padding:8px 14px;border-top:1px solid #e2e8f0;font-size:0.75rem;color:' + (d.expired ? '#ef4444' : '#64748b') + ';font-weight:600;">' +
                'Expires: ' + esc(d.expiry) + (d.expired ? ' (expired)' : '') + '</div>' +
                '</div></div>';
        });
        box.innerHTML = html + '</div>';
    }

    $('smDocs').addEventListener('click', function (e) {
        var t = e.target.closest('[data-doc]');
        if (!t || !cur) return;
        var d = cur.docs[+t.dataset.doc];
        if (d) openLightbox(d.url, d.label, true);
    });

    window.openSvc = function (d) {
        cur = d;
        $('smName').textContent    = d.name;
        $('smProv').textContent    = d.prov;
        $('smVehicle').textContent = d.vehicle;
        $('smBarangay').textContent = d.barangay || '—';
        var st = $('smStatus');
        st.className = 'status-badge status-' + d.sc;
        st.textContent = d.status.charAt(0).toUpperCase() + d.status.slice(1);

        $('smReasonWrap').style.display = (d.status === 'rejected' && d.reason) ? '' : 'none';
        $('smReason').textContent = d.reason || '';

        $('smSubmitted').style.display = d.isApproved ? 'none' : '';
        $('smSubDate').textContent = d.date;
        $('smSubTime').textContent = d.time;

        document.querySelectorAll('#smModal .sm-name').forEach(function (e) { e.textContent = d.name; });

        renderDocs(d.docs || []);

        $('smMainBody').style.display = '';
        ['smRejectPanel', 'smApprovePanel', 'smRejectSuccessPanel'].forEach(function (id) { $(id).style.display = 'none'; });
        $('smRejectInput').value = '';
        $('smRejectCount').textContent = '0 / 500';
        $('smRejectError').style.display = 'none';
        busy($('smApproveBtn'), false, approveHtml);
        busy($('smSendRejectBtn'), false, rejectHtml);
        footer(d.isPending ? 'Main' : 'Close');

        bootstrap.Modal.getOrCreateInstance($('smModal')).show();
    };

    $('smRejectInput').addEventListener('input', function () {
        $('smRejectCount').textContent = this.value.length + ' / 500';
    });
    $('smShowRejectBtn').addEventListener('click', function () {
        $('smRejectPanel').style.display = '';
        footer('Reject');
        $('smRejectError').style.display = 'none';
        setTimeout(function () { $('smRejectInput').focus(); }, 60);
    });
    $('smHideRejectBtn').addEventListener('click', function () {
        $('smRejectPanel').style.display = 'none';
        footer('Main');
    });

    function send(url, fd) {
        fd.append('_method', 'PATCH');
        fd.append('_token', csrf());
        return fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
    }

    $('smApproveBtn').addEventListener('click', function () {
        var btn = this;
        busy(btn, true);
        send(cur.approveUrl, new FormData()).then(function () {
            $('smMainBody').style.display = 'none';
            $('smApprovePanel').style.display = '';
            footer('Approve');
        }).catch(function (err) { busy(btn, false, approveHtml); alert('Approve failed: ' + err.message); });
    });

    $('smSendRejectBtn').addEventListener('click', function () {
        var btn = this;
        var reason = $('smRejectInput').value.trim();
        if (reason.length < 10)  { showErr('Please enter at least 10 characters.'); return; }
        if (reason.length > 500) { showErr('Maximum 500 characters.'); return; }
        $('smRejectError').style.display = 'none';
        busy(btn, true);
        var fd = new FormData();
        fd.append('rejection_reason', reason);
        send(cur.rejectUrl, fd).then(function () {
            $('smMainBody').style.display = 'none';
            $('smRejectPanel').style.display = 'none';
            $('smRejectSuccessPanel').style.display = '';
            footer('RejectSuccess');
        }).catch(function (err) { busy(btn, false, rejectHtml); showErr('Failed: ' + err.message + '. Please try again.'); });
    });
})();
</script>