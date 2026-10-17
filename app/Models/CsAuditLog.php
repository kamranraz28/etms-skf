<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CsAuditLog extends Model
{
    use HasFactory;

    protected $table = 'cs_audit_logs';
    protected $fillable = ['cs_id', 'event', 'actor_id', 'description', 'meta', 'device_ip', 'device_name'];
    protected $casts = ['meta' => 'array'];

    public function cs() { return $this->belongsTo(Cs::class); }
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
