<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\PendingApproval;
use App\Models\Service;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ApprovalController extends Controller
{   public function index()
{
    return redirect()->route('barangay.listings.index')
        ->with('error', 'Approvals are currently disabled.');
}
    // public function index()
    // {
    //     $user = Auth::user();

    //     $approvals = PendingApproval::with(['submitter', 'reviewer'])
    //         ->whereHas('submitter', function($q) use ($user) {
    //             $q->where('barangay', $user->barangay);
    //         })
    //         ->orderBy('created_at', 'desc')
    //         ->get();

    //     return view('barangay-staff.approvals.index', compact('approvals'));
    // }

    public function approve($id)
    {
        $approval = PendingApproval::findOrFail($id);
        $user     = Auth::user();

        // Check if approval belongs to same barangay
        if ($approval->submitter->barangay !== $user->barangay) {
            abort(403, 'You do not have permission to approve this submission.');
        }

        $approval->approve($user->id);

        // Update the actual entity status
        if ($approval->entity_type === 'service') {
            Service::where('id', $approval->entity_id)->update([
                'status'      => 'approved',
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);
        } elseif ($approval->entity_type === 'product') {
            Product::where('id', $approval->entity_id)->update([
                'status'      => 'approved',
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);
        }

        return redirect()->route('barangay.approvals.index')
            ->with('success', 'Submission approved successfully!');
    }

    public function reject(Request $request, $id)
    {
        $request->validate([
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        $approval = PendingApproval::findOrFail($id);
        $user     = Auth::user();

        // Check if approval belongs to same barangay
        if ($approval->submitter->barangay !== $user->barangay) {
            abort(403, 'You do not have permission to reject this submission.');
        }

        $approval->reject($user->id, $request->rejection_reason);

        // Update the actual entity status
        if ($approval->entity_type === 'service') {
            Service::where('id', $approval->entity_id)->update([
                'status' => 'rejected',
            ]);
        } elseif ($approval->entity_type === 'product') {
            Product::where('id', $approval->entity_id)->update([
                'status' => 'rejected',
            ]);
        }

        return redirect()->route('barangay.approvals.index')
            ->with('success', 'Submission rejected.');
    }
}