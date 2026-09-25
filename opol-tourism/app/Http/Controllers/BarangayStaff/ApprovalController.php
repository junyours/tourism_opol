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
        \Illuminate\Support\Facades\Log::info('MEMTEST start: ' . round(memory_get_usage(true)/1024/1024, 2) . 'MB');
        $staff = Auth::user();

        // FIX: account-detail.blade.php accesses $account->providerDocuments
        // (for the "Submitted Documents" section) — this relationship was
        // never eager-loaded here, meaning every single account row
        // triggered its own separate query for its documents. A classic
        // N+1 pattern that predates the Services tab work below, but
        // combined with it pushed this page's total query count/memory
        // usage past the crash point. Eager-loading it means one extra
        // query total for every account's documents combined, not one
        // per account.
        $accounts = User::with(['barangay', 'providerDocuments'])
            ->where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', false)
            ->whereNull('deleted_at')
            ->orderByRaw("FIELD(approval_status, 'pending', 'rejected', 'approved')")
            ->orderBy('created_at', 'desc')
            ->get();

        $accountBase = User::where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', false)
            ->whereNull('deleted_at');

        $counts = (object)[
            'pending'  => (clone $accountBase)->where('approval_status', 'pending')->count(),
            'approved' => (clone $accountBase)->where('approval_status', 'approved')->count(),
            'rejected' => (clone $accountBase)->where('approval_status', 'rejected')->count(),
        ];

        $archivedAccounts = User::where('role', 'local_provider')
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', true)
            ->whereNull('deleted_at')
            ->orderBy('updated_at', 'desc')
            ->get();

        $archivedProviderCount = $archivedAccounts->count();
        \Illuminate\Support\Facades\Log::info('MEMTEST after accounts: ' . round(memory_get_usage(true)/1024/1024, 2) . 'MB');


        // Service credential approvals — transportation services only,
        // since vehicle_type/license_image/license_expiry/
        // vehicle_registration_image/vehicle_registration_expiry are
        // only ever populated for that category (see the migration that
        // added these columns to `services`). Scoped to this barangay
        // the same way $accounts is above.
        $services = Service::with(['provider', 'barangay'])
            ->where('category_id', Service::TRANSPORTATION_CATEGORY_ID)
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', false)
            ->whereIn('status', ['pending', 'approved', 'rejected'])
            ->orderByRaw("FIELD(status, 'pending', 'rejected', 'approved')")
            ->orderBy('updated_at', 'desc')
            ->get();

        $serviceBase = Service::where('category_id', Service::TRANSPORTATION_CATEGORY_ID)
            ->where('barangay_id', $staff->barangay_id)
            ->where('is_archived', false);

        $serviceCounts = (object)[
            'pending'  => (clone $serviceBase)->where('status', 'pending')->count(),
            'approved' => (clone $serviceBase)->where('status', 'approved')->count(),
            'rejected' => (clone $serviceBase)->where('status', 'rejected')->count(),
        ];

        \Illuminate\Support\Facades\Log::info('MEMTEST after services, before view: ' . round(memory_get_usage(true)/1024/1024, 2) . 'MB');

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