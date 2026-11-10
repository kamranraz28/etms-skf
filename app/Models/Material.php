<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Material extends Model
{
    use HasFactory;

    protected $table = 'materials';
    protected $fillable = [
        'material_number', 'language_key', 'description',
        'industry_sector', 'material_type', 'material_type_desc',
        'material_group', 'material_group_desc',
        'external_material_group', 'external_material_group_desc',
        'base_uom', 'old_material_number',
        'division_id', 'division_desc', 'product_hierarchy',
        'item_category_group', 'item_category_group_desc',
        'gross_weight', 'net_weight', 'weight_unit',
        'volume', 'volume_unit', 'size_dimensions', 'dimension_unit',
        'packaging_material_type', 'plants', 'source', 'synced_at',
    ];
    protected $casts = ['plants' => 'array', 'synced_at' => 'datetime'];
}
