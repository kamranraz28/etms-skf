<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserRole;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Models\WorkflowType;
use App\Services\VendorApprovalService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VendorController extends Controller
{
    public function index()
    {
        $vendors = Vendor::with([
            'categories',
            'pendingRequest.currentStep',
            'pendingRequest.requester:id,full_name',
        ])->orderByDesc('created_at')->get();

        $categories = VendorCategory::orderBy('name')->get();
        $workflowTypes = WorkflowType::where('module', 'vendor')
            ->with('steps')
            ->orderBy('name')
            ->get();

        return Inertia::render('Vendors', compact('vendors', 'categories', 'workflowTypes'));
    }

    public function store(Request $r)
    {
        $data = $this->validated($r);

        $workflow = $this->vendorWorkflow($data['workflow_type_id'] ?? null);
        if (! $workflow) {
            return back()->with('error', 'Select a vendor approval workflow with at least one step.');
        }

        $data['email'] = strtolower($data['email']);

        $user = User::where('email', $data['email'])->first();
        if (! $user) {
            $user = User::create([
                'full_name' => $data['name'],
                'email' => $data['email'],
                'password' => bcrypt('password'),
                'role' => 'vendor',
            ]);
            UserRole::create(['user_id' => $user->id, 'role' => 'vendor']);
        }

        $erpCode = $data['erp_code'] ?? null;
        if (! $erpCode) {
            $max = Vendor::withTrashed()->where('erp_code', 'like', 'V%')->pluck('erp_code')
                ->map(fn ($c) => (int) preg_replace('/\D/', '', (string) $c))
                ->max();
            $erpCode = 'V' . (($max ?: 100000) + 1);
        }

        $vendorData = $data;
        unset($vendorData['vendor_category_ids'], $vendorData['workflow_type_id']);
        $vendorData['status'] = 'pending';

        $vendor = Vendor::create([
            ...$vendorData,
            'erp_code' => $erpCode,
            'user_id' => $user->id,
        ]);

        $payload = $data;
        unset($payload['workflow_type_id']);

        try {
            app(VendorApprovalService::class)->submit($vendor, 'create', $payload, $workflow->id, $r->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Vendor submitted for approval');
    }

    public function update(Request $r, Vendor $vendor)
    {
        $data = $this->validated($r);
        $data['email'] = strtolower($data['email']);

        $payload = $data;
        unset($payload['workflow_type_id']);

        try {
            app(VendorApprovalService::class)->submit(
                $vendor,
                'update',
                $payload,
                $data['workflow_type_id'] ?? null,
                $r->user()
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Vendor change submitted for approval');
    }

    public function destroy(Request $r, Vendor $vendor)
    {
        try {
            app(VendorApprovalService::class)->submit(
                $vendor,
                'delete',
                [],
                $r->input('workflow_type_id'),
                $r->user()
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Vendor deletion submitted for approval');
    }

    private function validated(Request $r): array
    {
        $vendorId = $r->route('vendor')?->id;

        return $r->validate([
            'name' => 'required|string',
            'email' => 'required|email',
            'phone' => ['required', 'regex:/^\+?[0-9\s\-()]{7,20}$/'],
            'erp_code' => 'nullable|string|max:50|unique:vendors,erp_code' . ($vendorId ? ',' . $vendorId : ''),
            'account_group' => 'nullable|string|max:20',
            'status' => 'required|in:pending,active,inactive,blacklisted',
            'notes' => 'nullable|string',
            'bin' => 'nullable|digits:13',
            'trade_license_no' => 'nullable|string|max:50',
            'tin_no' => 'nullable|digits:12',
            'proprietor_name' => 'nullable|string|max:255',
            'nid' => ['nullable', 'regex:/^(?:\d{10}|\d{13}|\d{17})$/'],
            'country' => 'nullable|string|max:2',
            'city' => 'nullable|string|max:100',
            'post_code' => 'nullable|string|max:20',
            'region' => 'nullable|string|max:10',
            'street' => 'nullable|string|max:255',
            'search_term' => 'nullable|string|max:20',
            'language' => 'nullable|string|max:10',
            'currency' => 'nullable|string|max:10',
            'vendor_category_ids' => 'required|array|min:1',
            'vendor_category_ids.*' => 'exists:vendor_categories,id',
            'workflow_type_id' => 'nullable|exists:workflow_types,id',
        ], [
            'phone.regex' => 'Enter a valid phone number.',
            'bin.digits' => 'BIN must be exactly 13 digits.',
            'tin_no.digits' => 'TIN must be exactly 12 digits.',
            'nid.regex' => 'NID must be 10, 13 or 17 digits.',
        ]);
    }

    private function vendorWorkflow(?int $id): ?WorkflowType
    {
        $workflow = $id
            ? WorkflowType::with('steps')->where('module', 'vendor')->find($id)
            : WorkflowType::with('steps')->where('module', 'vendor')->orderBy('name')->first();

        return $workflow && $workflow->steps->isNotEmpty() ? $workflow : null;
    }
}
