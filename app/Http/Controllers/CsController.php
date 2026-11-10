<?php
namespace App\Http\Controllers;

use App\Events\CsApprovedByApprover;
use App\Models\Cs;
use App\Models\CsApproval;
use App\Models\CsItemSelection;
use App\Models\Tender;
use App\Models\WorkflowType;
use App\Models\WorkflowStep;
use App\Services\ErpSyncService;
use App\Models\CsTenderLog;
use App\Support\CsAudit;
use App\Support\DeviceInfo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;

class CsController extends Controller {
    public function index() {
        $rows = Cs::with('tender:id,tender_number,title,deadline', 'workflowType:id,name')
            ->orderByDesc('created_at')->get();
        return Inertia::render('CS/Index', ['rows' => $rows]);
    }

    public function show(Cs $cs) {
        session_write_close();
        $cs->load(['tender.pr', 'workflowType', 'currentStep', 'tenderLogs.newTender', 'tenderLogs.actor', 'creator:id,full_name', 'auditLogs.actor:id,full_name']);
        $items = $cs->items()->with('vendor:id,name,erp_code,email', 'bid:id,currency,price_includes_tax')->orderBy('rank')->get();
        $selections = $cs->selections()->with('vendor:id,name,erp_code')->get();
        $approvals = $cs->approvals()->with('workflowStep', 'actor:id,full_name')->orderBy('acted_at')->get();
        $erpLogs = $cs->erpLogs()->orderByDesc('synced_at')->get();
        $prItems = $cs->tender->pr->items ?? [];
        $workflowTypes = WorkflowType::with('steps')->orderBy('name')->get();
        $sapRfqs = $cs->sapRfqs()->get();
        return Inertia::render('CS/Show', compact('cs', 'items', 'selections', 'approvals', 'erpLogs', 'prItems', 'workflowTypes', 'sapRfqs'));
    }

    public function award(Request $r, Cs $cs) {
        if ($cs->status !== 'draft') return back()->with('error', 'CS is locked.');
        $data = $r->validate([
            'item_index' => 'required|integer|min:0',
            'awards' => 'required|array|min:1',
            'awards.*.vendor_id' => 'required|exists:vendors,id',
            'awards.*.qty' => 'required|numeric|min:0',
        ]);
        $prItems = $cs->tender->pr->items ?? [];
        $totalItemQty = (float) ($prItems[$data['item_index']]['qty'] ?? 0);
        $totalAwarded = (float) collect($data['awards'])->sum('qty');
        if ($totalAwarded > $totalItemQty) {
            return back()->with('error', 'Awarded quantity exceeds the item\'s requested quantity.');
        }
        foreach ($data['awards'] as $award) {
            CsItemSelection::where('cs_id', $cs->id)
                ->where('item_index', $data['item_index'])
                ->where('vendor_id', $award['vendor_id'])
                ->update(['qty' => $award['qty'], 'selected' => $award['qty'] > 0]);
        }
        $selectedVendorIds = CsItemSelection::where('cs_id', $cs->id)
            ->where('selected', true)->pluck('vendor_id')->unique();
        \App\Models\CsItem::where('cs_id', $cs->id)->update(['selected' => false]);
        \App\Models\CsItem::where('cs_id', $cs->id)
            ->whereIn('vendor_id', $selectedVendorIds)->update(['selected' => true]);

        $awardedTotal = (float) collect($data['awards'])->sum('qty');
        CsAudit::log(
            $cs,
            'awards_saved',
            'Awards updated for item #' . ($data['item_index'] + 1) . ' (awarded qty ' . $awardedTotal . ')',
            $r,
            ['item_index' => $data['item_index'], 'awards' => $data['awards']]
        );

        return back();
    }

    public function submit(Request $r, Cs $cs) {
        if ($cs->status !== 'draft') return back()->with('error', 'CS is already submitted.');
        if (! $cs->selections()->where('selected', true)->exists())
            return back()->with('error', 'Award at least one vendor for an item.');
        $prItems = $cs->tender->pr->items ?? [];
        foreach ($prItems as $idx => $item) {
            $awardedQty = (float) CsItemSelection::where('cs_id', $cs->id)
                ->where('item_index', $idx)->where('selected', true)->sum('qty');
            if ($awardedQty < (float) $item['qty']) {
                return back()->with('error', "Item \"{$item['name']}\" has only {$awardedQty} of {$item['qty']} {$item['unit']} awarded. Award the full quantity before submitting.");
            }
        }

        $data = $r->validate([
            'workflow_type_id' => 'required|exists:workflow_types,id',
        ]);

        $firstStep = WorkflowStep::where('workflow_type_id', $data['workflow_type_id'])
            ->orderBy('step_order')->first();
        if (!$firstStep) return back()->with('error', 'Workflow has no steps configured.');

        $cs->update([
            'status' => 'pending_approval',
            'workflow_type_id' => $data['workflow_type_id'],
            'current_step_id' => $firstStep->id,
            'submitted_at' => now(),
        ]);

        $wfName = WorkflowType::where('id', $data['workflow_type_id'])->value('name');
        CsAudit::log(
            $cs,
            'submitted',
            'Submitted for approval' . ($wfName ? " via workflow '{$wfName}'" : ''),
            $r,
            ['workflow_type_id' => $data['workflow_type_id']]
        );

        return back()->with('success', 'Submitted for approval');
    }

