<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Services\Sap\VendorOutboundService;
use Illuminate\Http\Request;

class VendorErpController extends Controller
{
    /** Create an ETMS-only vendor in SAP and store the assigned vendor code. */
    public function createInSap(Request $r, Vendor $vendor, VendorOutboundService $svc)
    {
        if ($vendor->source === 'sap' && $vendor->erp_code) {
            return back()->with('error', 'This vendor is already linked to SAP as ' . $vendor->erp_code . '.');
        }

        try {
            $result = $svc->create($vendor, $r);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        if (empty($result['vendor_code'])) {
            return back()->with('success', 'SAP accepted the vendor but did not return a vendor code. Set the ERP code manually if needed.');
        }

        return back()->with('success', 'Vendor created in SAP with code ' . $result['vendor_code'] . '.');
    }
}
