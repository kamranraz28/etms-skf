<?php

namespace App\Http\Controllers;

use App\Models\Bid;
use App\Models\BidPriceNegotiation;
use App\Models\CsItem;
use App\Models\CsItemSelection;
use App\Models\Role;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\PriceOfferResponded;
use App\Notifications\SettledPriceOffered;
use App\Support\TenderAudit;
use Illuminate\Http\Request;

class NegotiationController extends Controller
{
    public function offer(Request $r, Tender $tender, Bid $bid)
    {
        if ($tender->status !== 'closed') {
            return back()->with('error', 'Close the tender before settling prices.');
        }
        if ($bid->tender_id !== $tender->id) {
            return back()->with('error', 'Bid does not belong to this tender.');
        }

        $data = $r->validate([
            'offers' => 'required|array|min:1',
            'offers.*.item_name' => 'required|string',
            'offers.*.item_index' => 'nullable|integer|min:0',
            'offers.*.offered_price' => 'required|numeric|min:0.01',
        ]);

        $created = 0;
        foreach ($data['offers'] as $offer) {
            $row = $bid->priceForItem($offer['item_name'], $offer['item_index'] ?? null);
            if (! $row) {
                return back()->with('error', "Item \"{$offer['item_name']}\" is not part of this bid.");
            }
            $itemIndex = $row['item_index'] ?? null;
            $old = (float) ($row['unit_price'] ?? 0);

            // Update an existing pending round instead of stacking duplicates.
            // Match on the stable item_index; fall back to name for legacy rows.
            $pending = BidPriceNegotiation::where('bid_id', $bid->id)
                ->where('status', 'pending')
                ->when(
                    $itemIndex !== null,
                    fn ($q) => $q->where('item_index', $itemIndex),
                    fn ($q) => $q->where('item_name', $offer['item_name'])
                )->first();

            if ($pending) {
                $pending->update([
                    'old_price' => $old,
                    'offered_price' => $offer['offered_price'],
                    'item_index' => $itemIndex,
                    'offered_by' => $r->user()->id,
                ]);
                $pending->refresh();
            } else {
                $pending = BidPriceNegotiation::create([
                    'bid_id' => $bid->id,
                    'tender_id' => $tender->id,
                    'vendor_id' => $bid->vendor_id,
                    'item_name' => $offer['item_name'],
                    'item_index' => $itemIndex,
                    'old_price' => $old,
                    'offered_price' => $offer['offered_price'],
                    'status' => 'pending',
                    'offered_by' => $r->user()->id,
                ]);
                $created++;
            }
            $vendorUser = $bid->vendor?->user;
            if ($vendorUser) {
                $vendorUser->notify(new SettledPriceOffered($pending));
            }
        }

        TenderAudit::log($tender, 'settlement_offer_sent', 'Settled price offer sent to ' . ($bid->vendor?->name ?? 'vendor') . ' for ' . count($data['offers']) . ' item(s)', $r, [
            'bid_id' => $bid->id,
            'vendor_id' => $bid->vendor_id,
            'offers' => $data['offers'],
        ]);

        return back()->with('success', "Settled price offer(s) sent to vendor. ($created new)");
    }

    public function accept(Request $r, BidPriceNegotiation $negotiation)
    {
        $this->authorizeVendorResponse($r, $negotiation);
        if ($negotiation->status !== 'pending') return back()->with('error', 'This offer has already been responded to.');

        $negotiation->update(['status' => 'accepted', 'responded_at' => now()]);
        $negotiation->bid->setPriceForItem($negotiation->item_name, (float) $negotiation->offered_price, $negotiation->item_index);
        $this->propagateToCs($negotiation->bid, $negotiation->item_name, $negotiation->item_index);

        $this->notifyStaff($negotiation);

        if ($negotiation->tender) {
            TenderAudit::log($negotiation->tender, 'settlement_response', 'Vendor ' . ($negotiation->bid->vendor?->name ?? '') . ' accepted the settled price for "' . $negotiation->item_name . '"', $r, [
                'negotiation_id' => $negotiation->id,
                'response' => 'accepted',
                'price' => (float) $negotiation->offered_price,
            ]);
        }

        return back()->with('success', 'Offer accepted. Your bid price has been updated.');
    }

