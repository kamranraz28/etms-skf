<?php
namespace App\Http\Controllers;

use App\Events\TenderCreated;
use App\Models\Pr;
use App\Models\PrItemAssignment;
use App\Models\Tender;
use App\Models\TenderAttachment;
use App\Models\TenderItemCategory;
use App\Models\TenderVendor;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\Bid;
use App\Services\CsGenerator;
use App\Support\AttachmentStream;
use App\Support\CsAudit;
use App\Support\TenderAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TenderController extends Controller {
    public function index() {
        $tenders = Tender::with('pr:id,pr_number,status,items')
            ->withCount(['bids as bid_count', 'vendors as vendor_count'])
            ->orderByDesc('created_at')->get();
        return Inertia::render('Tenders/Index', ['tenders' => $tenders]);
    }

    public function create(Request $r) {
        return Inertia::render('Tenders/New', [
            'prs' => Pr::with('assignments')->orderByDesc('created_at')->get(['id','pr_number','title','status','items','purchase_org']),
            'categories' => VendorCategory::orderBy('name')->get(['id','name']),
            'preselect_pr' => $r->query('pr'),
        ]);
    }

    public function store(Request $r) {
        $data = $r->validate([
            'tender_number' => 'required|string|unique:tenders,tender_number',
            'pr_id' => 'required|exists:prs,id',
            'purchase_type' => 'required|in:8006,9006',
            'incoterms' => 'nullable|required_if:purchase_type,9006|in:CPT,CFR,EXW,FOB,FCA',
            'shipment_schedule' => 'nullable|required_if:purchase_type,9006|date',
            'description' => 'nullable|string',
            'deadline' => 'required|date',
            'vat_mode' => 'nullable|required_if:purchase_type,8006|in:inclusive,exclusive',
            'vat_percent' => 'nullable|numeric|min:0|max:100',
            'tax_percent' => 'nullable|numeric|min:0|max:100',
            'item_categories' => 'required|array',
            'item_categories.*.item_index' => 'required|integer|min:0',
            'item_categories.*.category_ids' => 'required|array|min:1',
            'item_categories.*.category_ids.*' => 'exists:vendor_categories,id',
        ]);

        $pr = Pr::with('assignments')->findOrFail($data['pr_id']);
        $items = $pr->items ?? [];

        // Validate selected items are pending
        $selectedIndices = collect($data['item_categories'])->pluck('item_index')->unique()->values()->all();
        foreach ($selectedIndices as $idx) {
            $existing = $pr->assignments->firstWhere('item_index', $idx);
            if ($existing && $existing->status !== 'pending') {
                return back()->with('error', "Item #" . ($idx + 1) . " already has an active assignment.");
            }
        }

        // Collect all vendor IDs from per-item category selections
        $catIds = collect($data['item_categories'])->pluck('category_ids')->flatten()->unique()->values()->all();
        $vendorIds = Vendor::where('status', 'active')
            ->whereHas('categories', fn($q) => $q->whereIn('vendor_categories.id', $catIds))
            ->pluck('id')->unique()->values()->all();

        if (empty($vendorIds)) {
            return back()->with('error', 'Please select vendor categories for at least one item');
        }

        $isLocal = $data['purchase_type'] === '8006';

        $tender = Tender::create([
            'tender_number' => $data['tender_number'],
            'pr_id' => $data['pr_id'],
            'purchase_type' => $data['purchase_type'],
            // Local Purchase carries VAT details; Import Purchase carries Incoterms + Shipment Schedule.
            'incoterms' => $isLocal ? null : ($data['incoterms'] ?? null),
            'shipment_schedule' => $isLocal ? null : ($data['shipment_schedule'] ?? null),
            // Tender title always comes from the selected requisition.
            'title' => $pr->title,
            'description' => $data['description'] ?? null,
            'deadline' => $data['deadline'],
            'vat_percent' => $isLocal && ($data['vat_mode'] ?? null) === 'exclusive' ? ($data['vat_percent'] ?? 0) : 0,
            'tax_percent' => $isLocal ? ($data['tax_percent'] ?? 0) : 0,
            'vat_inclusive' => $isLocal && ($data['vat_mode'] ?? null) === 'inclusive',
            'status' => 'open',
            'created_by' => $r->user()->id,
        ]);

        // Save per-item category assignments
        foreach ($data['item_categories'] as $ic) {
            foreach ($ic['category_ids'] as $catId) {
                TenderItemCategory::create([
                    'tender_id' => $tender->id,
                    'item_index' => $ic['item_index'],
                    'vendor_category_id' => $catId,
                ]);
            }
        }

        // Invite all vendors from all selected categories
        foreach ($vendorIds as $vid) {
            TenderVendor::create(['tender_id' => $tender->id, 'vendor_id' => $vid]);
        }

        // Create PrItemAssignment for each selected item
        foreach ($selectedIndices as $idx) {
            PrItemAssignment::updateOrCreate(
                ['pr_id' => $pr->id, 'item_index' => $idx],
                ['status' => 'in_tender', 'tender_id' => $tender->id, 'cs_id' => null]
            );
        }

        // Update PR status based on how many items are now fully assigned
        $totalItems = count($items);
        $assignedCount = PrItemAssignment::where('pr_id', $pr->id)
            ->whereIn('status', ['in_tender', 'cs_assigned'])->count();
        $pr->update(['status' => $assignedCount >= $totalItems ? 'tendered' : 'tendered']);

        TenderCreated::dispatch($tender);
        TenderAudit::log($tender, 'created', 'Tender opened for bidding', $r, [
            'pr_id' => $pr->id,
            'deadline' => $tender->deadline?->toIso8601String(),
            'vendors' => count($vendorIds),
        ]);
        return redirect()->route('app.tenders.show', $tender)->with('success', 'Tender created');
    }

    public function show(Tender $tender) {
        $tender->load('pr', 'itemCategories.vendorCategory');
        $vendors = $tender->vendors()->select(['vendors.id','name','email','erp_code','status'])->with('categories:id,name')->get();
        $bids = Bid::with('vendor:id,name,erp_code', 'negotiations', 'submittedBy:id,full_name,email', 'attachments')
            ->where('tender_id', $tender->id)
            ->orderBy('total_price')->get();
        if ($tender->status === 'open') {
            // Sealed-bid: staff see who bid and when, but no prices, no
            // negotiation history, and no bid documents until the tender closes.
            $bids->each(function ($bid) {
                $bid->total_price = null;
                $bid->item_prices = collect($bid->item_prices ?? [])->map(fn ($it) => [
                    'name' => $it['name'] ?? null,
                    'qty' => $it['qty'] ?? null,
                    'unit' => $it['unit'] ?? null,
                ])->all();
                $bid->setRelation('negotiations', collect());
                $bid->setRelation('attachments', collect());
                $bid->document_path = null;
            });
        }
        $cs = $tender->cs;
        $categories = VendorCategory::with('vendors:id,name,email,erp_code,status')
            ->orderBy('name')->get();
        $auditLogs = $tender->auditLogs()->with('actor:id,full_name')->orderBy('created_at')->get();
        $attachments = $tender->attachments()->with('uploader:id,full_name')->orderByDesc('created_at')->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->original_name,
                'mime_type' => $a->mime_type,
                'file_size' => $a->file_size,
                'uploaded_by' => $a->uploader?->full_name,
                'created_at' => $a->created_at?->toIso8601String(),
                'url' => route('app.tenders.attachments.show', ['tender' => $tender->id, 'attachment' => $a->id]),
                'download_url' => route('app.tenders.attachments.show', ['tender' => $tender->id, 'attachment' => $a->id, 'download' => 1]),
            ])->values();
        return Inertia::render('Tenders/Show', compact('tender', 'vendors', 'bids', 'cs', 'categories', 'auditLogs', 'attachments'));
    }

    public function inviteVendors(Request $r, Tender $tender) {
        if ($tender->status !== 'open')
            return back()->with('error', 'Can only invite vendors to open tenders.');

        $data = $r->validate([
            'item_categories' => 'required|array',
            'item_categories.*.item_index' => 'required|integer|min:0',
            'item_categories.*.category_ids' => 'required|array|min:1',
            'item_categories.*.category_ids.*' => 'exists:vendor_categories,id',
        ]);

        // Replace existing item-category assignments
        $tender->itemCategories()->delete();
        foreach ($data['item_categories'] as $ic) {
            foreach ($ic['category_ids'] as $catId) {
                TenderItemCategory::create([
                    'tender_id' => $tender->id,
                    'item_index' => $ic['item_index'],
                    'vendor_category_id' => $catId,
                ]);
            }
        }

        // Find active vendors matching selected categories and add them
        $catIds = collect($data['item_categories'])->pluck('category_ids')->flatten()->unique()->values()->all();
        $vendorIds = Vendor::where('status', 'active')
            ->whereHas('categories', fn($q) => $q->whereIn('vendor_categories.id', $catIds))
            ->pluck('id')->unique()->values()->all();

        $added = 0;
        foreach ($vendorIds as $vid) {
            if (TenderVendor::firstOrCreate(['tender_id' => $tender->id, 'vendor_id' => $vid])->wasRecentlyCreated) {
                $added++;
            }
        }

        TenderAudit::log($tender, 'vendors_invited', "$added vendor(s) invited", $r, [
            'added' => $added,
            'categories' => $catIds,
        ]);

        return back()->with('success', "$added vendor(s) invited.");
    }

    public function updateDeadline(Request $r, Tender $tender) {
        if ($tender->status !== 'open')
            return back()->with('error', 'Can only update deadline for open tenders.');

        $data = $r->validate(['deadline' => 'required|date|after:now']);
        $old = $tender->deadline?->toDateTimeString();
        $tender->update(['deadline' => $data['deadline']]);
        TenderAudit::log($tender, 'deadline_updated', 'Deadline changed from ' . ($old ?? '—') . ' to ' . ($tender->fresh()->deadline?->toDateTimeString() ?? $data['deadline']), $r, [
            'old' => $old,
            'new' => $data['deadline'],
        ]);
        return back()->with('success', 'Deadline updated');
    }

    public function close(Request $r, Tender $tender) {
        $tender->update(['status' => 'closed']);
        TenderAudit::log($tender, 'closed', 'Tender closed — sealed bids opened', $r);
        return back()->with('success', 'Tender closed');
    }

    public function storeAttachment(Request $r, Tender $tender) {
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

        TenderAudit::log($tender, 'attachment_added', "$created tender attachment(s) uploaded", $r, [
            'count' => $created,
            'files' => collect($data['files'])->map(fn ($f) => $f->getClientOriginalName())->all(),
        ]);

        return back()->with('success', "$created attachment(s) uploaded.");
    }

    public function destroyAttachment(Request $r, Tender $tender, TenderAttachment $attachment) {
        abort_unless($attachment->tender_id === $tender->id, 404);
        $name = $attachment->original_name;
        Storage::disk('public')->delete($attachment->stored_path);
        $attachment->delete();
        TenderAudit::log($tender, 'attachment_removed', "Tender attachment removed: $name", $r, ['name' => $name]);
        return back()->with('success', 'Attachment removed.');
    }

    public function attachment(Request $r, Tender $tender, TenderAttachment $attachment) {
        abort_unless($attachment->tender_id === $tender->id, 404);
        return AttachmentStream::response($r, $attachment->stored_path, $attachment->original_name);
    }

    public function generateCs(Request $r, Tender $tender, CsGenerator $gen) {
        if ($tender->status === 'open') {
            return back()->with('error', 'Close the tender before generating the CS.');
        }
        if ($tender->cs) {
            return redirect()->route('app.cs.show', $tender->cs)
                ->with('error', 'A comparative statement already exists for this tender.');
        }
        $cs = $gen->generate($tender, $r->user()->id);
        CsAudit::log($cs, 'generated', 'Comparative statement generated from tender ' . $tender->tender_number, $r, ['tender_id' => $tender->id]);
        TenderAudit::log($tender, 'cs_generated', 'Draft comparative statement CS-' . $cs->id . ' generated', $r, ['cs_id' => $cs->id]);
        return redirect()->route('app.cs.show', $cs)->with('success', 'CS generated');
    }
}
