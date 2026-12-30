<?php
namespace App\Http\Controllers;

use App\Models\Bid;
use App\Models\BidAttachment;
use App\Models\Tender;
use App\Models\Vendor;
use App\Support\AttachmentStream;
use App\Support\DeviceInfo;
use App\Support\TenderAudit;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BidController extends Controller {
    public function myTenders(Request $r) {
        $vendor = Vendor::where('user_id', $r->user()->id)->first();
        if (! $vendor) return Inertia::render('MyTenders', ['rows' => [], 'vendor' => null]);
        $tenders = Tender::whereIn('id', \App\Models\TenderVendor::where('vendor_id', $vendor->id)->pluck('tender_id'))
            ->get(['id','tender_number','title','deadline','status','purchase_type','incoterms','shipment_schedule','vat_percent','tax_percent','vat_inclusive']);
        $bidTenderIds = Bid::where('vendor_id', $vendor->id)
            ->whereIn('tender_id', $tenders->pluck('id'))->pluck('tender_id')->all();
        $rows = $tenders->map(fn($t) => array_merge($t->toArray(), [
            'hasBid' => in_array($t->id, $bidTenderIds, true),
            'vendorStatus' => $vendor->status,
        ]))
            // Open tenders first, then everything else; earliest deadline first within each group
            ->sortBy(fn($t) => [($t['status'] ?? null) === 'open' ? 0 : 1, $t['deadline'] ?? ''])
            ->values();
        return Inertia::render('MyTenders', ['rows' => $rows]);
    }

    public function myBids(Request $r) {
        $vendor = Vendor::where('user_id', $r->user()->id)->first();
        if (! $vendor) return Inertia::render('MyBids', ['bids' => []]);
        $bids = Bid::with([
            'tender:id,tender_number,title,status,deadline',
            'csItems.cs:id,status',
            'negotiations',
        ])->where('vendor_id', $vendor->id)
            ->orderByDesc('submitted_at')->get();
        return Inertia::render('MyBids', ['bids' => $bids]);
    }

    public function myBidShow(Request $r, Bid $bid) {
        $vendor = Vendor::where('user_id', $r->user()->id)->firstOrFail();
        if ($bid->vendor_id !== $vendor->id) {
            abort(403, 'You can only view your own bids.');
        }
        $bid->load([
            'tender.pr', 'vendor', 'negotiations', 'attachments',
            'csItems.cs:id,status',
        ]);
        // Budget stays in-house: never expose per-item estimates to vendors
        if ($bid->tender->pr) {
            $bid->tender->pr->items = collect($bid->tender->pr->items ?? [])->map(fn ($it) => [
                'name' => $it['name'] ?? null,
                'qty' => $it['qty'] ?? null,
                'unit' => $it['unit'] ?? null,
            ])->all();
        }
        $attachments = $bid->attachments->map(fn ($a) => [
            'id' => $a->id,
            'name' => $a->original_name,
            'mime_type' => $a->mime_type,
            'file_size' => $a->file_size,
            'created_at' => $a->created_at?->toIso8601String(),
            'url' => route('app.my-bids.attachments', ['bid' => $bid->id, 'attachment' => $a->id]),
            'download_url' => route('app.my-bids.attachments', ['bid' => $bid->id, 'attachment' => $a->id, 'download' => 1]),
        ])->values();
        return Inertia::render('MyBidDetail', ['bid' => $bid, 'attachments' => $attachments]);
    }

    public function create(Request $r, Tender $tender) {
        $vendor = Vendor::with('categories:id,name')->where('user_id', $r->user()->id)->first();
        // One bid per vendor per tender: don't offer the form again if a bid exists
        if ($vendor) {
            $existing = Bid::where('tender_id', $tender->id)->where('vendor_id', $vendor->id)->first();
            if ($existing) {
                return redirect()->route('app.my-bids.show', $existing->id)
                    ->with('error', 'You have already submitted a bid for this tender.');
            }
        }
        $tender->load('pr', 'itemCategories.vendorCategory');
        // Budget stays in-house: never expose per-item estimates to vendors
        if ($tender->pr) {
            $tender->pr->items = collect($tender->pr->items ?? [])->map(fn ($it) => [
                'name' => $it['name'] ?? null,
                'qty' => $it['qty'] ?? null,
                'unit' => $it['unit'] ?? null,
            ])->all();
        }
        return Inertia::render('SubmitBid', compact('tender', 'vendor'));
    }

    public function store(Request $r, Tender $tender) {
        $vendor = Vendor::where('user_id', $r->user()->id)->firstOrFail();
        if ($vendor->status !== 'active') return back()->with('error', 'Your profile is not active.');
        if ($tender->deadline->isPast()) return back()->with('error', 'Deadline has passed.');

        // One bid per vendor per tender — refuse a repeat submit instead of hitting the unique index
        if (Bid::where('tender_id', $tender->id)->where('vendor_id', $vendor->id)->exists()) {
            throw ValidationException::withMessages([
                'item_prices' => 'You have already submitted a bid for this tender.',
            ]);
        }

        $data = $r->validate([
            'item_prices' => 'required|array|min:1',
            'item_prices.*.name' => 'required|string',
            'item_prices.*.item_index' => 'nullable|integer|min:0',
            'item_prices.*.qty' => 'required|numeric',
            'item_prices.*.unit' => 'required|string',
            'item_prices.*.unit_price' => 'required|numeric|min:0',
            'item_prices.*.remarks' => 'nullable|string',
            'currency' => 'nullable|string|in:BDT,USD,EUR,GBP,INR',
            'lead_time' => 'required|integer|min:1',
            'notes' => 'nullable|string',
            'document' => 'nullable|file|mimes:pdf|max:10240',
            'documents' => 'nullable|array|max:10',
            'documents.*' => 'file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx|max:10240',
        ]);

        $uploadFiles = [];
        if ($r->hasFile('document')) {
            $uploadFiles[] = $r->file('document');
        }
        foreach ((array) $r->file('documents', []) as $file) {
            if ($file) {
                $uploadFiles[] = $file;
            }
        }
        if (collect($uploadFiles)->sum(fn ($f) => $f->getSize()) > 40 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'documents' => 'The total upload size must be 40 MB or less.',
            ]);
        }

        // Resolve each quoted row to a stable PR item index (name fallback for older clients)
        $tender->load('itemCategories');
        $vendorCatIds = $vendor->categories->pluck('id')->all();
        $prItems = $tender->pr->items ?? [];
        $itemCatMap = [];
        foreach ($tender->itemCategories as $ic) {
            $itemCatMap[$ic->item_index][] = $ic->vendor_category_id;
        }
        $indicesByName = [];
        foreach ($prItems as $idx => $prItem) {
            $indicesByName[$prItem['name'] ?? ''][] = $idx;
        }

        $itemPrices = [];
        $usedByName = [];
        foreach ($data['item_prices'] as $row) {
            $prIdx = $row['item_index'] ?? null;
            if ($prIdx === null || ! array_key_exists($prIdx, $prItems)) {
                // Legacy client without item_index: hand out PR positions in order,
                // so two rows with the same name still get distinct indices.
                $name = $row['name'] ?? '';
                $candidates = $indicesByName[$name] ?? [];
                $k = $usedByName[$name] ?? 0;
                $prIdx = $candidates[$k] ?? ($candidates[0] ?? null);
                if ($prIdx !== null) $usedByName[$name] = $k + 1;
            }
            if ($prIdx !== null) {
                $allowed = $itemCatMap[$prIdx] ?? null;
                // If there's no restriction on this item, any vendor can bid
                if ($allowed !== null && empty(array_intersect($vendorCatIds, $allowed))) {
                    return back()->with('error', "You are not invited to bid on item: {$row['name']}");
                }
            }
            $itemPrices[] = [
                'item_index' => $prIdx,
                'name' => $row['name'],
                'qty' => $row['qty'],
                'unit' => $row['unit'],
                'unit_price' => $row['unit_price'],
                'remarks' => $row['remarks'] ?? null,
            ];
        }

        $base = 0;
        foreach ($itemPrices as $row) $base += (float) $row['unit_price'] * (float) $row['qty'];
        if ($base <= 0) return back()->with('error', 'Enter prices for the items.');
        // VAT mode is tender-wise: every bid follows the tender's selection
        $inclusive = (bool) $tender->vat_inclusive;

        try {
            $bid = Bid::create([
                'tender_id' => $tender->id,
                'vendor_id' => $vendor->id,
                'submitted_by' => $r->user()->id,
                'total_price' => $tender->grandFor($base, $inclusive),
                'currency' => $data['currency'] ?? 'BDT',
                'lead_time' => (int) $data['lead_time'],
                'price_includes_tax' => $inclusive,
                'item_prices' => $itemPrices,
                'notes' => $data['notes'] ?? null,
                'document_path' => null,
                'submitted_at' => now(),
                ...DeviceInfo::capture($r),
            ]);
        } catch (QueryException $e) {
            // Race: two submits in flight — the unique(tender_id, vendor_id) index rejects the loser.
            if ((string) $e->getCode() === '23000') {
                throw ValidationException::withMessages([
                    'item_prices' => 'You have already submitted a bid for this tender.',
                ]);
            }
            throw $e;
        }

        $uploads = $uploadFiles;
        $storedFiles = [];
        $firstStored = null;
        foreach ($uploads as $file) {
            $stored = $file->store('bid-docs', 'public');
            if ($firstStored === null) {
                $firstStored = $stored;
            }
            $bid->attachments()->create([
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $stored,
                'mime_type' => $file->getMimeType(),
                'file_size' => $file->getSize(),
            ]);
            $storedFiles[] = $file->getClientOriginalName();
        }
        // Keep the legacy single-document pointer working for older consumers.
        if ($firstStored !== null) {
            $bid->update(['document_path' => $firstStored]);
        }

        TenderAudit::log($tender, 'bid_submitted', 'Bid submitted by ' . $vendor->name . ' (' . count($itemPrices) . ' item(s))', $r, [
            'bid_id' => $bid->id,
            'vendor_id' => $vendor->id,
            'vendor' => $vendor->name,
            'items' => count($itemPrices),
            'lead_time' => (int) $data['lead_time'],
            'document' => (bool) $firstStored,
            'attachments' => count($storedFiles),
        ]);
        return redirect()->route('app.my-bids')->with('success', 'Bid submitted');
    }

    public function document(Bid $bid) {
        if ($bid->tender && $bid->tender->status === 'open') {
            abort(403, 'Bid documents are sealed until the tender is closed.');
        }
        abort_unless($bid->document_path && Storage::disk('public')->exists($bid->document_path), 404);
        return Storage::disk('public')->download($bid->document_path);
    }

    /** Vendor downloads one of their own bid attachments. */
    public function attachment(Request $r, Bid $bid, BidAttachment $attachment) {
        $vendor = Vendor::where('user_id', $r->user()->id)->firstOrFail();
        abort_unless($bid->vendor_id === $vendor->id, 403);
        abort_unless($attachment->bid_id === $bid->id, 404);
        return AttachmentStream::response($r, $attachment->stored_path, $attachment->original_name);
    }

    /** Staff preview/download of a bid attachment after the tender is closed. */
    public function staffAttachment(Request $r, Bid $bid, BidAttachment $attachment) {
        abort_if($bid->tender && $bid->tender->status === 'open', 403, 'Bid attachments are sealed until the tender is closed.');
        abort_unless($attachment->bid_id === $bid->id, 404);
        return AttachmentStream::response($r, $attachment->stored_path, $attachment->original_name);
    }
}
