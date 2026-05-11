<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Mail\ProviderStatusMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class ApprovalController extends Controller
{
    // ── Index ─────────────────────────────────────────────────
    public function index(Request $request)
    {
        $staff = Auth::user();

        $accounts = User::with('barangay')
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

        return view('barangay-staff.providers.index', compact(
            'accounts', 'counts',
            'archivedAccounts',
            'archivedProviderCount'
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
}