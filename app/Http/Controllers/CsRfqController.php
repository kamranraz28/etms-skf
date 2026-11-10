<?php

namespace App\Http\Controllers;

use App\Models\Cs;
use App\Models\Vendor;
use App\Services\Sap\RfqOutboundService;
use Illuminate\Http\Request;

class CsRfqController extends Controller
{
    /** Create the RFQ for one vendor from an approved CS. */
    public function send(Request $r, Cs $cs, Vendor $vendor, RfqOutboundService $svc)
    {
        try {
            $result = $svc->create($cs, $vendor, $r);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = 'RFQ sent to SAP' . (! empty($result['rfq_number']) ? ' (RFQ ' . $result['rfq_number'] . ')' : '') . '.';

        return back()->with('success', $message);
    }

    /** Push the latest approved-CS data for one vendor to SAP. */
    public function maintain(Request $r, Cs $cs, Vendor $vendor, RfqOutboundService $svc)
    {
        try {
            $result = $svc->maintain($cs, $vendor, $r);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = 'RFQ updated in SAP' . (! empty($result['rfq_number']) ? ' (RFQ ' . $result['rfq_number'] . ')' : '') . '.';

        return back()->with('success', $message);
    }
}