    public function decide(Request $r, Cs $cs) {
        $data = $r->validate([
            'decision' => 'required|in:approved,declined,re_tendered',
            'comment' => 'nullable|string',
        ]);
        $user = $r->user();

        if ($cs->status !== 'pending_approval')
            return back()->with('error', 'CS is not pending approval.');

        $currentStep = $cs->currentStep;
        if (!$currentStep)
            return back()->with('error', 'No active approval step.');

        $can = $user->hasRole($currentStep->role_name);
        if (! $can) return back()->with('error', 'Not authorized for this step.');

        if ($data['decision'] === 'approved') {
            CsApproval::create([
                'cs_id' => $cs->id,
                'step' => $currentStep->step_name,
                'workflow_step_id' => $currentStep->id,
                'decision' => 'approved',
                'comment' => $data['comment'] ?? null,
                'acted_by' => $user->id,
                'acted_at' => now(),
                ...DeviceInfo::capture($r),
            ]);

            $nextStep = WorkflowStep::where('workflow_type_id', $cs->workflow_type_id)
                ->where('step_order', $currentStep->step_order + 1)->first();

            if ($nextStep) {
                $cs->update(['current_step_id' => $nextStep->id]);
            } else {
                $cs->update(['status' => 'approved', 'current_step_id' => null, 'approved_at' => now()]);
                CsApprovedByApprover::dispatch($cs);
            }
            return back()->with('success', 'CS approved at ' . $currentStep->label);
        }

        if ($data['decision'] === 'declined') {
            CsApproval::create([
                'cs_id' => $cs->id,
                'step' => $currentStep->step_name,
                'workflow_step_id' => $currentStep->id,
                'decision' => 'rejected',
                'comment' => $data['comment'] ?? null,
                'acted_by' => $user->id,
                'acted_at' => now(),
                ...DeviceInfo::capture($r),
            ]);
            $cs->update(['status' => 'draft', 'current_step_id' => null]);
            return back()->with('success', 'CS returned to draft');
        }

        if ($data['decision'] === 're_tendered') {
            CsApproval::create([
                'cs_id' => $cs->id,
                'step' => $currentStep->step_name,
                'workflow_step_id' => $currentStep->id,
                'decision' => 're_tendered',
                'comment' => $data['comment'] ?? null,
                'acted_by' => $user->id,
                'acted_at' => now(),
                ...DeviceInfo::capture($r),
            ]);

            // Create a new tender from the same PR with deadline 7 days from now
            $oldTender = $cs->tender;
            $pr = $oldTender->pr;
            $newTender = Tender::create([
                'tender_number' => $oldTender->tender_number . '-RT-' . $cs->id,
                'pr_id' => $pr->id,
                'title' => $oldTender->title . ' (Re-tender)',
                'description' => $oldTender->description,
                'deadline' => now()->addDays(7),
                'status' => 'open',
                'created_by' => $user->id,
            ]);

            // Copy active vendors from old tender
            $oldVendorIds = $oldTender->vendors()->where('vendors.status', 'active')->pluck('vendors.id');
            foreach ($oldVendorIds as $vid) {
                \App\Models\TenderVendor::create(['tender_id' => $newTender->id, 'vendor_id' => $vid]);
            }

            // Copy item categories
            foreach ($oldTender->itemCategories as $ic) {
                \App\Models\TenderItemCategory::create([
                    'tender_id' => $newTender->id,
                    'item_index' => $ic->item_index,
                    'vendor_category_id' => $ic->vendor_category_id,
                ]);
            }

            CsTenderLog::create([
                'cs_id' => $cs->id,
                'new_tender_id' => $newTender->id,
                'acted_by' => $user->id,
                'reason' => $data['comment'] ?? 'Re-tender requested',
            ]);

            $cs->update(['status' => 're_tendered', 'current_step_id' => null]);

            return redirect()->route('app.tenders.show', $newTender)
                ->with('success', 'New tender created for re-tender');
        }

        return back()->with('error', 'Invalid decision.');
    }

    public function downloadPdf(Cs $cs) {
        if ($cs->status !== 'approved') {
            return back()->with('error', 'Only approved CS can be downloaded.');
        }

        $cs->load(['tender.pr', 'approvals.workflowStep', 'approvals.actor:id,full_name', 'workflowType']);
        $items = $cs->items()->with('vendor:id,name,erp_code,email', 'bid:id,currency,price_includes_tax')->orderBy('rank')->get();
        $selections = $cs->selections()->with('vendor:id,name,erp_code')->where('selected', true)->get();
        $prItems = $cs->tender->pr->items ?? [];

        $pdf = Pdf::loadView('pdf.cs', compact('cs', 'items', 'selections', 'prItems'));
        $filename = 'CS-' . $cs->id . '_' . ($cs->tender->tender_number ?? 'tender') . '.pdf';

        return $pdf->download($filename);
    }

    public function sendToErp(Request $r, Cs $cs, ErpSyncService $svc) {
        try {
            $svc->push($cs);
            CsAudit::log($cs, 'erp_sent', 'Award pushed to ERP system', $r);
            return back()->with('success', 'Sent to ERP');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
