# SAP / ERP → ETMS API Documentation

**Version:** 1.3  
**Date:** 10 November 2026  
**Direction:** SAP / ERP → ETMS (ETMS receives these calls)  
**Scope:** Material Master, MPN, Vendor, Purchase Requisition, Purchase Order

---

## 1. Base URL

| Environment | Base URL |
|---|---|
| Production | `https://tender.skfsc.com` |
| Local / UAT | `http://127.0.0.1:8000` |

All endpoint paths in this document are relative to the base URL.

---

## 2. Authentication and headers

Every request must include the following headers:

| Header | Value | Required |
|---|---|---|
| `Content-Type` | `application/json` | Yes |
| `X-API-Key` | `<shared secret>` | Yes |
| `Accept` | `application/json` | Recommended |

The shared secret is issued separately. Do not commit it to source control or
share it publicly; rotate it if it is exposed.

An optional IP allowlist can be enabled on the ETMS side.

---

## 3. Response envelope

### Success

```json
{
  "status": "success",
  "message": "Record created",
  "data": { }
}
```

### Error

```json
{
  "status": "error",
  "message": "Validation failed",
  "errors": {
    "FieldName": ["Error detail"]
  }
}
```

> Vendor sync may return `status: "partial"` when some vendor items were stored
> and others failed; per-item errors are listed under `errors`.

---

## 4. Endpoint summary

| # | API | Method | Endpoint | Operation |
|---|---|---|---|---|
| 1 | Material Master – Create | `POST` | `/api/sap/v1/material-master` | Create + Update (full upsert) |
| 2 | Material Master – Change | `POST` | `/api/sap/v1/material-master/change` | Partial update |
| 3 | MPN – Sync | `POST` | `/api/sap/v1/mpns` | Create + Update |
| 4 | Vendor – Sync | `POST` | `/api/sap/v1/vendors` | Create + Update (batch) |
| 5 | Purchase Requisition – Sync | `POST` | `/api/sap/v1/prs` | Create + Update |
| 6 | Purchase Order – Sync | `POST` | `/api/sap/v1/pos` | Create + Update |

### 4.1 Create and update in the same API

These endpoints are **upserts** — the same URL handles both create and update:

| API | Matched by | New record | Existing record |
|---|---|---|---|
| Material Master – Create | `MaterialNumber` | `201 Created` | `200 OK` (record updated) |
| MPN – Sync | `MPNMaterialNumber` | `201 Created` | `200 OK` (record updated) |
| Vendor – Sync | SAP vendor code, then `Email` | `200 OK` (`created` count) | `200 OK` (`updated` count) |
| PR – Sync | `PurchaseRequisition` | `201 Created` | `200 OK` (record updated) |
| PO – Sync | `PurchaseOrderNo` | `201 Created` | `200 OK` (record updated) |
| Material Master – Change | `MaterialNumber` | `201 Created` (if not found) | `200 OK` (partial update) |

> Sending the same document again does **not** create a duplicate; it updates the
> existing record.

---

## 5. API details

### 5.1 Material Master – Create

**Endpoint**

```
POST /api/sap/v1/material-master
```

**Payload**

```json
{
  "material_master_ETender": {
    "MaterialNumber": "MAT-100001",
    "LanguageKey": "EN",
    "MaterialDescription": "Bearing Assembly 6205",
    "IndustrySector": "P",
    "MaterialType": "ROH",
    "MaterialTypeDesc": "Raw Material",
    "MaterialGroupType": "110",
    "MaterialGroupDesc": "Raw Material",
    "ExternalMaterialGroupType": "EXT01",
    "ExternalMaterialGroupDesc": "External Group",
    "BaseUnitOfMeasure": "EA",
    "OldMaterialNumberMarketingID": "OLD-100001",
    "DivisionID": "01",
    "DivisionDesc": "Division One",
    "ProductHierarchy": "PH-001",
    "GeneralItemCategoryGroupID": "NORM",
    "GeneralItemCategoryGroupDesc": "Normal",
    "GrossWeight": "12.500",
    "NetWeight": "11.000",
    "UnitOfWeight": "KG",
    "Volume": "2.500",
    "VolumeUnit": "L",
    "SizeDimensionsQuantityDescription": "100x50x25 mm",
    "UnitForLengthWidthHeight": "MM",
    "PackagingMaterialType": "CRT",
    "Items": [
      {
        "Plant": "1000",
        "UnitOfIssue": "EA",
        "BatchManagementReqIndicator": "X",
        "ProfitCenter": "PC100",
        "PurchasingGroup": "110",
        "StorageLocation": "0001",
        "ValuationArea": "1000",
        "ValuationClass": "3000",
        "PriceControlIndicator": "V",
        "MovingAveragePrice": "25.500",
        "StandardPrice": "",
        "PriceUnit": "1",
        "SalesOrganization": "1000",
        "DistributionChannel": "10",
        "SalesUnit": "EA"
      }
    ]
  }
}
```

