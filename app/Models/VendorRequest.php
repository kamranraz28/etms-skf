<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorRequest extends Model
{
    use HasFactory;

    protected $table = 'vendor_requests';
    protected $fillable = [
        'vendor_id', 'type', 'payload', 'status', 'workflow_type_id',
        'current_step_id', 'requested_by', 'submitted_at', 'decided_at',
    ];
    protected $casts = [
        'payload' => 'array',
        'submitted_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function vendor() { return $this->belongsTo(Vendor::class)->withTrashed(); }
    public function workflowType() { return $this->belongsTo(WorkflowType::class); }
    public function currentStep() { return $this->belongsTo(WorkflowStep::class, 'current_step_id'); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function approvals() { return $this->hasMany(VendorApproval::class); }

    public function getNextStepAttribute(): ?WorkflowStep
    {
        if (! $this->current_step_id) return null;
        $current = $this->currentStep;
        if (! $current) return null;

        return WorkflowStep::where('workflow_type_id', $current->workflow_type_id)
            ->where('step_order', '>', $current->step_order)
            ->orderBy('step_order')
            ->first();
    }
}
