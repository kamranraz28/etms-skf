<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Tender extends Model
{
    use HasFactory;

    protected $table = 'tenders';
    protected $fillable = ['tender_number', 'pr_id', 'purchase_type', 'incoterms', 'shipment_schedule', 'title', 'description', 'deadline', 'status', 'created_by', 'vat_percent', 'tax_percent', 'vat_inclusive'];
    protected $casts = ['deadline' => 'datetime', 'shipment_schedule' => 'date', 'vat_percent' => 'decimal:2', 'tax_percent' => 'decimal:2', 'vat_inclusive' => 'boolean'];

    public function pr() { return $this->belongsTo(Pr::class); }
    public function vendors() { return $this->belongsToMany(Vendor::class, 'tender_vendors')->withTrashed(); }
    public function bids() { return $this->hasMany(Bid::class); }
    public function cs() { return $this->hasOne(Cs::class); }
    public function itemCategories() { return $this->hasMany(TenderItemCategory::class); }
    public function auditLogs() { return $this->hasMany(TenderAuditLog::class); }
    public function attachments() { return $this->hasMany(TenderAttachment::class); }

    public function itemCategoryIds(): array
    {
        $map = [];
        foreach ($this->itemCategories as $ic) {
            $map[$ic->item_index][] = $ic->vendor_category_id;
        }
        return $map;
    }

    /**
     * Grand total for a base (pre-tax) amount under this tender's rates.
     * Inclusive bids already contain VAT/TAX, so the base is the grand total.
     */
    public function grandFor(float $base, bool $inclusive): float
    {
        if ($inclusive) return round($base, 2);
        $rate = 1 + ((float) $this->vat_percent) / 100 + ((float) $this->tax_percent) / 100;
        return round($base * $rate, 2);
    }

    /** VAT + TAX amounts embedded in (exclusive) or included with (inclusive) a base amount. */
    public function taxBreakdown(float $base): array
    {
        $vat = round($base * ((float) $this->vat_percent) / 100, 2);
        $tax = round($base * ((float) $this->tax_percent) / 100, 2);
        return ['vat' => $vat, 'tax' => $tax];
    }

}
