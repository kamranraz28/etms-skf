<?php

namespace App\Services\Sap;

class MaterialMasterMapper
{
    /** ETMS column => [SAP JSON keys]. */
    private const FIELDS = [
        'language_key' => ['LanguageKey', 'SPRAS'],
        'description' => ['MaterialDescription', 'MAKTX'],
        'industry_sector' => ['IndustrySector', 'MBRSH'],
        'material_type' => ['MaterialType', 'MTART'],
        'material_type_desc' => ['MaterialTypeDesc', 'MTBEZ'],
        'material_group' => ['MaterialGroupType', 'MATKL'],
        'material_group_desc' => ['MaterialGroupDesc', 'WGBEZ'],
        'external_material_group' => ['ExternalMaterialGroupType', 'EXTWG'],
        'external_material_group_desc' => ['ExternalMaterialGroupDesc', 'EWBEZ'],
        'base_uom' => ['BaseUnitOfMeasure', 'MEINS'],
        'old_material_number' => ['OldMaterialNumberMarketingID', 'OldMaterialNumber', 'BISMT'],
        'division_id' => ['DivisionID', 'SPART'],
        'division_desc' => ['DivisionDesc', 'VTEXT'],
        'product_hierarchy' => ['ProductHierarchy', 'PRDHA'],
        'item_category_group' => ['GeneralItemCategoryGroupID', 'MTPOS_MARA'],
        'item_category_group_desc' => ['GeneralItemCategoryGroupDesc', 'BEZEI'],
        'gross_weight' => ['GrossWeight', 'BRGEW'],
        'net_weight' => ['NetWeight', 'NTGEW'],
        'weight_unit' => ['UnitOfWeight', 'GEWEI'],
        'volume' => ['Volume', 'VOLUM'],
        'volume_unit' => ['VolumeUnit', 'VOLEH'],
        'size_dimensions' => ['SizeDimensionsQuantityDescription', 'GROES'],
        'dimension_unit' => ['UnitForLengthWidthHeight', 'MEABM'],
        'packaging_material_type' => ['PackagingMaterialType', 'MAGRV'],
    ];

    private const DECIMALS = ['gross_weight', 'net_weight', 'volume'];

    /** Plant-level (MARC/MARD/MBEW/MVKE) keys. */
    private const PLANTS = [
        'plant' => ['Plant', 'WERKS'],
        'unit_of_issue' => ['UnitOfIssue', 'AUSME'],
        'batch_management' => ['BatchManagementReqIndicator', 'BatchManagementIndicator', 'XCHPF'],
        'profit_center' => ['ProfitCenter', 'PRCTR'],
        'purchasing_group' => ['PurchasingGroup', 'EKGRP'],
        'storage_location' => ['StorageLocation', 'LGORT'],
        'valuation_area' => ['ValuationArea', 'BWKEY'],
        'valuation_class' => ['ValuationClass', 'BKLAS'],
        'price_control_indicator' => ['PriceControlIndicator', 'VPRSV'],
        'moving_average_price' => ['MovingAveragePrice', 'VERPR'],
        'standard_price' => ['StandardPrice', 'STPRS'],
        'price_unit' => ['PriceUnit', 'PEINH'],
        'sales_organization' => ['SalesOrganization', 'VKORG'],
        'distribution_channel' => ['DistributionChannel', 'VTWEG'],
        'sales_unit' => ['SalesUnit', 'VRKME'],
    ];

    private const PLANT_DECIMALS = ['moving_average_price', 'standard_price', 'price_unit'];

    public static function fromSap(array $payload, bool $partial = false): array
    {
        $data = [];

        foreach (self::FIELDS as $column => $keys) {
            if ($partial && ! SapPayload::has($payload, $keys)) {
                continue;
            }
            $value = SapPayload::get($payload, $keys);
            $data[$column] = in_array($column, self::DECIMALS, true)
                ? SapPayload::decimal($value)
                : SapPayload::string($value);
        }

        if (! $partial || SapPayload::has($payload, ['Items', 'Item'])) {
            $data['plants'] = self::mapPlants(SapPayload::items($payload));
        }

        $data['source'] = 'sap';
        $data['synced_at'] = now();

        return $data;
    }

    private static function mapPlants(array $items): array
    {
        return array_map(function (array $item): array {
            $row = [];
            foreach (self::PLANTS as $key => $sapKeys) {
                $value = SapPayload::get($item, $sapKeys);
                $row[$key] = in_array($key, self::PLANT_DECIMALS, true)
                    ? SapPayload::decimal($value)
                    : SapPayload::string($value);
            }

            return $row;
        }, $items);
    }
}
