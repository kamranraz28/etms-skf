<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class IntegrationLog extends Model
{
    use HasFactory;

    protected $table = 'integration_logs';
    protected $fillable = [
        'direction', 'operation', 'external_ref', 'status', 'http_status',
        'request_payload', 'response_payload', 'error_message', 'duration_ms',
        'ip', 'token_fingerprint', 'records_created', 'records_updated',
    ];
    protected $casts = [
        'request_payload' => 'array',
        'response_payload' => 'array',
        'http_status' => 'integer',
        'duration_ms' => 'integer',
        'records_created' => 'integer',
        'records_updated' => 'integer',
    ];
}
