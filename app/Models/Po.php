<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Po extends Model
{
    protected $table = 'pos';
    protected $fillable = [
        'po_number', 'vendor_erp_code', 'items', 'po_date', 'status',
        'document_type', 'document_date', 'purchase_org', 'purchase_group',
        'purchase_group_desc', 'company_code', 'currency', 'source', 'synced_at',
    ];
    protected $casts = [
        'items' => 'array',
        'po_date' => 'date',
        'document_date' => 'date',
        'synced_at' => 'datetime',
    ];
}
