<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Sap\MaterialMasterController;
use App\Http\Controllers\Api\Sap\MpnController;
use App\Http\Controllers\Api\Sap\VendorSyncController;
use App\Http\Controllers\Api\Sap\PrSyncController;
use App\Http\Controllers\Api\Sap\PoSyncController;

/*
|--------------------------------------------------------------------------
| SAP / ERP Integration API (Phase 1 — inbound master data)
|--------------------------------------------------------------------------
| All endpoints are authenticated with the shared secret in the X-API-Key
| header (configured via SAP_API_KEY). Every call is written to the
| integration_logs table for auditing.
*/

Route::prefix('sap/v1')->middleware(['sap.key', 'throttle:600,1'])->group(function () {
    Route::post('/material-master', [MaterialMasterController::class, 'store']);
    Route::post('/material-master/change', [MaterialMasterController::class, 'change']);
    Route::post('/mpns', [MpnController::class, 'store']);
    Route::post('/vendors', [VendorSyncController::class, 'store']);
    Route::post('/prs', [PrSyncController::class, 'store']);
    Route::post('/pos', [PoSyncController::class, 'store']);
});
