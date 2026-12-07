<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vendor extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'vendors';
    protected $fillable = [
        'user_id', 'name', 'email', 'phone', 'erp_code', 'status', 'notes',
        'bin', 'trade_license_no', 'tin_no', 'proprietor_name', 'nid',
        'country', 'city', 'post_code', 'region', 'street', 'search_term',
        'language', 'account_group', 'company_code', 'purchase_org', 'currency',
        'payment_terms', 'vendor_role', 'erp_meta', 'source', 'synced_at',
    ];
    protected $casts = ['erp_meta' => 'array', 'synced_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
    public function bids() { return $this->hasMany(Bid::class); }
    public function categories() { return $this->belongsToMany(VendorCategory::class, 'category_vendor'); }
    public function claims() { return $this->hasMany(Claim::class); }
    public function tenders() { return $this->belongsToMany(Tender::class, 'tender_vendors'); }
    public function requests() { return $this->hasMany(VendorRequest::class); }
    public function pendingRequest() { return $this->hasOne(VendorRequest::class)->where('status', 'pending_approval'); }

}
