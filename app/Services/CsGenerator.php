<?php
namespace App\Services;

use App\Models\Bid;
use App\Models\Cs;
use App\Models\CsItem;
use App\Models\CsItemSelection;
use App\Models\Tender;
use Illuminate\Support\Facades\DB;

class CsGenerator
{
    public function generate(Tender $tender, ?int $userId = null): Cs
    {
        return DB::transaction(function () use ($tender, $userId) {
            $cs = Cs::create(['tender_id' => $tender->id, 'status' => 'draft', 'created_by' => $userId]);

            $bids = Bid::where('tender_id', $tender->id)
                ->orderBy('total_price')->get();

            foreach ($bids as $i => $bid) {
                CsItem::create([
                    'cs_id' => $cs->id, 'bid_id' => $bid->id, 'vendor_id' => $bid->vendor_id,
                    'total_price' => $bid->total_price, 'rank' => $i + 1, 'selected' => false,
                ]);
            }

            // Per-item selection matrix
            $prItems = $tender->pr->items ?? [];
            foreach ($prItems as $idx => $prItem) {
                foreach ($bids as $bid) {
                    // Prefer the stable PR item index; fall back to name for legacy bids
                    $rows = collect($bid->item_prices ?? []);
                    $row = $rows->firstWhere('item_index', $idx)
                        ?? $rows->firstWhere('name', $prItem['name']);
                    $unit = $row['unit_price'] ?? null;
                    if ($unit === null) continue;
                    CsItemSelection::create([
                        'cs_id' => $cs->id, 'item_index' => $idx, 'vendor_id' => $bid->vendor_id,
                        'bid_id' => $bid->id, 'unit_price' => $unit,
                        'qty' => 0, 'selected' => false,
                    ]);
                }
            }
            return $cs;
        });
    }
}