**Create / Update:** this endpoint handles both. It matches on `MaterialNumber` — a new material returns `201 Created`; an existing one is fully updated and returns `200 OK`.

**Batch (multiple materials)**

Send a JSON array under `MaterialMaster` (or `material_master_ETender`). A single object in either wrapper still works exactly as before.

```json
{
  "MaterialMaster": [
    {
      "MaterialNumber": "110000000098",
      "MaterialDescription": "Caffeine (Anhydrous)"
    },
    {
      "MaterialNumber": "110000000099",
      "MaterialDescription": "Second material"
    }
  ]
}
```

Response:

```json
{
  "status": "success",
  "message": "1 created, 1 updated out of 2.",
  "data": {
    "total": 2,
    "created": 1,
    "updated": 1,
    "failed": 0,
    "results": [
      { "index": 0, "status": "created", "id": 10, "material_number": "110000000098", "plants": 3 },
      { "index": 1, "status": "updated", "id": 11, "material_number": "110000000099", "plants": 1 }
    ]
  }
}
```

- `201` — all rows created
- `200` — all rows updated / no failures
- `207` — partial success (valid rows were stored)
- `422` — all rows failed or the payload was invalid

Failed rows include an `errors` object keyed by the array index, for example:

```json
{
  "status": "partial",
  "message": "1 created, 0 updated, 1 failed out of 2.",
  "data": { "total": 2, "created": 1, "updated": 0, "failed": 1, "results": [ ... ] },
  "errors": {
    "1": { "MaterialNumber": ["The MaterialNumber field is required."] }
  }
}
```

Field aliases accepted: `OldMaterialNumber` (in addition to `OldMaterialNumberMarketingID`) and `BatchManagementIndicator` (in addition to `BatchManagementReqIndicator`).

**ZMPN routing:** when `MaterialType` is `ZMPN`, the record is stored in the **MPN** table instead of the material table:
- `MaterialNumber` → `mpn_material_number`
- `InternalMaterialNo` (fallback `OldMaterialNumber`) → `internal_material_no`
- `ManufacturerPartsNo` → `manufacturer_parts_no` when present
- other fields map to the matching MPN columns

If a material with the same number already exists, it is moved to MPNs; if a non-ZMPN record arrives for an existing MPN, it is moved back to materials. Responses include `data.type` = `material` or `mpn`.

---

### 5.2 Material Master – Change

**Endpoint**

```
POST /api/sap/v1/material-master/change
```

**Payload** — send `MaterialNumber` plus only the fields that changed:

```json
{
  "material_master_ETender": {
    "MaterialNumber": "MAT-100001",
    "MaterialDescription": "Bearing Assembly 6205 (Revised)",
    "BaseUnitOfMeasure": "EA"
  }
}
```

**Update (partial):** matches on `MaterialNumber` and updates only the supplied fields (`200 OK`). If the material does not exist yet, it is created (`201 Created`).

**Batch:** the change endpoint accepts the same array format under `MaterialMaster` / `material_master_ETender`, with the same `201 / 200 / 207 / 422` response rules.

---

### 5.3 MPN – Sync

**Endpoint**

```
POST /api/sap/v1/mpns
```

**Payload**

```json
{
  "MPN_ETender": {
    "MPNMaterialNumber": "MPN-200001",
    "InternalMaterialNo": "MAT-100001",
    "MaterialDescription": "Bearing Assembly 6205",
    "MaterialType": "ROH",
    "MaterialTypeDescription": "Raw Material",
    "MaterialGroupType": "110",
    "MaterialGroupDesc": "Raw Material",
    "BaseUnitOfMeasure": "EA",
    "ManufacturerPartsNo": "SKF-6205-2RS"
  }
}
```

**Create / Update:** matches on `MPNMaterialNumber` — `201 Created` for a new mapping, `200 OK` when it already exists and is updated.

> This dedicated MPN endpoint remains unchanged. The Material Master API also creates MPN records when `MaterialType` is `ZMPN`.

---

### 5.4 Vendor – Sync

**Endpoint**

```
POST /api/sap/v1/vendors
```

**Payload** — `Items` may contain one or more vendors:

