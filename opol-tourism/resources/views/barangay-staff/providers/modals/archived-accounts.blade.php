{{-- ── ARCHIVED ACCOUNTS MODAL ── --}}
<div class="modal fade" id="archiveAccountsModal" tabindex="-1" aria-hidden="true" style="display:none;">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:16px;border:none;box-shadow:0 20px 60px rgba(0,0,0,0.18);">

            <div class="modal-header review-modal-header" style="border-bottom:none;border-radius:16px 16px 0 0;">
                <h5 class="modal-title" style="color:#fff;">
                    <i class="bi bi-archive me-2"></i>Archived Accounts
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body p-0">
                @if($archivedAccounts->isEmpty())
                    <div class="empty-state">
                        <i class="bi bi-archive"></i>
                        <p>No archived accounts found.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="archived-table">
                            <thead>
                                <tr>
                                    <th class="ps-3">Name</th>
                                    <th>Email</th>
                                    <th>Submitted</th>
                                    <th>Status</th>
                                    <th class="text-end pe-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($archivedAccounts as $ap)
                                @php
                                    $apName  = $ap->full_name ?? 'Unknown';
                                    $apEmail = $ap->email ?? '—';
                                    $apSc    = match($ap->approval_status) {
                                        'approved' => 'success',
                                        'rejected' => 'danger',
                                        default    => 'warning'
                                    };
                                @endphp
                                <tr>
                                    <td class="ps-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="avatar-circle avatar-primary">
                                                {{ strtoupper(substr($apName, 0, 1)) }}
                                            </div>
                                            <div class="row-title">{{ $apName }}</div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="row-sub">{{ $apEmail }}</div>
                                    </td>
                                    <td>
                                        <span class="row-sub">{{ $ap->created_at->format('M d, Y') }}</span>
                                        <div class="row-sub">{{ $ap->created_at->format('h:i A') }}</div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-{{ $apSc }}">
                                            {{ ucfirst($ap->approval_status) }}
                                        </span>
                                    </td>
                                    <td class="text-end pe-3">
                                        <form method="POST"
                                              action="{{ route('barangay.approvals.accounts.restore', $ap->id) }}"
                                              id="restoreAcctForm{{ $ap->id }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="redirect_tab" value="accounts">
                                            <input type="hidden" name="filter" value="">
                                            <button type="button" class="action-btn action-approve"
                                                    onclick="showRestorePopup('restoreAcctForm{{ $ap->id }}', '{{ addslashes($apName) }}')">
                                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="modal-footer" style="background:#f8fafc;border-radius:0 0 16px 16px;">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>

{{-- ── RESTORE CONFIRMATION POPUP ── --}}
<div id="restorePopupOverlay"
     style="display:none;position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,0.45);align-items:center;justify-content:center;">
    <div onclick="event.stopPropagation()"
         style="background:#fff;border-radius:16px;padding:28px 28px 20px;max-width:380px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.2);text-align:center;">
        <div style="width:52px;height:52px;background:#f0fdf4;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">
            <i class="bi bi-arrow-counterclockwise" style="font-size:1.5rem;color:#15803d;"></i>
        </div>
        <h6 style="font-weight:700;color:#1e293b;margin-bottom:6px;">Restore Account?</h6>
        <p id="restorePopupMsg" style="font-size:0.875rem;color:#64748b;margin-bottom:20px;"></p>
        <div style="display:flex;gap:8px;justify-content:center;">
            <button onclick="closeRestorePopup()"
                    style="padding:9px 22px;border-radius:8px;border:1.5px solid #e2e8f0;background:#fff;color:#475569;font-weight:600;font-size:0.875rem;cursor:pointer;transition:background 0.15s;"
                    onmouseover="this.style.background='#f1f5f9'"
                    onmouseout="this.style.background='#fff'">
                Cancel
            </button>
            <button id="restorePopupConfirmBtn"
                    style="padding:9px 22px;border-radius:8px;border:none;background:#15803d;color:#fff;font-weight:600;font-size:0.875rem;cursor:pointer;transition:background 0.15s;"
                    onmouseover="this.style.background='#166534'"
                    onmouseout="this.style.background='#15803d'">
                Restore
            </button>
        </div>
    </div>
</div>

<style>
.archived-table { width: 100%; border-collapse: collapse; }
.archived-table thead tr { border-bottom: 1px solid #e2e8f0; background: #f8fafc; }
.archived-table th { padding: 11px 16px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #94a3b8; }
.archived-table tbody tr { border-bottom: 1px solid #f1f5f9; transition: background 0.12s; }
.archived-table tbody tr:last-child { border-bottom: none; }
.archived-table tbody tr:hover { background: #f8fafc; }
.archived-table td { padding: 13px 16px; vertical-align: middle; }
</style>

<script>
(function () {
    document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById('archiveAccountsModal');
        if (modal) {
            modal.style.display = 'none';
            modal.classList.remove('show');
            modal.removeAttribute('aria-modal');
            modal.setAttribute('aria-hidden', 'true');
        }
        var backdrop = document.querySelector('.modal-backdrop');
        if (backdrop) backdrop.remove();
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
    });

    var _restoreFormId = null;

    window.showRestorePopup = function (formId, name) {
        _restoreFormId = formId;
        document.getElementById('restorePopupMsg').textContent =
            'This will restore "' + name + '" back to the active accounts list.';
        var overlay = document.getElementById('restorePopupOverlay');
        overlay.style.display = 'flex';

        document.getElementById('restorePopupConfirmBtn').onclick = function () {
            var f = document.getElementById(_restoreFormId);
            if (f) {
                // Write the current active filter into the form's hidden filter input
                var filterInput = f.querySelector('input[name="filter"]');
                if (!filterInput) {
                    filterInput = document.createElement('input');
                    filterInput.type = 'hidden';
                    filterInput.name = 'filter';
                    f.appendChild(filterInput);
                }
                // FIX: referenced a 'panelAccounts' element that doesn't
                // exist in this page — the actual tab sections are
                // 'accountsSection'/'servicesSection' (see
                // providers_index.blade.php's switchSection()). The old
                // line threw "Cannot read properties of null" and broke
                // the filter-preserving redirect entirely, since this
                // handler never got past that line to actually submit
                // the form.
                var accountsEl = document.getElementById('accountsSection');
                var isAccounts = !accountsEl || accountsEl.style.display !== 'none';
                filterInput.value = isAccounts ? (window._acctFilter || 'pending') : (window._svcFilter || 'pending');
                f.submit();
            }
        };
    };

    window.closeRestorePopup = function () {
        document.getElementById('restorePopupOverlay').style.display = 'none';
        _restoreFormId = null;
    };

    document.getElementById('restorePopupOverlay').addEventListener('click', function (e) {
        if (e.target === this) window.closeRestorePopup();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') window.closeRestorePopup();
    });
})();
</script>