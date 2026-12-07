<?php

namespace App\Support;

use App\Models\Tender;
use App\Models\TenderAuditLog;
use Illuminate\Http\Request;

class TenderAudit
{
    public static function log(Tender $tender, string $event, string $description, ?Request $request = null, array $meta = []): TenderAuditLog
    {
        return TenderAuditLog::create([
            'tender_id' => $tender->id,
            'event' => $event,
            'actor_id' => $request?->user()?->id,
            'description' => $description,
            'meta' => $meta ?: null,
            ...($request ? DeviceInfo::capture($request) : []),
        ]);
    }
}
