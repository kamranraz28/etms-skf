<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Mpn extends Model
{
    use HasFactory;

    protected $table = 'mpns';
    protected $fillable = [
        'mpn_material_number', 'internal_material_no', 'description',
        'material_type', 'material_type_desc',
        'material_group', 'material_group_desc',
        'base_uom', 'manufacturer_parts_no', 'source', 'synced_at',
    ];
    protected $casts = ['synced_at' => 'datetime'];

    public function material()
    {
        return $this->belongsTo(Material::class, 'internal_material_no', 'material_number');
    }
}
