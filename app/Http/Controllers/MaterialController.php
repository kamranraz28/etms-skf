<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\Mpn;
use Inertia\Inertia;

class MaterialController extends Controller
{
    public function index()
    {
        $materials = Material::orderBy('material_number')->limit(500)->get();
        $mpns = Mpn::orderBy('mpn_material_number')->limit(500)->get();

        return Inertia::render('Materials', [
            'materials' => $materials,
            'mpns' => $mpns,
            'stats' => [
                'materials' => Material::count(),
                'mpns' => Mpn::count(),
                'last_material_sync' => Material::max('synced_at'),
                'last_mpn_sync' => Mpn::max('synced_at'),
            ],
        ]);
    }
}
