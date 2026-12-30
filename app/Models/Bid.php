<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Bid extends Model
{
    use HasFactory;

    protected $table = 'bids';
    protected $fillable = ['tender_id', 'vendor_id', 'submitted_by', 'total_price', 'currency', 'lead_time', 'price_includes_tax', 'item_prices', 'notes', 'document_path', 'submitted_at', 'device_ip', 'device_name'];
    protected $casts = ['item_prices' => 'array', 'submitted_at' => 'datetime', 'total_price' => 'decimal:2', 'lead_time' => 'integer', 'price_includes_tax' => 'boolean'];

    public function tender() { return $this->belongsTo(Tender::class); }
    public function vendor() { return $this->belongsTo(Vendor::class)->withTrashed(); }
    public function submittedBy() { return $this->belongsTo(User::class, 'submitted_by'); }
    public function csItems() { return $this->hasMany(CsItem::class); }
    public function attachments() { return $this->hasMany(BidAttachment::class); }
    public function negotiations() { return $this->hasMany(BidPriceNegotiation::class)->orderBy('created_at'); }
    public function pendingNegotiations() { return $this->hasMany(BidPriceNegotiation::class)->where('status', 'pending'); }

    public function itemPrices(): array
    {
        return $this->item_prices ?? [];
    }

    public function priceForItem(string $itemName, ?int $itemIndex = null): ?array
    {
        $prices = $this->item_prices ?? [];
        // Prefer the stable PR item index; fall back to name for legacy rows
        if ($itemIndex !== null) {
            foreach ($prices as $row) {
                if ((int) ($row['item_index'] ?? -1) === $itemIndex) return $row;
            }
        }
        foreach ($prices as $row) {
            if (($row['name'] ?? null) === $itemName) return $row;
        }
        return null;
    }

    public function setPriceForItem(string $itemName, float $unitPrice, ?int $itemIndex = null): void
    {
        $prices = $this->item_prices ?? [];
        $target = null;
        if ($itemIndex !== null) {
            foreach ($prices as $i => $row) {
                if ((int) ($row['item_index'] ?? -1) === $itemIndex) { $target = $i; break; }
            }
        }
        if ($target === null) {
            foreach ($prices as $i => $row) {
                if (($row['name'] ?? null) === $itemName) { $target = $i; break; }
            }
        }
        if ($target === null) return;

        $prices[$target]['unit_price'] = $unitPrice;
        $this->item_prices = $prices;
        $base = 0;
        foreach ($prices as $row) $base += (float) $row['unit_price'] * (float) $row['qty'];
        $tender = $this->tender ?? $this->tender()->first();
        $this->total_price = $tender
            ? $tender->grandFor($base, (bool) $this->price_includes_tax)
            : round($base, 2);
        $this->save();
    }

}
