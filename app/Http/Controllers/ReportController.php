<?php

namespace App\Http\Controllers;

use App\Services\Reports\ReportService;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public const ABILITIES = ['orders' => 'reports.profit', 'daily' => 'reports.daily', 'monthly' => 'reports.profit', 'forecast' => 'reports.profit', 'partners' => 'reports.partners', 'courier' => 'courier.view', 'inventory' => 'inventory.view_costs', 'custody' => 'custody.manage', 'suppliers' => 'suppliers.view', 'salaries' => 'salaries.pay'];

    private function data(Request $r, string $kind, ReportService $s): array
    {
        abort_unless(isset(self::ABILITIES[$kind]), 404);
        Gate::authorize(self::ABILITIES[$kind]);
        $d = $r->validate(['date' => 'nullable|date_format:Y-m-d', 'month' => 'nullable|date_format:Y-m', 'courier' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'], 'expenses' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'], 'scope' => 'nullable|in:period,all,last,orders', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'last' => 'nullable|integer|min:1|max:1000', 'orders' => 'nullable|string|max:2000', 'include_open' => 'nullable|boolean']);

        return match ($kind) {
            'orders' => $s->ordersProfit($d),'daily' => $s->daily($d['date'] ?? CairoDate::today()),'monthly' => $s->monthly($d['month'] ?? substr(CairoDate::today(), 0, 7)),'forecast' => $s->forecast($d['month'] ?? substr(CairoDate::today(), 0, 7), isset($d['courier']) ? Money::parse($d['courier']) : null, isset($d['expenses']) ? Money::parse($d['expenses']) : 0),default => $s->supplemental($kind, $d['month'] ?? substr(CairoDate::today(), 0, 7))
        };
    }

    /** One place to pick a report; each report opens on its own page. */
    public const CATALOG = [
        'orders' => ['أرباح الأوردرات', 'ربح كل أوردر وإجمالي ربحك: في فترة تختارها، أو كل الأوردرات، أو آخر كام أوردر، أو أوردرات بعينها.', 'receipt', 'success'],
        'daily' => ['التقرير اليومي', 'الداخل والخارج من كل حساب في يوم، والطلبات الجديدة والمسلمة.', 'calendar-days', 'info'],
        'monthly' => ['الأرباح والخسائر', 'مبيعات الشهر وتكلفتها والمصروفات وصافي الربح ونصيب الشركاء.', 'chart-column', 'success'],
        'forecast' => ['لو كل حاجة اتنفذت', 'لو كل الأوردرات المفتوحة اتسلمت واتحصلت: هتبقى كسبان ولا خسران، وهيبقى معاك كام فلوس.', 'telescope', 'violet'],
        'partners' => ['تقرير الشركاء', 'مساهمات ومسحوبات كل شريك والتسوية بينكم.', 'chart-pie', 'primary'],
        'courier' => ['تقرير أراميكس', 'الفلوس اللي مع أراميكس وأعمارها والتسويات والعمولات.', 'truck', 'warning'],
        'inventory' => ['تقرير المخزون', 'الكميات وقيمتها بسعر التكلفة الحالي والاستهلاك.', 'warehouse', 'neutral'],
        'custody' => ['تقرير العهد', 'عهدة كل موظف من فلوس وبضاعة والجرد.', 'briefcase', 'neutral'],
        'suppliers' => ['تقرير الموردين', 'المشتريات والمدفوع والمتبقي لكل مورد.', 'store', 'neutral'],
        'salaries' => ['تقرير الرواتب', 'الرواتب والسلف والعمولات لكل موظف.', 'id-card', 'neutral'],
    ];

    public function index(Request $r)
    {
        $reports = collect(self::CATALOG)->filter(fn ($item, $kind) => $r->user()->can(self::ABILITIES[$kind]));

        return view('admin.reports.index', compact('reports'));
    }

    public function show(Request $r, ReportService $s)
    {
        $kind = $r->route('kind') ?? last(explode('.', $r->route()->getName()));
        $report = $this->data($r, $kind, $s);

        return view('admin.reports.show', compact('report', 'kind'));
    }

    public function export(Request $r, string $kind, ReportService $s)
    {
        $report = $this->data($r, $kind, $s);

        return response()->streamDownload(function () use ($report) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            $write = function (array $row) use ($f) {
                fputcsv($f, array_map(fn ($v) => is_string($v) && preg_match('/^\s*[=+\-@]/u', $v) ? "'".$v : $v, $row), ',', '"', '');
            };
            $write([$report['title'], $report['period']]);
            foreach ($report['summary'] as $key => $value) {
                $write([$key, in_array($key, $report['money_summary'], true) ? Money::number($value) : $value]);
            }
            foreach ($report['sections'] as $title => $rows) {
                $write([]);
                $write([$title]);
                if (! $rows) {
                    continue;
                }
                $write(array_keys($rows[0]));
                foreach ($rows as $row) {
                    $write(array_map(fn ($key, $v) => in_array($key, $report['money_columns'], true) ? Money::number((int) $v) : $v, array_keys($row), array_values($row)));
                }
            }fclose($f);
        }, 'roki-'.$kind.'-'.$report['period'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
