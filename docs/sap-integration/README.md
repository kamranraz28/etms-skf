# ETMS – SAP Integration

Integration between ETMS (E-Tender) and SAP/ERP, covering the nine APIs in
`API table Mapping - Synergy.xlsx`.

## Architecture

```
SAP / ERP  ── inbound ──▶  ETMS   /api/sap/v1/*        (X-API-Key)
ETMS       ── outbound ─▶  SAP    SAP_BASE_URL + path  (bearer / basic / api key)
```

Every call is written to **`integration_logs`** and shown on
**Administration → Integration Log**.

## Configuration

| Variable | Purpose |
|---|---|
| `SAP_API_KEY` | Shared secret SAP sends in `X-API-Key` for inbound calls |
| `SAP_ALLOWED_IPS` | Optional comma-separated caller IP allowlist |
| `SAP_BASE_URL` | SAP outbound base URL |
| `SAP_AUTH_MODE` | `bearer`, `basic`, `apikey` or `none` |
| `SAP_OUTBOUND_TOKEN` | Bearer token |
| `SAP_USERNAME` / `SAP_PASSWORD` | Basic auth |
| `SAP_OUTBOUND_API_KEY` | API key (sent as `X-API-Key`) |
| `SAP_VERIFY_SSL` | Verify SAP TLS certificate (default `true`) |
| `SAP_TIMEOUT` | Outbound timeout in seconds (default `30`) |
| `SAP_VENDOR_CREATE_PATH` | Default `vendor/create` |
| `SAP_RFQ_CREATE_PATH` | Default `rfq/create` |
| `SAP_RFQ_MAINTAIN_PATH` | Default `rfq/maintain` |
| `SAP_RFQ_DOCUMENT_TYPE` | Default `AN` |
| `SAP_RFQ_MAINTAIN_DOCUMENT_TYPE` | Default `AN` |
| `SAP_COMPANY_CODE`, `SAP_PURCHASE_ORG` | Defaults when the source document has none |
| `SAP_VENDOR_*` | Vendor master defaults (role, account group, recon account, sort key, language, currency, GR-based invoice, schema group, payment terms) |

After changing `.env`: `php artisan config:clear`.

## Inbound APIs (SAP → ETMS)

All are `POST` under `/api/sap/v1`, require `Content-Type: application/json`
and `X-API-Key`, and are limited to **600 requests/minute per IP**.

| Endpoint | Envelope | Upsert key |
|---|---|---|
| `/material-master` | `material_master_ETender` | `MaterialNumber` |
| `/material-master/change` | `material_master_ETender` | `MaterialNumber` (partial) |
| `/mpns` | `MPN_ETender` | `MPNMaterialNumber` |
| `/vendors` | `Vendor_Outbound` | `LIFNR`/`SupplierCode` then `Email` |
| `/prs` | `PR_ETender` | `PurchaseRequisition` |
| `/pos` | `PO_ETender` | `PurchaseOrderNo` |

Response envelope:

```json
{ "status": "success|error|partial", "message": "...", "data": {}, "errors": {} }
```

Status codes: `200` updated, `201` created, `401` bad/missing key, `422`
validation, `429` throttled, `500` server error, `503` integration not configured.

### Behaviour notes
- **Idempotent**: re-sending the same payload updates the record; no duplicates.
- **PR items are locked** once a tender/CS assignment exists — the header still
  updates, items are kept and the response carries a `warning`.
- **PO items** keep `name/qty/unit_price/total_price` for vendor claims, plus
  the SAP material/plant/logistics fields.
- **Vendors** are created without a login account, status `active`; staff can
  invite them later.

## Outbound APIs (ETMS → SAP)

### 1. Create Vendor
**Vendors page → upload icon** (vendors not yet SAP-linked).

- Validates the SAP address fields (country, city, post code, region, street,
  search term).
- Sends `VendorInbound`, stores the returned vendor code, sets `source=sap`
  and `synced_at`.
- Already-linked vendors are blocked.

### 2. Create RFQ / Maintain RFQ
**Approved CS → SAP RFQ panel**, one RFQ per vendor.

- Create: `Create_RFQ` (`Items`, `RFQQuantity`).
- Maintain: `Maintain_RFQ` (`Item`, `POQuantity`, `ETenderReference`,
  `RFQNumber` when SAP returned one).
- A `sap_rfqs` row tracks status: `pending → sending → sent/failed`.
- Duplicate clicks are blocked; a stale `sending` claim (>5 min) can be retried.
- A failed create allows **Retry RFQ**; a failed maintain keeps the RFQ marked
  **Sent** with the error so **Maintain RFQ** can be retried.

Outbound calls are synchronous. Creates are **not auto-retried** to avoid
duplicate documents in SAP; use the UI retry action.

## Data added

| Table | Purpose |
|---|---|
| `materials` | Material master (header + plant JSON) |
| `mpns` | Manufacturer part number mapping |
| `integration_logs` | Inbound/outbound audit trail |
| `sap_rfqs` | Per-CS/per-vendor RFQ state |
| `doc_types`, `purchase_groups` | SAP reference data seeded from the workbook |
| `vendors` / `prs` / `pos` | New SAP header/address columns + source/synced_at |

## Testing

Two Postman collections are in this folder:

- **`ETMS-SAP.postman_collection.json`** — the six inbound APIs. Set
  `baseUrl` and `apiKey` collection variables.
- **`ETMS-RFQ-Web.postman_collection.json`** — triggers Create/Maintain RFQ
  through the authenticated web action (session cookie + CSRF handled by the
  scripts). Set `csId` and `vendorId`.

Quick local webhook test: set `SAP_BASE_URL=https://webhook.site/<uuid>` and
`SAP_AUTH_MODE=none`, then trigger from the UI and inspect the payload.

## Operations

- **Logs**: Administration → Integration Log (filters + request/response).
- **Retention**: `php artisan sap:prune-logs --days=90`; scheduled daily at
  02:30 in `routes/console.php` (requires the Laravel scheduler cron).
- **Rate limit**: inbound SAP APIs are throttled at 600/min per IP.
- **Secrets**: only a key fingerprint is stored in logs, never the key itself.

## Client confirmations still open

1. Document type: mapping sheet says `AN`; samples show `RFQ` / `NB`.
2. Maintain RFQ identifier: sample has no RFQ number — we send
   `ETenderReference` and `RFQNumber` (when available).
3. Create PO direction/trigger: ERP push vs ETMS request.
4. Vendor login provisioning for ERP-created vendors.
5. UoM/currency/VAT handling and exact SAP response schemas.

## Deploy checklist

```bash
php artisan migrate --force
composer dump-autoload -o
php artisan config:clear
php artisan route:cache
npm run build
chown -R www-data:www-data storage bootstrap/cache public/build
```

Set the `SAP_*` variables in the server `.env` first, and ensure
`CACHE_STORE=file` (the database cache table is not used for this feature).
