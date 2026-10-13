<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Mail\ProviderStatusMail;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class ApprovalController extends Controller
{
    // ── Index ─────────────────────────────────────────────────
    // Renders BOTH account approvals (User::approval_status — is this
    // person allowed to be a provider at all, decided once at
    // registration) AND service credential approvals (Service::status
    // — is THIS specific transportation service's vehicle/license/CR
    // valid, which can recur every time those credentials change).
    // Genuinely different models and workflows, kept on two segregated
    // tabs of the same page rather than merged into one list.
    public function index(Request $request)
    {
        $staff = Auth::user();

        // Eager-load everything the shared review modal needs (documents,
        // barangay name) so the page never queries per row.
        $accounts = User::with(['barangay:id,name', 'providerDocuments'])
            ->where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->orderByRaw("FIELD(approval_status, 'pending', 'rejected', 'approved')")
            ->orderBy('created_at', 'desc')
            ->get();

        // Tab/pill counts come from the rows already in memory — the list
        // above is exactly the non-archived set, so no extra COUNT queries.
        $byStatus = $accounts->countBy('approval_status');
        $counts = (object) [
            'pending'  => (int) ($byStatus['pending']  ?? 0),
            'approved' => (int) ($byStatus['approved'] ?? 0),
            'rejected' => (int) ($byStatus['rejected'] ?? 0),
        ];

        $archivedAccounts = User::where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', true)
            ->whereNull('deleted_at')
            ->orderBy('updated_at', 'desc')
            ->get();

        $archivedProviderCount = $archivedAccounts->count();

        // Service credential approvals — transportation services only.
        $services = Service::with(['provider:id,full_name', 'barangay:id,name'])
            ->where('category_id', Service::TRANSPORTATION_CATEGORY_ID)
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', false)
            ->whereIn('status', ['pending', 'approved', 'rejected'])
            ->orderByRaw("FIELD(status, 'pending', 'rejected', 'approved')")
            ->orderBy('updated_at', 'desc')
            ->get();

        $svcByStatus = $services->countBy('status');
        $serviceCounts = (object) [
            'pending'  => (int) ($svcByStatus['pending']  ?? 0),
            'approved' => (int) ($svcByStatus['approved'] ?? 0),
            'rejected' => (int) ($svcByStatus['rejected'] ?? 0),
        ];

        return view('barangay-staff.providers.index', compact(
            'accounts', 'counts',
            'archivedAccounts',
            'archivedProviderCount',
            'services', 'serviceCounts'
        ));
    }

    // ── Approve Account ───────────────────────────────────────
    public function approve(Request $request, $id)
    {
        $staff    = Auth::user();
        $provider = User::where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $provider->update([
            'approval_status'  => 'approved',
            'rejection_reason' => null,
            'is_active'        => true,
        ]);

        if ($request->boolean('notify_email') && $provider->email) {
            try {
                Mail::to($provider->email)
                    ->send(new ProviderStatusMail($provider->full_name, 'approved'));
            } catch (\Exception $e) {
                \Log::warning("Could not send approval email to {$provider->email}: " . $e->getMessage());
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "{$provider->full_name}'s account has been approved."]);
        }

        return redirect()->route('barangay.approvals.index')
            ->with('success', "{$provider->full_name}'s account has been approved.");
    }

    // ── Reject Account ────────────────────────────────────────
    public function reject(Request $request, $id)
    {
        $request->validate(['rejection_reason' => 'required|string|min:10|max:500']);

        $staff    = Auth::user();
        $provider = User::where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $provider->update([
            'approval_status'  => 'rejected',
            'rejection_reason' => $request->rejection_reason,
            'is_active'        => false,
        ]);

        if ($request->boolean('notify_email') && $provider->email) {
            try {
                Mail::to($provider->email)
                    ->send(new ProviderStatusMail($provider->full_name, 'rejected', $request->rejection_reason));
            } catch (\Exception $e) {
                \Log::warning("Could not send rejection email to {$provider->email}: " . $e->getMessage());
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "{$provider->full_name}'s account has been rejected."]);
        }

        return redirect()->route('barangay.approvals.index')
            ->with('success', "{$provider->full_name}'s account has been rejected.");
    }

    // ── Archive Account ───────────────────────────────────────
    public function archiveAccount(Request $request, $id)
    {
        $staff    = Auth::user();
        $provider = User::where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->findOrFail($id);

        $provider->update(['is_archived' => true, 'is_active' => false]);

        return redirect()->route('barangay.approvals.index', [
            'filter' => $request->input('filter', 'pending'),
        ])->with('success', 'Account archived.');
    }

    // ── Restore Account ───────────────────────────────────────
    public function restoreAccount(Request $request, $id)
    {
        $staff    = Auth::user();
        $provider = User::where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->findOrFail($id);

        $provider->update(['is_archived' => false, 'is_active' => true]);

        return redirect()->route('barangay.approvals.index')
            ->with('success', 'Account restored.');
    }

    // ═══════════════════════════════════════════════════════════
    //  Service Credential Approvals — segregated from the account
    //  approval methods above. Operates on Service::status, not
    //  User::approval_status. Scoped to this barangay AND to
    //  transportation services only (the only category these
    //  credential fields are ever collected for) — a staff member
    //  can never approve/reject a service belonging to a different
    //  barangay or a non-transportation service, enforced by the
    //  same where() scoping pattern used throughout this controller.
    // ═══════════════════════════════════════════════════════════

    // ── Approve Service Credentials ────────────────────────────
    public function approveService(Request $request, $id)
    {
        $staff   = Auth::user();
        $service = Service::where('category_id', Service::TRANSPORTATION_CATEGORY_ID)
            ->where('barangay_id', $staff->barangay_id)
            ->findOrFail($id);

        $service->update([
            'status'      => 'approved',
            'approved_by' => $staff->id,
            'approved_at' => now(),
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "{$service->name}'s credentials have been approved."]);
        }

        return redirect()->route('barangay.approvals.index')
            ->with('success', "{$service->name}'s credentials have been approved.");
    }

    // ── Reject Service Credentials ─────────────────────────────
    // Same 10-character minimum reason requirement as reject() above —
    // a provider whose vehicle credentials are rejected needs to know
    // specifically what to fix (expired document, unreadable photo,
    // wrong vehicle type, etc.) before resubmitting, not just "rejected"
    // with no explanation.
    public function rejectService(Request $request, $id)
    {
        $request->validate(['rejection_reason' => 'required|string|min:10|max:500']);

        $staff   = Auth::user();
        $service = Service::where('category_id', Service::TRANSPORTATION_CATEGORY_ID)
            ->where('barangay_id', $staff->barangay_id)
            ->findOrFail($id);

        $service->update([
            'status'            => 'rejected',
            'rejection_reason'  => $request->rejection_reason,
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => "{$service->name}'s credentials have been rejected."]);
        }

        return redirect()->route('barangay.approvals.index')
            ->with('success', "{$service->name}'s credentials have been rejected.");
    }
}