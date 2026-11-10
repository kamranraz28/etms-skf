<?php

namespace App\Http\Controllers;

use App\Models\IntegrationLog;
use Inertia\Inertia;

class IntegrationLogController extends Controller
{
    public function index()
    {
        return Inertia::render('IntegrationLog', [
            'logs' => IntegrationLog::orderByDesc('created_at')->limit(500)->get(),
            'stats' => [
                'total' => IntegrationLog::count(),
                'success' => IntegrationLog::where('status', 'success')->count(),
                'failed' => IntegrationLog::where('status', 'failed')->count(),
                'partial' => IntegrationLog::where('status', 'partial')->count(),
            ],
        ]);
    }
}
