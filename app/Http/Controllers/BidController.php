<?php
namespace App\Http\Controllers;

use App\Models\Bid;
use App\Models\Tender;
use App\Models\Vendor;
use App\Support\DeviceInfo;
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
            ->get(['id','tender_number','title','deadline','status']);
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
            'tender.pr', 'vendor', 'negotiations',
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
        return Inertia::render('MyBidDetail', ['bid' => $bid]);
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
            'notes' => 'nullable|string',
            'document' => 'nullable|file|mimes:pdf|max:10240',
        ]);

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

        $path = null;
        if ($r->hasFile('document')) {
            $path = $r->file('document')->store('bid-docs', 'public');
        }
        try {
            Bid::create([
                'tender_id' => $tender->id,
                'vendor_id' => $vendor->id,
                'submitted_by' => $r->user()->id,
                'total_price' => $tender->grandFor($base, $inclusive),
                'currency' => $data['currency'] ?? 'BDT',
                'price_includes_tax' => $inclusive,
                'item_prices' => $itemPrices,
                'notes' => $data['notes'] ?? null,
                'document_path' => $path,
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
        return redirect()->route('app.my-bids')->with('success', 'Bid submitted');
    }

    public function document(Bid $bid) {
        if ($bid->tender && $bid->tender->status === 'open') {
            abort(403, 'Bid documents are sealed until the tender is closed.');
        }
        abort_unless($bid->document_path && Storage::disk('public')->exists($bid->document_path), 404);
        return Storage::disk('public')->download($bid->document_path);
    }
}
