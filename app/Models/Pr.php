<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Pr extends Model
{
    use HasFactory;

    protected $table = 'prs';
    protected $fillable = [
        'pr_number', 'title', 'department', 'items', 'status', 'created_by',
        'document_type', 'document_date', 'purchase_org', 'purchase_group',
        'purchase_group_desc', 'currency', 'source', 'synced_at',
    ];
    protected $appends = ['derived_status'];
    protected $casts = ['items' => 'array', 'document_date' => 'date', 'synced_at' => 'datetime'];

    public function tenders() { return $this->hasMany(Tender::class); }
    public function assignments() { return $this->hasMany(PrItemAssignment::class); }

    public function getDerivedStatusAttribute(): string
    {
        $items = $this->items ?? [];
        if (empty($items)) return $this->status ?? 'new';
        $assignments = $this->relationLoaded('assignments') ? $this->assignments : $this->assignments()->get();
        $assigned = $assignments->whereIn('status', ['in_tender', 'cs_assigned'])->count();
        if ($assigned === 0) return $this->status ?? 'new';
        if ($assigned < count($items)) return 'partial';
        return 'tendered';
    }
}