```json
{
  "Vendor_Outbound": {
    "VendorRole": "FL00",
    "VendorAccountGroup": "ZSUP",
    "CompanyCode": "1000",
    "PurchaseOrganization": "1000",
    "Items": [
      {
        "Email": "vendor@example.com",
        "CountryRegionKey": "IN",
        "Name": "ABC Industrial Supplies Pvt Ltd",
        "Name1": "ABC Supplies",
        "City": "Kolkata",
        "PostCode": "700001",
        "Region": "WB",
        "SearchTerm": "ABCIND",
        "Street": "10 Industrial Park Road",
        "Language": "EN",
        "ReconAccount": "0016000000",
        "SortKey": "001",
        "Currency": "INR",
        "GRBasedInvoiceVerification": "X",
        "SupplierSchemaGroup": "01",
        "PaymentTerms": "Z030",
        "ReturnSupplier": ""
      }
    ]
  }
}
```

**Create / Update (batch):** each item is matched by SAP vendor code, then `Email`. New vendors are created and existing ones are updated; the response reports `created` and `updated` counts. Always `200 OK`.

**SAP VendorMaster format:** the SAP vendor-master payload is also accepted directly:

```json
{
  "VendorMaster": [
    {
      "SupplierNumber": "21000189",
      "VendorName": "A. N. Packages",
      "CountryRegionKey": "BD",
      "City": "Dhaka",
      "PostCode": "1212",
      "Region": "13",
      "Street": "House No.12",
      "SearchTerm": "A. N. PACK",
      "Items": [
        {
          "BINRegistrationNumber": "78876567765",
          "TINRegistrationNumber": "97654567652",
          "PersonsNID": "34567654567",
          "VATRegistrationNumber": "23456765432"
        }
      ]
    }
  ]
}
```

- `SupplierNumber` is stored as the ERP vendor code.
- `VendorName` is required; **email is optional** for inbound vendors.
- BIN, TIN, NID, trade licence and proprietor name are **optional**. Values are stored as received; inbound sync does not enforce the web form's digit rules.
- The nested statutory `Items` entry is flattened into the vendor record; `VATRegistrationNumber` is kept in ERP metadata.
- `CompanyCode` is stored as **1100** for vendor master records.
- `VendorAccountGroup` is stored on the vendor. The purchase organization is resolved from the `vendor_account_groups` table (for example `Z001 → 1000`, `ZLOC → 8006`); the payload's `PurchaseOrganization` is used as a fallback.
- `SearchTerm` is shown in ETMS as the **Vendor Short Name**.
- `ExternalBPNumber` is kept in ERP metadata.
- Empty string fields (`""`) are treated as optional and stored as `null`.
- The documented `Vendor_Outbound` format above remains supported.

> Add `LIFNR` (or `SupplierCode` / `Vendor`) to an item when the SAP vendor
> code is known; otherwise vendors are matched by `Email`.

---

### 5.5 Purchase Requisition – Sync

**Endpoint**

```
POST /api/sap/v1/prs
```

**Payload**

```json
{
  "PR_ETender": {
    "PurchaseRequisition": "0010001234",
    "DocumentType": "ZENG",
    "DocumentDate": "20261102",
    "PurchaseOrganization": "1000",
    "PurchaseGroup": "190",
    "Currency": "BDT",
    "Items": [
      {
        "PurchaseRequisition": "0010001234",
        "RequisitionItem": "0010",
        "MaterialCode": "MAT-100001",
        "MaterialDescription": "Bearing Assembly 6205",
        "PRQuantity": "100.000",
        "BaseUnitOfMeasure": "EA",
        "DeliveryDate": "2026-12-01",
        "NetPrice": "2500.50",
        "Per": "1",
        "PlantCode": "1000",
        "MaterialGroup": "110",
        "ItemText": "Supply as per technical specification."
      }
    ]
  }
}
```

**Create / Update:** matches on `PurchaseRequisition` — `201 Created` for a new PR, `200 OK` when an existing PR is updated.

**Batch (multiple PRs):** send an array under `PR_ETender` (or a bare array). Each element is one PR object. Valid PRs are stored even if another fails, with the same `201 / 200 / 207 / 422` rules as Material Master. The batch response contains `data.total`, `data.created`, `data.updated`, `data.failed`, `data.results`, and failed rows are indexed under `errors` (for example `"1": { "Items": [...] }`).

> Once a PR item has been used in a tender or comparative statement, a re-send
> updates the header but keeps the existing items (a warning is returned).

---

### 5.6 Purchase Order – Sync

**Endpoint**

```
POST /api/sap/v1/pos
```

**Payload**

