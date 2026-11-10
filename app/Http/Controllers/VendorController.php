<?php

namespace App\Http\Controllers;

use App\Events\VendorCreated;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Services\TenderInvitationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class VendorController extends Controller
{
    public function index()
    {
        $vendors = Vendor::with('categories')->orderByDesc('created_at')->get();
        $categories = VendorCategory::orderBy('name')->get();
        return Inertia::render('Vendors', ['vendors' => $vendors, 'categories' => $categories]);
    }
    public function store(Request $r)
    {
        $data = $r->validate([
            'name' => 'required|string',
            'email' => 'required|email',
            'phone' => ['required', 'regex:/^\+?[0-9\s\-()]{7,20}$/'],
            'erp_code' => 'nullable|string|max:50|unique:vendors,erp_code',
            'status' => 'required|in:pending,active,inactive,blacklisted',
            'notes' => 'nullable|string',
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
        ], [
            'phone.regex' => 'Enter a valid phone number.',
        ]);
        $data['email'] = strtolower($data['email']);

        //create user if not there by this email
        $user = User::where('email', $data['email'])->first();
        if (!$user) {
            $user = User::create([
                'full_name' => $data['name'],
                'email' => $data['email'],
                'password' => bcrypt('password'),
                'role' => 'vendor',
            ]);

            UserRole::create(['user_id' => $user->id, 'role' => 'vendor']);
        }
        //create vendor with data and user_id

        // Use the manually entered ERP code, or auto-generate the next one
        $erpCode = $data['erp_code'] ?? null;
        if (! $erpCode) {
            $max = Vendor::where('erp_code', 'like', 'V%')->pluck('erp_code')
                ->map(fn ($c) => (int) preg_replace('/\D/', '', (string) $c))
                ->max();
            $erpCode = 'V' . (($max ?: 100000) + 1);
        }

        $vendor = Vendor::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'erp_code' => $erpCode,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'user_id' => $user->id,
        ]);

        $vendor->categories()->sync($data['vendor_category_ids']);

        // Late-join backfill: invite an active vendor to open tenders of these categories
        $lateInvites = TenderInvitationService::inviteVendorToOpenTenders($vendor->fresh('categories'));

        if ($vendor->wasRecentlyCreated) {
            event(new VendorCreated($vendor, 'password'));
        }
        $msg = 'Vendor created';
        if ($lateInvites > 0) {
            $msg .= " ({$lateInvites} open tender invitation(s) sent).";
        }
        return back()->with('success', $msg);
    }
    public function update(Request $r, Vendor $vendor)
    {
        $data = $r->validate([
            'name' => 'required|string',
            'email' => 'required|email',
            'phone' => ['required', 'regex:/^\+?[0-9\s\-()]{7,20}$/'],
            'erp_code' => 'nullable|string|max:50|unique:vendors,erp_code,' . $vendor->id,
            'status' => 'required|in:pending,active,inactive,blacklisted',
            'notes' => 'nullable|string',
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
        ], [
            'phone.regex' => 'Enter a valid phone number.',
        ]);
        $data['email'] = strtolower($data['email']);
        $vendor->update($data);
        $vendor->categories()->sync($data['vendor_category_ids']);
        // Late-join backfill: newly added categories or activation invite to open tenders
        $lateInvites = TenderInvitationService::inviteVendorToOpenTenders($vendor->fresh('categories'));
        $msg = 'Vendor updated';
        if ($lateInvites > 0) {
            $msg .= " ({$lateInvites} open tender invitation(s) sent).";
        }
        return back()->with('success', $msg);
    }
    public function destroy(Vendor $vendor)
    {
        $vendor->delete();
        return back()->with('success', 'Vendor deleted');
    }
}
