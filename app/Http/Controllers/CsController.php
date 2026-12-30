<?php
namespace App\Http\Controllers;

use App\Events\CsApprovedByApprover;
use App\Models\BidAttachment;
use App\Models\BidPriceNegotiation;
use App\Models\Cs;
use App\Models\CsApproval;
use App\Models\CsItemSelection;
use App\Models\Tender;
use App\Models\TenderAttachment;
use App\Models\WorkflowType;
use App\Models\WorkflowStep;
use App\Services\ErpSyncService;
use App\Models\CsTenderLog;
use App\Models\Po;
use App\Models\Vendor;
use App\Support\AttachmentStream;
use App\Support\CsAudit;
use App\Support\DeviceInfo;
use App\Support\TenderAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
        $items = $cs->items()->with('vendor:id,name,erp_code,email', 'bid:id,currency,price_includes_tax,lead_time')->orderBy('rank')->get();
        $selections = $cs->selections()->with('vendor:id,name,erp_code', 'bid:id,currency,lead_time')->get();
        $negotiations = BidPriceNegotiation::where('tender_id', $cs->tender_id)
            ->orderBy('created_at')
            ->get(['id', 'bid_id', 'vendor_id', 'item_name', 'item_index', 'old_price', 'offered_price', 'counter_price', 'status']);
        $approvals = $cs->approvals()->with('workflowStep', 'actor:id,full_name')->orderBy('acted_at')->get();
        $erpLogs = $cs->erpLogs()->orderByDesc('synced_at')->get();
        $prItems = $cs->tender->pr->items ?? [];
        $workflowTypes = WorkflowType::where('module', 'cs')->with('steps')->orderBy('name')->get();
        $sapRfqs = $cs->sapRfqs()->get();
        $tenderAttachments = $cs->tender->attachments()->with('uploader:id,full_name')->orderByDesc('created_at')->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'source' => 'tender',
                'name' => $a->original_name,
                'mime_type' => $a->mime_type,
                'file_size' => $a->file_size,
                'uploaded_by' => $a->uploader?->full_name,
                'vendor' => null,
                'vendor_erp' => null,
                'submitted_at' => null,
                'created_at' => $a->created_at?->toIso8601String(),
                'url' => route('app.cs.attachments.tender', ['cs' => $cs->id, 'attachment' => $a->id]),
                'download_url' => route('app.cs.attachments.tender', ['cs' => $cs->id, 'attachment' => $a->id, 'download' => 1]),
            ]);
        $bidAttachments = BidAttachment::whereIn('bid_id', $cs->tender->bids()->select('id'))
            ->with(['bid:id,vendor_id,submitted_at', 'bid.vendor:id,name,erp_code'])
            ->orderBy('id')->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'source' => 'bid',
                'name' => $a->original_name,
                'mime_type' => $a->mime_type,
                'file_size' => $a->file_size,
                'uploaded_by' => null,
                'vendor' => $a->bid?->vendor?->name,
                'vendor_erp' => $a->bid?->vendor?->erp_code,
                'submitted_at' => $a->bid?->submitted_at?->toIso8601String(),
                'created_at' => $a->created_at?->toIso8601String(),
                'url' => route('app.cs.attachments.bid', ['cs' => $cs->id, 'attachment' => $a->id]),
                'download_url' => route('app.cs.attachments.bid', ['cs' => $cs->id, 'attachment' => $a->id, 'download' => 1]),
            ]);
        $attachments = $tenderAttachments->concat($bidAttachments)->values();
        return Inertia::render('CS/Show', compact('cs', 'items', 'selections', 'approvals', 'erpLogs', 'prItems', 'workflowTypes', 'sapRfqs', 'attachments', 'negotiations'));
    }

    public function tenderAttachment(Request $r, Cs $cs, TenderAttachment $attachment) {
        abort_unless($cs->tender_id === $attachment->tender_id, 404);
        abort_if($cs->tender?->status === 'open', 403, 'Attachments are sealed until the tender is closed.');
        return AttachmentStream::response($r, $attachment->stored_path, $attachment->original_name);
    }

    public function bidAttachment(Request $r, Cs $cs, BidAttachment $attachment) {
        $bid = $attachment->bid;
        abort_unless($bid && $bid->tender_id === $cs->tender_id, 404);
        abort_if($cs->tender?->status === 'open', 403, 'Attachments are sealed until the tender is closed.');
        return AttachmentStream::response($r, $attachment->stored_path, $attachment->original_name);
    }

    /** Upload tender documents directly from the comparison statement screen. */
    public function storeAttachment(Request $r, Cs $cs) {
        $data = $r->validate([
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx|max:10240',
        ]);

        $totalSize = collect($data['files'])->sum(fn ($f) => $f->getSize());
        if ($totalSize > 40 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'files' => 'The total upload size must be 40 MB or less.',
            ]);
        }

        $tender = $cs->tender;
        if (! $tender) {
            return back()->with('error', 'Tender not found for this comparison statement.');
        }

        $created = 0;
        foreach ($data['files'] as $file) {
            $path = $file->store('tender-attachments/' . $tender->id, 'public');
            $tender->attachments()->create([
                'uploaded_by' => $r->user()->id,
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $path,
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
            ]);
            $created++;
        }

        $names = collect($data['files'])->map(fn ($f) => $f->getClientOriginalName())->all();
        TenderAudit::log($tender, 'attachment_added', "$created tender attachment(s) uploaded from comparison statement", $r, [
            'count' => $created,
            'files' => $names,
            'cs_id' => $cs->id,
        ]);
        CsAudit::log($cs, 'attachment_added', "$created attachment(s) uploaded", $r, [
            'count' => $created,
            'files' => $names,
        ]);

        return back()->with('success', "$created attachment(s) uploaded.");
    }

    /** Remove a tender attachment uploaded from the comparison statement screen. */
    public function destroyAttachment(Request $r, Cs $cs, TenderAttachment $attachment) {
        abort_unless($cs->tender_id === $attachment->tender_id, 404);

        $name = $attachment->original_name;
        Storage::disk('public')->delete($attachment->stored_path);
        $attachment->delete();

        TenderAudit::log($cs->tender, 'attachment_removed', "Tender attachment removed from comparison statement: $name", $r, [
            'name' => $name,
            'cs_id' => $cs->id,
        ]);
        CsAudit::log($cs, 'attachment_removed', "Attachment removed: $name", $r, ['name' => $name]);

        return back()->with('success', 'Attachment removed.');
    }

    public function updateRemarks(Request $r, Cs $cs) {
        if ($cs->status !== 'draft') {
            return back()->with('error', 'Remarks can only be edited while the CS is in draft.');
        }

        $data = $r->validate([
            'remarks' => 'nullable|string|max:5000',
        ]);

        $old = $cs->remarks;
        $new = $data['remarks'] ?? null;
        $cs->update(['remarks' => $new]);

        if ($old !== $new) {
            CsAudit::log($cs, 'remarks_updated', $new ? 'CS remarks updated' : 'CS remarks cleared', $r, [
                'old' => $old,
                'new' => $new,
            ]);
        }

        return back()->with('success', 'Remarks saved.');
    }

    /**
     * Item-wise previous purchase prices from the latest matching PO line,
     * compared with the current lowest bid and awarded price.
     */
    public function previousPrices(Cs $cs) {
        $cs->loadMissing('tender.pr');
        $prItems = $cs->tender->pr->items ?? [];

        // Newest POs first; first matching line wins.
        $pos = Po::whereNotNull('po_date')
            ->orderByDesc('po_date')
            ->orderByDesc('id')
            ->get(['id', 'po_number', 'po_date', 'vendor_erp_code', 'currency', 'items']);

        $byMaterial = [];
        $byName = [];
        $normalize = fn ($value) => mb_strtolower(trim((string) $value));
        foreach ($pos as $po) {
            foreach ($po->items ?? [] as $line) {
                $material = trim((string) ($line['material_code'] ?? ''));
                $name = $normalize($line['name'] ?? '');
                $entry = [
                    'unit_price' => (float) ($line['unit_price'] ?? 0),
                    'currency' => $line['currency'] ?? $po->currency ?? 'BDT',
                    'unit' => $line['unit'] ?? ($line['order_uom'] ?? null),
                    'qty' => $line['qty'] ?? null,
                    'po_number' => $po->po_number,
                    'po_date' => $po->po_date?->toDateString(),
                    'vendor_erp_code' => $po->vendor_erp_code,
                ];
                if ($material !== '' && ! isset($byMaterial[$material])) {
                    $byMaterial[$material] = $entry;
                }
                if ($name !== '' && ! isset($byName[$name])) {
                    $byName[$name] = $entry;
                }
            }
        }

        $vendorNames = Vendor::withTrashed()
            ->whereIn('erp_code', $pos->pluck('vendor_erp_code')->filter()->unique()->values())
            ->pluck('name', 'erp_code');

        $selections = $cs->selections()
            ->with(['vendor:id,name,erp_code', 'bid:id,currency'])
            ->get()
            ->groupBy('item_index');

        $rows = [];
        $summary = [
            'total' => count($prItems),
            'matched' => 0,
            'comparable' => 0,
            'increased' => 0,
            'decreased' => 0,
            'same' => 0,
        ];

        foreach ($prItems as $idx => $item) {
            $material = trim((string) ($item['material_code'] ?? ''));
            $name = $normalize($item['name'] ?? '');
            $previous = $byMaterial[$material] ?? ($byName[$name] ?? null);

            $itemSelections = $selections->get($idx, collect());
            $lowest = $itemSelections->sortBy(fn ($s) => (float) $s->unit_price)->first();
            $awarded = $itemSelections->where('selected', true)->sortBy(fn ($s) => (float) $s->unit_price);

            $current = $lowest ? [
                'unit_price' => (float) $lowest->unit_price,
                'currency' => $lowest->bid->currency ?? 'BDT',
                'vendor' => $lowest->vendor->name ?? null,
                'vendor_erp_code' => $lowest->vendor->erp_code ?? null,
            ] : null;

            $awardedOut = null;
            if ($awarded->isNotEmpty()) {
                $first = $awarded->first();
                $awardedOut = [
                    'unit_price' => (float) $first->unit_price,
                    'currency' => $first->bid->currency ?? 'BDT',
                    'vendor' => $first->vendor->name ?? null,
                    'vendor_erp_code' => $first->vendor->erp_code ?? null,
                    'count' => $awarded->count(),
                ];
            }

            $previousOut = null;
            $difference = null;
            $comparable = false;
            $reason = null;

            if ($previous) {
                $summary['matched']++;
                $previousOut = $previous + [
                    'vendor' => $vendorNames[$previous['vendor_erp_code']] ?? $previous['vendor_erp_code'],
                ];

                if ($current) {
                    $sameCurrency = strtoupper((string) $previous['currency']) === strtoupper((string) $current['currency']);
                    $previousUnit = $previous['unit'];
                    $currentUnit = $item['unit'] ?? null;
                    $sameUnit = $previousUnit === null || $currentUnit === null
                        || mb_strtolower((string) $previousUnit) === mb_strtolower((string) $currentUnit);

                    if ($sameCurrency && $sameUnit && $previous['unit_price'] > 0) {
                        $comparable = true;
                        $difference = round((($current['unit_price'] - $previous['unit_price']) / $previous['unit_price']) * 100, 2);
                        $summary['comparable']++;
                        if ($difference > 0.01) {
                            $summary['increased']++;
                        } elseif ($difference < -0.01) {
                            $summary['decreased']++;
                        } else {
                            $summary['same']++;
                        }
                    } else {
                        $reason = ! $sameCurrency ? 'Currency differs from the previous PO' : 'Unit differs from the previous PO';
                    }
                }
            }

            $rows[] = [
                'item_index' => $idx,
                'name' => $item['name'] ?? 'Item ' . ($idx + 1),
                'material_code' => $item['material_code'] ?? null,
                'qty' => $item['qty'] ?? null,
                'unit' => $item['unit'] ?? null,
                'previous' => $previousOut,
                'current_lowest' => $current,
                'awarded' => $awardedOut,
                'difference_percent' => $difference,
                'comparable' => $comparable,
                'not_comparable_reason' => $reason,
            ];
        }

        return response()->json(['items' => $rows, 'summary' => $summary]);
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
        $items = $cs->items()->with('vendor:id,name,erp_code,email', 'bid:id,currency,price_includes_tax,lead_time')->orderBy('rank')->get();
        $selections = $cs->selections()->with('vendor:id,name,erp_code', 'bid:id,currency,lead_time')->where('selected', true)->get();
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
