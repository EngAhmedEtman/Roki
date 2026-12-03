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

    public function exportCampaigns(Request $request)
    {
        $validated = $request->validate(['period' => ['sometimes', Rule::in(['today', '7d', '30d', 'all'])]]);
        $rows = $this->dashboardService->getDashboardStats($validated['period'] ?? '7d')['traffic']['reports']['campaigns'];

        return response()->streamDownload(function () use ($rows) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['الحملة', 'الإعلان', 'المصدر', 'الوسيط', 'الزيارات', 'زيارات فتحت الأسعار', 'زيارات ضغطت واتساب', 'نسبة التواصل %'], ',', '"', '');
            foreach ($rows as $row) {
                $values = [$row['label'], $row['content'] ?? '', $row['source'], $row['medium'] ?? '', $row['visits'], $row['pricing'], $row['whatsapp'], $row['whatsappRate']];
                $values = array_map(fn ($value) => is_string($value) && preg_match('/^\s*[=+\-@]/u', $value) ? "'".$value : $value, $values);
                fputcsv($stream, $values, ',', '"', '');
            }
            fclose($stream);
        }, 'campaign-report-'.now('Africa/Cairo')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
