<?php

namespace App\Http\Controllers;

use App\Services\Reports\ReportService;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public const ABILITIES = ['daily' => 'reports.daily', 'monthly' => 'reports.profit', 'partners' => 'reports.partners', 'courier' => 'courier.view', 'inventory' => 'inventory.view_costs', 'custody' => 'custody.manage', 'suppliers' => 'suppliers.view', 'salaries' => 'salaries.pay'];

    private function data(Request $r, string $kind, ReportService $s): array
    {
        abort_unless(isset(self::ABILITIES[$kind]), 404);
        Gate::authorize(self::ABILITIES[$kind]);
        $d = $r->validate(['date' => 'nullable|date_format:Y-m-d', 'month' => 'nullable|date_format:Y-m']);

        return match ($kind) {
            'daily' => $s->daily($d['date'] ?? CairoDate::today()),'monthly' => $s->monthly($d['month'] ?? substr(CairoDate::today(), 0, 7)),default => $s->supplemental($kind, $d['month'] ?? substr(CairoDate::today(), 0, 7))
        };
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
