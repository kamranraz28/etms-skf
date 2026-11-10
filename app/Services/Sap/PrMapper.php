<?php

namespace App\Services\Sap;

class PrMapper
{
    /**
     * Map a PR_ETender payload to ETMS header + item rows.
     *
     * @param  array<string,string>  $docTypes        code => description
     * @param  array<string,string>  $purchaseGroups  code => description
     */
    public static function fromSap(array $payload, array $docTypes = [], array $purchaseGroups = []): array
    {
        $prNumber = SapPayload::string(SapPayload::get($payload, ['PurchaseRequisition', 'BANFN']));
        $docType = SapPayload::string(SapPayload::get($payload, ['DocumentType', 'BSART']));
        $pgCode = SapPayload::string(SapPayload::get($payload, ['PurchaseGroup', 'EKGRP']));
        $currency = SapPayload::string(SapPayload::get($payload, ['Currency', 'WAERS'])) ?? 'BDT';

        $pgDesc = $pgCode !== null ? ($purchaseGroups[$pgCode] ?? null) : null;
        $docDesc = $docType !== null ? ($docTypes[$docType] ?? null) : null;

        $explicitTitle = SapPayload::string(SapPayload::get($payload, ['Title', 'PRTitle', 'Description']));
        $title = $explicitTitle
            ?? ($pgDesc !== null ? $pgDesc . ' Requisition'
                : ($docDesc !== null ? $docDesc . ' Requisition'
                    : 'Purchase Requisition ' . ($prNumber ?? '')));

        $header = [
            'pr_number' => $prNumber,
            'title' => $title,
            'department' => $docDesc ?? $docType,
            'document_type' => $docType,
            'document_date' => SapPayload::date(SapPayload::get($payload, ['DocumentDate', 'BADAT'])),
            'purchase_org' => SapPayload::string(SapPayload::get($payload, ['PurchaseOrganization', 'EKORG'])),
            'purchase_group' => $pgCode,
            'purchase_group_desc' => $pgDesc,
            'currency' => $currency,
            'source' => 'sap',
            'synced_at' => now(),
        ];

        $items = [];
        foreach (SapPayload::items($payload) as $index => $item) {
            $materialCode = SapPayload::string(SapPayload::get($item, ['MaterialCode', 'MATNR']));
            $net = SapPayload::decimal(SapPayload::get($item, ['NetPrice', 'PREIS']));
            $per = SapPayload::decimal(SapPayload::get($item, ['Per', 'PEINH']));
            $per = ($per !== null && $per > 0) ? $per : 1.0;

            $items[] = [
                // Stable position in the PR — used by tenders, CS and negotiations.
                'item_index' => $index,
                'item_no' => SapPayload::string(SapPayload::get($item, ['RequisitionItem', 'BNFPO'])),
                'material_code' => $materialCode,
                'name' => SapPayload::string(SapPayload::get($item, ['MaterialDescription', 'TXZ01']))
                    ?? $materialCode
                    ?? 'Item ' . ($index + 1),
                'qty' => SapPayload::decimal(SapPayload::get($item, ['PRQuantity', 'MENGE'])) ?? 0,
                'unit' => SapPayload::string(SapPayload::get($item, ['BaseUnitOfMeasure', 'MEINS'])) ?? 'EA',
                'delivery_date' => SapPayload::date(SapPayload::get($item, ['DeliveryDate', 'LPEIN'])),
                'approximate_price' => $net !== null ? round($net / $per, 4) : null,
                'per' => $per,
                'plant_code' => SapPayload::string(SapPayload::get($item, ['PlantCode', 'WERKS'])),
                'material_group' => SapPayload::string(SapPayload::get($item, ['MaterialGroup', 'MATKL'])),
                'item_text' => SapPayload::string(SapPayload::get($item, ['ItemText', 'TDLINE'])),
                'currency' => $currency,
            ];
        }

        return ['header' => $header, 'items' => $items];
    }
}
