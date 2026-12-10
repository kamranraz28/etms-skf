<?php

namespace App\Services\Sap;

class MpnMapper
{
    private const FIELDS = [
        'internal_material_no' => ['InternalMaterialNo', 'BMATN'],
        'description' => ['MaterialDescription', 'MAKTX'],
        'material_type' => ['MaterialType', 'MTART'],
        'material_type_desc' => ['MaterialTypeDescription', 'MaterialTypeDesc', 'MTBEZ'],
        'material_group' => ['MaterialGroupType', 'MATKL'],
        'material_group_desc' => ['MaterialGroupDesc', 'WGBEZ'],
        'base_uom' => ['BaseUnitOfMeasure', 'MEINS'],
        'manufacturer_parts_no' => ['ManufacturerPartsNo', 'MFRPN'],
    ];

    public static function fromSap(array $payload, bool $partial = false): array
    {
        $data = [];

        foreach (self::FIELDS as $column => $keys) {
            if ($partial && ! SapPayload::has($payload, $keys)) {
                continue;
            }
            $data[$column] = SapPayload::string(SapPayload::get($payload, $keys));
        }

        $data['source'] = 'sap';
        $data['synced_at'] = now();

        return $data;
    }
}
