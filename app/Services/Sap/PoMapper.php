<?php

namespace App\Services\Sap;

class PoMapper
{
    /**
     * Map a PO_ETender payload to ETMS header + item rows.
     *
     * The PO item shape keeps the legacy name/qty/unit_price/total_price keys
     * used by claims, and adds the SAP material/plant/logistics fields.
     *
     * @param  array<string,string>  $purchaseGroups  code => description
     */
    public static function fromSap(array $payload, array $purchaseGroups = []): array
    {
        $poNumber = SapPayload::string(SapPayload::get($payload, ['PurchaseOrderNo', 'EBELN']));
        $docDate = SapPayload::date(SapPayload::get($payload, ['DocumentDate', 'BEDAT']));
        $poDate = SapPayload::date(SapPayload::get($payload, ['PODocumentDate'])) ?? $docDate;
        $pgCode = SapPayload::string(SapPayload::get($payload, ['PurchaseGroup', 'EKGRP']));
        $currency = SapPayload::string(SapPayload::get($payload, ['Currency', 'WAERS'])) ?? 'BDT';

        $header = [
            'po_number' => $poNumber,
            'vendor_erp_code' => SapPayload::string(SapPayload::get($payload, ['Vendor', 'LIFNR'])),
            'document_type' => SapPayload::string(SapPayload::get($payload, ['DocumentType', 'BSART'])),
            'document_date' => $docDate,
            'po_date' => $poDate,
            'purchase_org' => SapPayload::string(SapPayload::get($payload, ['PurchaseOrganization', 'EKORG'])),
            'purchase_group' => $pgCode,
            'purchase_group_desc' => $pgCode !== null ? ($purchaseGroups[$pgCode] ?? null) : null,
            'company_code' => SapPayload::string(SapPayload::get($payload, ['CompanyCode', 'BUKRS'])),
            'currency' => $currency,
            'source' => 'sap',
            'synced_at' => now(),
        ];

        $items = [];
        foreach (SapPayload::items($payload) as $index => $item) {
            $materialCode = SapPayload::string(SapPayload::get($item, ['MaterialCode', 'MATNR']));
            $qty = SapPayload::decimal(SapPayload::get($item, ['POQuantity', 'MENGE'])) ?? 0;
            $net = SapPayload::decimal(SapPayload::get($item, ['NetPrice', 'NETPR']));
            $per = SapPayload::decimal(SapPayload::get($item, ['Per', 'PEINH']));
            $per = ($per !== null && $per > 0) ? $per : 1.0;
            $unitPrice = $net !== null ? round($net / $per, 4) : 0.0;

            $items[] = [
                'item_no' => SapPayload::string(SapPayload::get($item, ['ItemNo', 'EBELP'])),
                'material_code' => $materialCode,
                'name' => SapPayload::string(SapPayload::get($item, ['MaterialDescription', 'TXZ01']))
                    ?? $materialCode
                    ?? 'Item ' . ($index + 1),
                'qty' => $qty,
                'unit' => SapPayload::string(SapPayload::get($item, ['BaseUnitOfMeasure', 'LMEIN'])) ?? 'EA',
                'delivery_date' => SapPayload::date(SapPayload::get($item, ['DeliveryDate', 'EINDT'])),
                'unit_price' => $unitPrice,
                'per' => $per,
                'order_uom' => SapPayload::string(SapPayload::get($item, ['OrderUnitOfMeasure', 'MEINS']))
                    ?? SapPayload::string(SapPayload::get($item, ['BaseUnitOfMeasure', 'LMEIN'])),
                'plant_code' => SapPayload::string(SapPayload::get($item, ['PlantCode', 'WERKS'])),
                'is_return_goods' => SapPayload::string(SapPayload::get($item, ['IsReturnGoods', 'RETPO'])),
                'item_text' => SapPayload::string(SapPayload::get($item, ['ItemText', 'TDLINE'])),
                // Claims compatibility.
                'total_price' => round($qty * $unitPrice, 2),
                'currency' => $currency,
            ];
        }

        return ['header' => $header, 'items' => $items];
    }
}