```json
{
  "PO_ETender": {
    "PurchaseOrderNo": "4500001234",
    "DocumentType": "NB",
    "Vendor": "0000123456",
    "DocumentDate": "20261105",
    "PurchaseOrganization": "1000",
    "PurchaseGroup": "190",
    "CompanyCode": "1000",
    "Currency": "BDT",
    "PODocumentDate": "2026-11-06",
    "Items": [
      {
        "PurchaseOrderNo": "4500001234",
        "ItemNo": "00010",
        "MaterialCode": "MAT-100001",
        "MaterialDescription": "Bearing Assembly 6205",
        "POQuantity": "100.000",
        "BaseUnitOfMeasure": "EA",
        "DeliveryDate": "2026-12-01",
        "NetPrice": "2500.50",
        "Per": "1",
        "OrderUnitOfMeasure": "EA",
        "PlantCode": "1000",
        "IsReturnGoods": "",
        "ItemText": "Supply as per technical specification."
      }
    ]
  }
}
```

**Create / Update:** matches on `PurchaseOrderNo` — `201 Created` for a new PO, `200 OK` when an existing PO is updated.

**Batch (multiple POs):** send an array under `PO_ETender` (or a bare array). Each element is one PO object. Valid POs are stored even if another fails, with the same `201 / 200 / 207 / 422` rules as Material Master. The batch response contains `data.total`, `data.created`, `data.updated`, `data.failed`, `data.results`, and failed rows are indexed under `errors`.

---

## 6. HTTP status codes

| Code | Meaning |
|---|---|
| `200 OK` | Record already existed and was updated |
| `201 Created` | New record created |
| `401 Unauthorized` | `X-API-Key` missing or invalid |
| `403 Forbidden` | Caller IP is not in the allowed list (if enabled) |
| `422 Unprocessable Entity` | Validation failed — see `errors` |
| `429 Too Many Requests` | Rate limit exceeded |
| `500 Internal Server Error` | Unexpected server error — contact ETMS support |
| `503 Service Unavailable` | Integration is not configured on ETMS |

---

## 7. Behaviour notes

- **Idempotent upserts** — re-sending the same document updates it instead of
  creating a duplicate.
  - Material: `MaterialNumber`
  - MPN: `MPNMaterialNumber`
  - Vendor: SAP vendor code, then `Email`
  - PR: `PurchaseRequisition`
  - PO: `PurchaseOrderNo`
- **Vendors** received from SAP are created with status `active` and without a
  login account; ETMS staff can invite them later.
- **Rate limit** — inbound endpoints are limited to **600 requests per minute
  per IP**.
- **Audit** — every request and response is recorded in the ETMS Integration Log.

---

## 8. Example request (headers only)

```bash
curl -X POST "https://tender.skfsc.com/api/sap/v1/material-master" \
  -H "Content-Type: application/json" \
  -H "X-API-Key: <shared secret>" \
  -H "Accept: application/json" \
  --data-binary @material-master.json
```

Replace `material-master.json` with the payload file for the relevant API.

---

## 9. API Hub API names

Names are case-sensitive and must match the API Hub exactly.

| Direction | Integration | Production | Dev |
|---|---|---|---|
| SAP → ETMS | Display PR | `display_pr_outbound_api` | `display_pr_outbound_api_dev` |
| SAP → ETMS | Create Vendor (vendor outbound) | `create_vendoroutbound_api` | `create_vendoroutbound_api_dev` |
| SAP → ETMS | Approved Manufacturer List (MPN) | `approved_manufacturer_list_mpn_list` | `approved_manufacturer_list_mpn_list_dev` |
| SAP → ETMS | Material Master creation | `material_master_data_creation_to_etender` | `material_master_data_creation_to_etender_dev` |
| ETMS → SAP | Create Vendor | `create_vendorinbound_api` | `create_vendorinbound_api_dev` |
| ETMS → SAP | Create RFQ | `etender_create_rfq_inbound_api` | `etender_create_rfq_inbound_api_dev` |
| ETMS → SAP | Maintain RFQ | `etender_maintain_rfq_inbound_api` | `etender_maintain_rfq_inbound_api_dev` |
| ETMS → SAP | Create PO | `etender_create_po_inbound_api` | `etender_create_po_inbound_api_dev` |

- **ETMS → SAP** names are managed in **Administration → API Endpoints**.
- **SAP → ETMS** names are configured on the API Hub; ETMS only needs the inbound endpoint.
- Switch between production and development names in **Administration → API Endpoints → API Environment**.
- The Hub `object` header always equals the selected API name, and `companyId` is fixed to `SK+F`.
- Configure `sender` / `receiver` per endpoint only when a different routing value is required.

---

## 10. Support

For connectivity issues, credential rotation, IP allowlisting or unexpected
`5xx` responses, contact the ETMS integration administrator.
