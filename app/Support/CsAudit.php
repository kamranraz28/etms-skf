<?php

namespace App\Support;

use App\Models\Cs;
use App\Models\CsAuditLog;
use Illuminate\Http\Request;

/**
 * Writes a comparative statement audit entry with the acting user and the
 * client device (ip + reverse-DNS hostname), matching the CS approval trail.
 */
class CsAudit
{
    public static function log(Cs $cs, string $event, string $description, ?Request $request = null, array $meta = []): CsAuditLog
    {
        return CsAuditLog::create([
            'cs_id' => $cs->id,
            'event' => $event,
            'actor_id' => $request?->user()?->id,
            'description' => $description,
            'meta' => $meta ?: null,
            ...($request ? DeviceInfo::capture($request) : []),
        ]);
    }
}
