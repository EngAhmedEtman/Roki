<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimpleAccountRequest;
use App\Models\SimpleAccountBook;
use App\Models\SimpleAccountEntry;
use App\Services\Finance\SimpleAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SimpleAccountController extends Controller
{
    public function index(Request $request, SimpleAccountService $service)
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(SimpleAccountEntry::TYPES))],
            'category' => ['nullable', Rule::in(array_keys(SimpleAccountEntry::CATEGORIES))],
        ]);

        // Read balances and entries from the same snapshot during concurrent writes.
        return DB::transaction(function () use ($filters, $service) {
            $book = SimpleAccountBook::findOrFail(1);
            $rows = $book->entries()->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
                ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('type', 'expense')->where('category', $category))
                ->orderByDesc('occurred_on')->orderByDesc('id')->paginate(20)->withQueryString();

            return view('admin.simple-accounts.index', ['book' => $book, 'summary' => $service->summary($book), 'rows' => $rows, 'filters' => $filters]);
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

        return to_route('admin.simple-accounts.index')->with('success', 'تم حفظ الحركة وتحديث الأرصدة.');
    }

    public function void(SimpleAccountEntry $entry, SimpleAccountService $service)
    {
        $service->void($entry);

        return to_route('admin.simple-accounts.index')->with('success', 'تم إلغاء الحركة وتصحيح الأرصدة.');
    }
}
