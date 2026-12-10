<?php
namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\WorkflowType;
use App\Models\WorkflowStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class WorkflowTypeController extends Controller
{
    public function index()
    {
        $types = WorkflowType::with('steps')->orderBy('name')->get();

        $roles = Role::where('slug', '!=', 'vendor')->orderBy('label')->get()
            ->map(fn($r) => ['value' => $r->slug, 'label' => $r->label])
            ->all();

        return Inertia::render('WorkflowTypes', ['types' => $types, 'roles' => $roles]);
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'name' => 'required|string|max:255|unique:workflow_types,name',
            'description' => 'nullable|string',
            'module' => 'required|in:cs,vendor',
            'steps' => 'required|array|min:1',
            'steps.*.step_name' => 'required|string|max:255',
            'steps.*.label' => 'required|string|max:255',
            'steps.*.role_name' => 'required|string|max:255',
        ]);

        $type = WorkflowType::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'module' => $data['module'],
        ]);

        foreach ($data['steps'] as $i => $step) {
            WorkflowStep::create([
                'workflow_type_id' => $type->id,
                'step_order' => $i + 1,
                'step_name' => $step['step_name'],
                'label' => $step['label'],
                'role_name' => $step['role_name'],
            ]);
        }

        return back()->with('success', 'Workflow type created');
    }

    public function update(Request $r, WorkflowType $workflowType)
    {
        $data = $r->validate([
            'name' => 'required|string|max:255|unique:workflow_types,name,' . $workflowType->id,
            'description' => 'nullable|string',
            'module' => 'required|in:cs,vendor',
            'steps' => 'required|array|min:1',
            'steps.*.step_name' => 'required|string|max:255',
            'steps.*.label' => 'required|string|max:255',
            'steps.*.role_name' => 'required|string|max:255',
        ]);

        DB::transaction(function () use ($data, $workflowType) {
            $workflowType->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'module' => $data['module'],
            ]);

            // Update existing steps in place so pending requests/CS keep valid
            // step IDs. Only steps beyond the new list are removed.
            $oldSteps = $workflowType->steps()->orderBy('step_order')->get()->keyBy('step_order');
            $newSteps = array_values($data['steps']);
            $newCount = count($newSteps);
            $activeStepIds = [];

            foreach ($newSteps as $i => $step) {
                $order = $i + 1;
                $existing = $oldSteps->get($order);

                if ($existing) {
                    $existing->update([
                        'step_order' => $order,
                        'step_name' => $step['step_name'],
                        'label' => $step['label'],
                        'role_name' => $step['role_name'],
                    ]);
                    $activeStepIds[$order] = $existing->id;
                } else {
                    $created = WorkflowStep::create([
                        'workflow_type_id' => $workflowType->id,
                        'step_order' => $order,
                        'step_name' => $step['step_name'],
                        'label' => $step['label'],
                        'role_name' => $step['role_name'],
                    ]);
                    $activeStepIds[$order] = $created->id;
                }
            }

            // Repoint pending records that were sitting on a step being removed.
            $removed = $oldSteps->filter(fn ($step) => $step->step_order > $newCount);
            if ($removed->isNotEmpty()) {
                foreach ($removed as $oldStep) {
                    $targetOrder = min($oldStep->step_order, $newCount);
                    $targetId = $activeStepIds[$targetOrder] ?? reset($activeStepIds);
                    if (! $targetId) {
                        continue;
                    }

                    foreach (['vendor_requests', 'cs', 'claims'] as $table) {
                        DB::table($table)
                            ->where('workflow_type_id', $workflowType->id)
                            ->where('current_step_id', $oldStep->id)
                            ->update(['current_step_id' => $targetId]);
                    }
                }

                WorkflowStep::whereIn('id', $removed->pluck('id')->all())->delete();
            }

            $this->repairCurrentSteps($workflowType, array_values($activeStepIds));
        });

        return back()->with('success', 'Workflow type updated');
    }

    /**
     * Fix pending records whose current step is null or points to a deleted
     * step of another workflow.
     */
    private function repairCurrentSteps(WorkflowType $workflowType, array $validStepIds): void
    {
        if ($validStepIds === []) {
            return;
        }

        $steps = WorkflowStep::where('workflow_type_id', $workflowType->id)
            ->orderBy('step_order')
            ->get();

        if ($steps->isEmpty()) {
            return;
        }

        $firstId = $steps->first()->id;

        // Vendor approvals restart at the first step when their pointer is lost.
        DB::table('vendor_requests')
            ->where('workflow_type_id', $workflowType->id)
            ->where('status', 'pending_approval')
            ->where(function ($query) use ($validStepIds) {
                $query->whereNull('current_step_id')
                    ->orWhereNotIn('current_step_id', $validStepIds);
            })
            ->update(['current_step_id' => $firstId]);

        // CS can be mid-flow: move it to the next unapproved step.
        $pendingCs = DB::table('cs')
            ->where('workflow_type_id', $workflowType->id)
            ->where('status', 'pending_approval')
            ->where(function ($query) use ($validStepIds) {
                $query->whereNull('current_step_id')
                    ->orWhereNotIn('current_step_id', $validStepIds);
            })
            ->pluck('id');

        foreach ($pendingCs as $csId) {
            $approved = DB::table('cs_approvals')
                ->where('cs_id', $csId)
                ->where('decision', 'approved')
                ->count();

            $target = $steps[$approved] ?? $steps->last();
            if ($target) {
                DB::table('cs')->where('id', $csId)->update(['current_step_id' => $target->id]);
            }
        }
    }

    public function destroy(WorkflowType $workflowType)
    {
        $workflowType->delete();
        return back()->with('success', 'Workflow type deleted');
    }
}
