<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndependentCustodyRequest;
use App\Models\IndependentCustodyEntry;
use App\Models\IndependentCustodyHolder;
use App\Models\SimpleAccountBook;
use App\Services\ActivityLogger;
use App\Services\Finance\IndependentCustodyService;
use App\Services\Finance\SimpleAccountService;
use App\Support\CairoDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class IndependentCustodyController extends Controller
{
    public function index(Request $request, IndependentCustodyService $service)
    {
        return view('admin.independent-custody.index', $this->data($request, $service));
    }

    public function data(Request $request, IndependentCustodyService $service)
    {
        $filters = $request->validate([
            'holder' => ['nullable', 'integer', 'exists:independent_custody_holders,id'],
            'month' => ['nullable', 'regex:/^(?:all|\d{4}-(?:0[1-9]|1[0-2]))$/D'],
            'type' => ['nullable', Rule::in(array_keys(IndependentCustodyEntry::TYPES))],
            'category' => ['nullable', Rule::in(array_keys(IndependentCustodyEntry::CATEGORIES))],
        ]);
        $filters['month'] ??= substr(CairoDate::today(), 0, 7);

        return DB::transaction(function () use ($filters, $service) {
            $choices = IndependentCustodyHolder::withBalance()->orderBy('name')->get();
            $holders = IndependentCustodyHolder::withBalance()->when($filters['holder'] ?? null, fn ($q, $holder) => $q->whereKey($holder))->orderBy('name')->paginate(10, ['*'], 'holders_page')->withQueryString();
            $rows = IndependentCustodyEntry::with(['holder', 'accountEntry'])->when($filters['holder'] ?? null, fn ($q, $holder) => $q->where('independent_custody_holder_id', $holder))
                ->when($filters['month'] !== 'all', fn ($q) => $q->whereDateBetween('occurred_on', CairoDate::monthRange($filters['month'])))
                ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('type', 'expense')->where('category', $category))
                ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(15, ['*'], 'entries_page')->withQueryString();
            $months = IndependentCustodyEntry::selectRaw('SUBSTR(occurred_on,1,7) AS month')->distinct()->pluck('month');
            $today = CarbonImmutable::parse(CairoDate::today())->startOfMonth();
            foreach (range(0, 11) as $offset) {
                $months->push($today->subMonths($offset)->format('Y-m'));
            }
            if ($filters['month'] !== 'all') {
                $months->push($filters['month']);
            }

            $book = SimpleAccountBook::findOrFail(1);
            $cash = auth()->user()->can('simple_accounts.manage') ? app(SimpleAccountService::class)->summary($book)['cash'] : null;

            return ['choices' => $choices, 'holders' => $holders, 'rows' => $rows, 'filters' => $filters, 'months' => $months->unique()->sortDesc(), 'summary' => $service->summary(isset($filters['holder']) ? (int) $filters['holder'] : null, $filters['month']), 'book' => $book, 'cash' => $cash];
        });
    }

    public function storeHolder(IndependentCustodyRequest $request, IndependentCustodyService $service)
    {
        $holder = $service->createHolder($request->validated());

        return to_route('admin.independent-custody.index', ['holder' => $holder->id, 'month' => $request->input('view_month', substr(CairoDate::today(), 0, 7))])->with('success', 'تمت إضافة صاحب العهدة.');
    }

    public function updateHolder(IndependentCustodyRequest $request, IndependentCustodyHolder $holder)
    {
        $holder->update(['name' => $request->validated('name')]);
        ActivityLogger::log('independent_custody.holder_renamed', $holder);

        return to_route('admin.independent-custody.index', ['holder' => $holder->id])->with('success', 'تم حفظ الاسم.');
    }

    public function store(IndependentCustodyRequest $request, IndependentCustodyService $service)
    {
        $entry = $service->record($request->validated());

        return to_route('admin.independent-custody.index', ['holder' => $entry->independent_custody_holder_id, 'month' => $request->input('view_month', substr(CairoDate::today(), 0, 7))])->with('success', 'تم تسجيل الحركة وتحديث المتبقي من العهدة.');
    }

    public function void(Request $request, IndependentCustodyEntry $entry, IndependentCustodyService $service)
    {
        $context = $request->validate(['view_month' => ['nullable', 'regex:/^(?:all|\d{4}-(?:0[1-9]|1[0-2]))$/D']]);
        $service->void($entry);

        return to_route('admin.independent-custody.index', ['holder' => $entry->independent_custody_holder_id, 'month' => $context['view_month'] ?? substr(CairoDate::today(), 0, 7)])->with('success', 'تم إلغاء الحركة وتصحيح العهدة.');
    }
}
