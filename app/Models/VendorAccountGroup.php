<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorAccountGroup extends Model
{
    use HasFactory;

    protected $table = 'vendor_account_groups';

    protected $fillable = [
        'code', 'description', 'purchase_organization',
        'supplier_schema_group', 'recon_account', 'payment_terms',
    ];
}
