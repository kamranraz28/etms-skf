<?php

namespace App\Http\Controllers;

use App\Models\VendorCategory;
use App\Models\VendorRequest;
use App\Services\VendorApprovalService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VendorApprovalController extends Controller
{
    public function index(Request $r)
    {
        $requests = VendorRequest::with([
            'vendor:id,name,email,phone,erp_code,account_group,status,bin,trade_license_no,tin_no,proprietor_name,nid,country,city,post_code,region,street,search_term,language,currency,notes',
            'vendor.categories:id,name',
            'workflowType:id,name,module',
            'currentStep',
            'requester:id,full_name',
            'approvals.actor:id,full_name',
        ])->where('status', 'pending_approval')
            ->orderBy('submitted_at')
            ->get();

        $history = VendorRequest::with([
            'vendor:id,name,email,erp_code,status',
            'workflowType:id,name',
            'requester:id,full_name',
            'approvals.actor:id,full_name',
        ])->whereIn('status', ['approved', 'rejected'])
            ->orderByDesc('decided_at')
            ->limit(50)
            ->get();

        $userRoles = $r->user()->roles()->pluck('role')->all();
        $categories = VendorCategory::orderBy('name')->get(['id', 'name']);

        return Inertia::render('VendorApprovals', compact('requests', 'history', 'userRoles', 'categories'));
    }

    public function decide(Request $r, VendorRequest $vendorRequest, VendorApprovalService $svc)
    {
        $data = $r->validate([
            'decision' => 'required|in:approved,rejected',
            'comment' => 'nullable|string',
        ]);

        try {
            $warning = null;
            $svc->decide(
                $vendorRequest,
                $r->user(),
                $data['decision'],
                $data['comment'] ?? null,
                $r,
                $warning
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($warning) {
            return back()->with('warning', $warning);
        }

        return back()->with('success', 'Vendor request ' . ($data['decision'] === 'approved' ? 'approved' : 'rejected') . '.');
    }
}