    public function reject(Request $r, BidPriceNegotiation $negotiation)
    {
        $this->authorizeVendorResponse($r, $negotiation);
        if ($negotiation->status !== 'pending') return back()->with('error', 'This offer has already been responded to.');

        $negotiation->update([
            'status' => 'rejected',
            'vendor_comment' => $r->input('vendor_comment') ?: null,
            'responded_at' => now(),
        ]);

        $this->notifyStaff($negotiation);

        if ($negotiation->tender) {
            TenderAudit::log($negotiation->tender, 'settlement_response', 'Vendor ' . ($negotiation->bid->vendor?->name ?? '') . ' denied the settled price for "' . $negotiation->item_name . '"', $r, [
                'negotiation_id' => $negotiation->id,
                'response' => 'rejected',
                'price' => (float) $negotiation->offered_price,
            ]);
        }

        return back()->with('success', 'Offer denied. Your original bid price stays unchanged.');
    }

    public function counter(Request $r, BidPriceNegotiation $negotiation)
    {
        $this->authorizeVendorResponse($r, $negotiation);
        if ($negotiation->status !== 'pending') return back()->with('error', 'This offer has already been responded to.');

        $data = $r->validate([
            'counter_price' => 'required|numeric|min:0.01',
            'vendor_comment' => 'nullable|string',
        ]);

        $negotiation->update([
            'status' => 'counter',
            'counter_price' => $data['counter_price'],
            'vendor_comment' => $data['vendor_comment'] ?? null,
            'responded_at' => now(),
        ]);
        $negotiation->bid->setPriceForItem($negotiation->item_name, (float) $data['counter_price'], $negotiation->item_index);
        $this->propagateToCs($negotiation->bid, $negotiation->item_name, $negotiation->item_index);

        $this->notifyStaff($negotiation);

        if ($negotiation->tender) {
            TenderAudit::log($negotiation->tender, 'settlement_response', 'Vendor ' . ($negotiation->bid->vendor?->name ?? '') . ' sent a counter offer of ' . $data['counter_price'] . ' for "' . $negotiation->item_name . '"', $r, [
                'negotiation_id' => $negotiation->id,
                'response' => 'counter',
                'price' => (float) $data['counter_price'],
            ]);
        }

        return back()->with('success', 'Counter offer submitted. Your bid price has been updated.');
    }

    protected function authorizeVendorResponse(Request $r, BidPriceNegotiation $negotiation): void
    {
        $vendor = $negotiation->bid->vendor;
        if (! $vendor || $vendor->user_id !== $r->user()->id) {
            abort(403, 'You can only respond to offers on your own bids.');
        }
        if ($negotiation->tender && $negotiation->tender->status === 'awarded') {
            abort(422, 'Tender is already awarded.');
        }
    }

    protected function propagateToCs(Bid $bid, string $itemName, ?int $itemIndex = null): void
    {
        $tender = $bid->tender;
        if (! $tender) return;
        $cs = $tender->cs;
        if (! $cs) return;

        // Resolve the PR item position: prefer the stored index, fall back to name
        if ($itemIndex === null) {
            foreach ($tender->pr->items ?? [] as $idx => $prItem) {
                if (($prItem['name'] ?? null) === $itemName) { $itemIndex = $idx; break; }
            }
        }

        if ($itemIndex !== null) {
            CsItemSelection::where('cs_id', $cs->id)
                ->where('bid_id', $bid->id)
                ->where('item_index', $itemIndex)
                ->update(['unit_price' => $bid->priceForItem($itemName, $itemIndex)['unit_price'] ?? 0]);
        }

        $csItem = CsItem::where('cs_id', $cs->id)->where('bid_id', $bid->id)->first();
        if ($csItem) {
            $csItem->update(['total_price' => $bid->total_price]);
            // Re-rank all items for this CS
            $items = CsItem::where('cs_id', $cs->id)->orderBy('total_price')->get();
            foreach ($items as $i => $it) {
                $it->update(['rank' => $i + 1]);
            }
        }
    }

    protected function notifyStaff(BidPriceNegotiation $negotiation): void
    {
        $staffSlugs = Role::whereHas('permissions', fn ($q) => $q->where('slug', 'tenders.negotiate'))
            ->pluck('slug')->all();
        $staff = User::whereHas('roles', fn ($q) => $q->whereIn('role', $staffSlugs))
            ->get();
        foreach ($staff as $user) {
            $user->notify(new PriceOfferResponded($negotiation));
        }
    }
}
