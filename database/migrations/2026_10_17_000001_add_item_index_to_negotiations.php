<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item identity is by name today, but a PR can legitimately contain two
 * items with the same name (e.g. "Laptop" listed twice). Names therefore
 * cannot identify a line item. This migration introduces a stable
 * `item_index` (the PR item position) on bids (inside the item_prices JSON)
 * and on bid_price_negotiations, so settle-price offers target one exact row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bid_price_negotiations', function (Blueprint $t) {
            $t->unsignedInteger('item_index')->nullable()->after('item_name');
        });

        // 1. Backfill bids.item_prices with the PR item index of each row
        DB::table('bids')->orderBy('id')->chunk(100, function ($bids) {
            foreach ($bids as $bid) {
                $prices = json_decode($bid->item_prices ?? '[]', true);
                if (! is_array($prices) || ! $prices) {
                    continue;
                }

                $prItems = [];
                $prId = DB::table('tenders')->where('id', $bid->tender_id)->value('pr_id');
                if ($prId) {
                    $prItems = json_decode(DB::table('prs')->where('id', $prId)->value('items') ?? '[]', true) ?: [];
                }
                $indicesByName = [];
                foreach ($prItems as $idx => $item) {
                    $indicesByName[$item['name'] ?? ''][] = $idx;
                }

                $used = [];
                $changed = false;
                foreach ($prices as &$row) {
                    if (isset($row['item_index']) && $row['item_index'] !== null) {
                        continue;
                    }
                    $name = $row['name'] ?? '';
                    $candidates = $indicesByName[$name] ?? [];
                    $k = $used[$name] ?? 0;
                    // Duplicate names: hand out the PR positions in order
                    $assigned = $candidates[$k] ?? ($candidates[0] ?? null);
                    if ($assigned !== null) {
                        $row['item_index'] = $assigned;
                        $used[$name] = $k + 1;
                        $changed = true;
                    }
                }
                unset($row);

                if ($changed) {
                    DB::table('bids')->where('id', $bid->id)->update(['item_prices' => json_encode($prices)]);
                }
            }
        });

        // 2. Backfill negotiations from the now-indexed bid rows (best effort for legacy rows)
        DB::table('bid_price_negotiations')->whereNull('item_index')->orderBy('id')->chunk(100, function ($negs) {
            foreach ($negs as $neg) {
                $prices = json_decode(DB::table('bids')->where('id', $neg->bid_id)->value('item_prices') ?? '[]', true) ?: [];
                foreach ($prices as $row) {
                    if (($row['name'] ?? null) === $neg->item_name && isset($row['item_index']) && $row['item_index'] !== null) {
                        DB::table('bid_price_negotiations')->where('id', $neg->id)->update(['item_index' => $row['item_index']]);
                        break;
                    }
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('bid_price_negotiations', function (Blueprint $t) {
            $t->dropColumn('item_index');
        });
    }
};
