<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TenderAuditLog extends Model
{
    use HasFactory;

    protected $table = 'tender_audit_logs';
    protected $fillable = ['tender_id', 'event', 'actor_id', 'description', 'meta', 'device_ip', 'device_name'];
    protected $casts = ['meta' => 'array'];

    public function tender() { return $this->belongsTo(Tender::class); }
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
