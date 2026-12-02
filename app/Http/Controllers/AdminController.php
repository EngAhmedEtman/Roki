<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    protected $dashboardService;

    public function __construct(DashboardService $dashboardService)
    {
        $this->dashboardService = $dashboardService;
    }

    public function index(Request $request)
    {
        $validated = $request->validate(['period' => ['sometimes', Rule::in(['today', '7d', '30d', 'all'])]]);
        $data = $this->dashboardService->getDashboardStats($validated['period'] ?? '7d');

        return response()->view('admin.dashboard', $data)->header('Cache-Control', 'no-store, private');
    }
}
