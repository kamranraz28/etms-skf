<?php
namespace App\Http\Controllers;

use App\Models\Po;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PoController extends Controller {
    public function index() {
        return Inertia::render('POs', ['pos' => Po::orderByDesc('created_at')->get()]);
    }

    public function store(Request $r) {
        $data = $r->validate([
            'po_number' => 'required|string|unique:pos,po_number',
            'vendor_erp_code' => 'required|string',
            'po_date' => 'required|date',
            'items' => 'required|array|min:1',
            'items.*.name' => 'required|string',
            'items.*.qty' => 'required|numeric|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.total_price' => 'required|numeric|min:0',
        ]);
        $data['status'] = 'new';
        Po::create($data);
        return back()->with('success', 'PO created');
    }

    public function destroy(Po $po) {
        $po->delete();
        return back()->with('success', 'PO deleted');
    }
}
