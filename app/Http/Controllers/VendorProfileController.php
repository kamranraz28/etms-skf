<?php
namespace App\Http\Controllers;

use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class VendorProfileController extends Controller {
    public function show(Request $r) {
        $vendor = Vendor::where('user_id', $r->user()->id)->first();
        $pendingRequest = $vendor
            ? $vendor->pendingRequest()->with('currentStep:id,label')->first()
            : null;

        return Inertia::render('VendorProfile', [
            'vendor' => $vendor,
            'pendingRequest' => $pendingRequest,
        ]);
    }

    public function save(Request $r) {
        $data = $r->validate([
            'name' => 'required|string',
            'email' => 'required|email',
            'phone' => ['nullable', 'regex:/^\+?[0-9\s\-()]{7,20}$/'],
            'notes' => 'nullable|string',
            'bin' => 'nullable|digits:13',
            'trade_license_no' => 'nullable|string|max:50',
            'tin_no' => 'nullable|digits:12',
            'proprietor_name' => 'nullable|string|max:255',
            'nid' => ['nullable', 'regex:/^(?:\d{10}|\d{13}|\d{17})$/'],
        ], [
            'phone.regex' => 'Enter a valid phone number.',
            'bin.digits' => 'BIN must be exactly 13 digits.',
            'tin_no.digits' => 'TIN must be exactly 12 digits.',
            'nid.regex' => 'NID must be 10, 13 or 17 digits.',
        ]);
        $data['email'] = strtolower($data['email']);

        $vendor = Vendor::where('user_id', $r->user()->id)->first();

        // Staff create vendors (through the approval flow); vendors cannot self-register.
        if (! $vendor) {
            return back()->with('error', 'Your vendor profile has not been created by staff. Please contact procurement.');
        }
        if ($vendor->status !== 'pending') {
            return back()->with('error', 'Profile is locked once approved.');
        }
        if ($vendor->requests()->where('status', 'pending_approval')->exists()) {
            return back()->with('error', 'Your profile is under approval and cannot be edited.');
        }

        $vendor->update($data);

        return back()->with('success', 'Profile saved');
    }

    public function changePassword(Request $r) {
        $data = $r->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        $user = $r->user();

        if (!Hash::check($data['current_password'], $user->password)) {
            return back()->with('error', 'Current password is incorrect.');
        }

        $user->update(['password' => Hash::make($data['new_password'])]);

        return back()->with('success', 'Password changed successfully.');
    }
}
