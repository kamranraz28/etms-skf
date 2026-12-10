<?php

namespace App\Services;

use App\Events\VendorCreated;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorApproval;
use App\Models\VendorRequest;
use App\Models\WorkflowStep;
use App\Models\WorkflowType;
use App\Services\Sap\VendorOutboundService;
use App\Support\DeviceInfo;
use Illuminate\Http\Request;
use RuntimeException;

class VendorApprovalService
{
    public function __construct(private VendorOutboundService $erp) {}
    /** Create the request and put it on the first workflow step. */
    public function submit(Vendor $vendor, string $type, array $payload, ?int $workflowTypeId, User $actor): VendorRequest
    {
        $workflow = $workflowTypeId
            ? WorkflowType::with('steps')->find($workflowTypeId)
            : WorkflowType::with('steps')->where('module', 'vendor')->orderBy('name')->first();

        if (! $workflow || $workflow->module !== 'vendor') {
            throw new RuntimeException('Select a vendor approval workflow.');
        }

        $first = $workflow->steps()->orderBy('step_order')->first();
        if (! $first) {
            throw new RuntimeException('The selected workflow has no approval steps. Configure them in Workflow Types.');
        }

        if ($vendor->requests()->where('status', 'pending_approval')->exists()) {
            throw new RuntimeException('This vendor already has a pending approval request.');
        }

        return VendorRequest::create([
            'vendor_id' => $vendor->id,
            'type' => $type,
            'payload' => $payload,
            'status' => 'pending_approval',
            'workflow_type_id' => $workflow->id,
            'current_step_id' => $first->id,
            'requested_by' => $actor->id,
            'submitted_at' => now(),
        ]);
    }

    /** Approve/reject the current step; apply the change on the final approval. */
    public function decide(VendorRequest $request, User $actor, string $decision, ?string $comment, Request $http, ?string &$warning = null): VendorRequest
    {
        if ($request->status !== 'pending_approval') {
            throw new RuntimeException('This request is not pending approval.');
        }

        $step = $request->currentStep;
        if (! $step) {
            throw new RuntimeException('No active approval step.');
        }

        if (! $actor->hasRole($step->role_name)) {
            throw new RuntimeException('You are not authorized for this approval step (' . $step->label . ').');
        }

        VendorApproval::create([
            'vendor_request_id' => $request->id,
            'step' => $step->label,
            'workflow_step_id' => $step->id,
            'decision' => $decision === 'approved' ? 'approved' : 'rejected',
            'comment' => $comment,
            'acted_by' => $actor->id,
            'acted_at' => now(),
            ...DeviceInfo::capture($http),
        ]);

        if ($decision !== 'approved') {
            $request->update([
                'status' => 'rejected',
                'current_step_id' => null,
                'decided_at' => now(),
            ]);

            return $request;
        }

        $next = WorkflowStep::where('workflow_type_id', $request->workflow_type_id)
            ->where('step_order', '>', $step->step_order)
            ->orderBy('step_order')
            ->first();

        if ($next) {
            $request->update(['current_step_id' => $next->id]);

            return $request;
        }

        $warning = $this->apply($request);

        $request->update([
            'status' => 'approved',
            'current_step_id' => null,
            'decided_at' => now(),
        ]);

        return $request;
    }

    /** Apply an approved create/update/delete request to the vendor record. */
    private function apply(VendorRequest $request): ?string
    {
        $vendor = $request->vendor;
        if (! $vendor) {
            throw new RuntimeException('Vendor not found.');
        }

        if ($request->type === 'delete') {
            $vendor->delete(); // soft delete — historical bids/claims keep resolving

            return null;
        }

        $payload = $request->payload ?? [];
        $categoryIds = $payload['vendor_category_ids'] ?? null;
        unset($payload['vendor_category_ids']);

        $vendor->fill($payload);
        $vendor->save();

        if (is_array($categoryIds)) {
            $vendor->categories()->sync($categoryIds);
        }

        if ($request->type === 'create') {
            // Inclusion: the approved vendor becomes active.
            $vendor->update(['status' => 'active']);
            $vendor = $vendor->fresh();

            // A locally created vendor gets its SAP code on final approval.
            // Failure must not block the approval; staff can retry manually.
            $warning = null;
            if (empty($vendor->erp_code)) {
                try {
                    $result = $this->erp->create($vendor, request());
                    if (empty($result['vendor_code'])) {
                        $warning = 'Vendor approved, but SAP did not return an ERP code. Use "Create vendor in SAP" on the Vendors page to retry.';
                    }
                } catch (\Throwable $e) {
                    $warning = 'Vendor approved, but SAP sync failed: ' . $e->getMessage()
                        . ' Use "Create vendor in SAP" on the Vendors page to retry.';
                }
            }

            event(new VendorCreated($vendor->fresh(), 'password'));
            TenderInvitationService::inviteVendorToOpenTenders($vendor->fresh('categories'));

            return $warning;
        }

        // Update: activating a vendor may open new tender invitations.
        if ($vendor->status === 'active') {
            TenderInvitationService::inviteVendorToOpenTenders($vendor->fresh('categories'));
        }

        return null;
    }
}
