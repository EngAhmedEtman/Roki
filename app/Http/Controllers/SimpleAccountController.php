<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimpleAccountRequest;
use App\Models\IndependentCustodyHolder;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Services\Finance\SimpleAccountService;
use App\Support\CairoDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SimpleAccountController extends Controller
{
    public function index(Request $request, SimpleAccountService $service)
    {
        return view('admin.simple-accounts.index', $this->data($request, $service));
    }

    public function data(Request $request, SimpleAccountService $service)
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(SimpleAccountEntry::TYPES))],
            'category' => ['nullable', Rule::in(array_keys(SimpleAccountEntry::CATEGORIES))],
            'source' => ['nullable', Rule::in(['cash', 'custody', 'courier'])],
            'month' => ['nullable', 'regex:/^(?:all|\d{4}-(?:0[1-9]|1[0-2]))$/D'],
        ]);
        $filters['month'] = $filters['month'] ?? substr(CairoDate::today(), 0, 7);

        // Read balances and entries from the same snapshot during concurrent writes.
        return DB::transaction(function () use ($filters, $service) {
            $book = SimpleAccountBook::findOrFail(1);
            $rows = $book->entries()->with('custodyEntry.holder')->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                ->when(($filters['source'] ?? '') === 'cash', fn ($q) => $q->whereIn('type', ['income', 'expense', 'custody_grant'])->where(fn ($q) => $q->whereNull('independent_custody_entry_id')->orWhere('type', 'custody_grant')))
                ->when(($filters['source'] ?? '') === 'custody', fn ($q) => $q->whereNotNull('independent_custody_entry_id')->whereIn('type', ['expense', 'custody_return']))
                ->when(($filters['source'] ?? '') === 'courier', fn ($q) => $q->whereIn('type', ['courier_due', 'courier_collection', 'courier_adjustment']))
                ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('type', 'expense')->where('category', $category))
                ->when($filters['month'] !== 'all', fn ($q) => $q->whereDateBetween('occurred_on', CairoDate::monthRange($filters['month'])))
                ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(20)->withQueryString();
            $summary = $service->summary($book);
            $period = $filters['month'] === 'all' ? $summary : $service->periodSummary($book, $filters['month']);
            $months = $book->entries()->selectRaw('SUBSTR(occurred_on, 1, 7) AS month')->distinct()->pluck('month');
            $today = CarbonImmutable::parse(CairoDate::today());
            foreach (range(0, 11) as $offset) {
                $months->push($today->startOfMonth()->subMonths($offset)->format('Y-m'));
            }
            if ($filters['month'] !== 'all') {
                $months->push($filters['month']);
            }
            $months = $months->unique()->sortDesc()->values();
            $custodyHolders = auth()->user()->can('independent_custody.manage') ? IndependentCustodyHolder::withBalance()->orderBy('name')->get() : collect();

            return compact('book', 'summary', 'period', 'rows', 'filters', 'months', 'custodyHolders');
        });
    }

    public function open(SimpleAccountRequest $request, SimpleAccountService $service)
    {
        $service->open($request->validated());

        return to_route('admin.simple-accounts.index')->with('success', 'تم حفظ أرصدة البداية. تقدر تسجّل حركاتك الآن.');
    }

    public function store(SimpleAccountRequest $request, SimpleAccountService $service)
    {
        $service->record($request->validated());

        return to_route('admin.simple-accounts.index', array_filter(['month' => $request->input('view_month')]))->with('success', 'تم حفظ الحركة وتحديث الأرصدة.');
    }

    public function adjustCourier(SimpleAccountRequest $request, SimpleAccountService $service)
    {
        $service->adjustCourier($request->validated());

        return to_route('admin.simple-accounts.index', array_filter(['month' => $request->input('view_month')]))->with('success', 'تمت تسوية مستحق شركة الشحن. الرصيد المتاح لم يتغير.');
    }

    public function void(Request $request, SimpleAccountEntry $entry, SimpleAccountService $service)
    {
        abort_if($entry->independent_custody_entry_id && ! $request->user()->can('independent_custody.manage'), 403);
        $data = $request->validate(['view_month' => ['nullable', 'regex:/^(?:all|\d{4}-(?:0[1-9]|1[0-2]))$/D']]);
        $service->void($entry);

        return to_route('admin.simple-accounts.index', array_filter(['month' => $data['view_month'] ?? null]))->with('success', 'تم إلغاء الحركة وتصحيح الأرصدة.');
    }
}
