<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseGroup extends Model
{
    protected $table = 'purchase_groups';
    protected $fillable = ['code', 'description'];
}
