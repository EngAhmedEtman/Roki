<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\DashboardService;
use App\Services\Finance\BalanceService;
use App\Services\Reports\AttentionService;
use App\Services\Reports\ReportService;
use App\Support\CairoDate;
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
        $user = $request->user();
        $data = ['attention' => app(AttentionService::class)->forUser($user)];
        if ($user->can('dashboard.finance')) {
            $data['accounts'] = Account::where('is_active', true)->get();
            $data['balances'] = app(BalanceService::class)->allBalances();
            $data['daily'] = app(ReportService::class)->daily(CairoDate::today());
            if ($user->can('reports.profit')) {
                $data['monthly'] = app(ReportService::class)->monthly(substr(CairoDate::today(), 0, 7));
            }
        } else {
            $data['employee'] = $user->employee;
            $data['ownBalance'] = $user->employee?->account ? app(BalanceService::class)->accountBalance($user->employee->account) : 0;
        }

        $staff = $user->employee;
        if ($staff && ($staff->commission_type !== 'none' || \App\Models\CustomerOrder::where('sales_employee_id', $staff->id)->whereNotNull('commission_cents')->exists())) {
            $commissions = app(\App\Services\Orders\CommissionService::class);
            $data['myCommission'] = $commissions->position($staff) + ['label' => $staff->commissionLabel(), 'schedule' => \App\Models\Employee::COMMISSION_SCHEDULES[$staff->commission_schedule] ?? '', 'orders' => $commissions->orders($staff, 8)];
        }

        if ($user->can('orders.view')) {
            $data['recentOrders'] = \App\Models\CustomerOrder::query()
                ->when($user->restrictToOwnCustody(), fn ($q) => $q->forEmployee($user->employee?->id))
                ->latest('id')->limit(6)->get();
        }

        return response()->view('admin.dashboard', $data)->header('Cache-Control', 'private, no-store');
    }

    public function analytics(Request $request)
    {
        $validated = $request->validate(['period' => ['sometimes', Rule::in(['today', '7d', '30d', 'all'])]]);
        $data = $this->dashboardService->getDashboardStats($validated['period'] ?? '7d');

        return response()->view('admin.analytics', $data)->header('Cache-Control', 'no-store, private');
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
