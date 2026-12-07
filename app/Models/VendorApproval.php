<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorApproval extends Model
{
    use HasFactory;

    protected $table = 'vendor_approvals';
    protected $fillable = [
        'vendor_request_id', 'step', 'workflow_step_id', 'decision',
        'comment', 'acted_by', 'acted_at', 'device_ip', 'device_name',
    ];
    protected $casts = ['acted_at' => 'datetime'];

    public function request() { return $this->belongsTo(VendorRequest::class, 'vendor_request_id'); }
    public function actor() { return $this->belongsTo(User::class, 'acted_by'); }
    public function workflowStep() { return $this->belongsTo(WorkflowStep::class, 'workflow_step_id'); }
}
