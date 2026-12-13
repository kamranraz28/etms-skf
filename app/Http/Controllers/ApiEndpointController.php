<?php

namespace App\Http\Controllers;

use App\Models\ApiEndpoint;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ApiEndpointController extends Controller
{
    public function index()
    {
        $endpoints = ApiEndpoint::orderBy('name')->get();

        $stats = [
            'total' => $endpoints->count(),
            'active' => $endpoints->where('is_active', true)->count(),
            'inactive' => $endpoints->where('is_active', false)->count(),
        ];

        return Inertia::render('ApiEndpoints', compact('endpoints', 'stats'));
    }

    public function store(Request $r)
    {
        $data = $r->validate($this->rules());

        ApiEndpoint::create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return back()->with('success', 'API endpoint created.');
    }

    public function update(Request $r, ApiEndpoint $apiEndpoint)
    {
        $data = $r->validate($this->rules($apiEndpoint->id));

        if ($data['operation'] !== $apiEndpoint->operation) {
            return back()->with('error', 'The operation key cannot be changed after creation.');
        }

        $apiEndpoint->update([
            ...$data,
            'is_active' => $data['is_active'] ?? $apiEndpoint->is_active,
        ]);

        return back()->with('success', 'API endpoint updated.');
    }

    public function destroy(ApiEndpoint $apiEndpoint)
    {
        $apiEndpoint->delete();

        return back()->with('success', 'API endpoint deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?int $ignoreId = null): array
    {
        return [
            'name' => 'required|string|max:255',
            'operation' => [
                'required', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/',
                'unique:api_endpoints,operation' . ($ignoreId ? ',' . $ignoreId : ''),
            ],
            'api_name' => 'required|string|max:255',
            'dev_api_name' => 'nullable|string|max:255',
            'sender' => 'nullable|string|max:80',
            'receiver' => 'nullable|string|max:80',
            'company_id' => 'nullable|string|max:80',
            'object' => 'nullable|string|max:80',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
