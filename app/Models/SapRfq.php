<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SapRfq extends Model
{
    use HasFactory;

    protected $table = 'sap_rfqs';
    protected $fillable = [
        'cs_id', 'vendor_id', 'etender_reference', 'sap_rfq_number',
        'status', 'last_action', 'last_http_status', 'last_error', 'last_synced_at',
    ];
    protected $casts = [
        'last_http_status' => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function cs() { return $this->belongsTo(Cs::class); }
    public function vendor() { return $this->belongsTo(Vendor::class); }
}
