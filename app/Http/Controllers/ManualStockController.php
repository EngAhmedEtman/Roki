<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManualStockRequest;
use App\Models\ManualStockItem;
use App\Models\ManualStockMovement;
use App\Services\ActivityLogger;
use App\Services\Inventory\ManualStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManualStockController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'availability' => ['nullable', Rule::in(['available', 'empty'])], 'item' => ['nullable', 'integer', 'exists:manual_stock_items,id']]);

        return DB::transaction(function () use ($filters) {
            $items = ManualStockItem::query()->when($filters['q'] ?? null, fn ($q, $text) => $q->where('name', 'like', '%'.$text.'%'))
                ->when($filters['availability'] ?? null, fn ($q, $availability) => $availability === 'empty' ? $q->where('quantity_milli', 0) : $q->where('quantity_milli', '>', 0))
                ->orderBy('name')->paginate(15, ['*'], 'items_page')->withQueryString();
            $movements = ManualStockMovement::with('item')->when($filters['item'] ?? null, fn ($q, $item) => $q->where('manual_stock_item_id', $item))->latest('id')->paginate(15, ['*'], 'movements_page')->withQueryString();

            return view('admin.manual-stock.index', [
                'items' => $items, 'movements' => $movements, 'filters' => $filters,
                'choices' => ManualStockItem::orderBy('name')->get(['id', 'name', 'unit', 'quantity_milli']),
                'counts' => ['all' => ManualStockItem::count(), 'available' => ManualStockItem::where('quantity_milli', '>', 0)->count(), 'empty' => ManualStockItem::where('quantity_milli', 0)->count()],
            ]);
        });
    }

    public function store(ManualStockRequest $request, ManualStockService $service)
    {
        $service->create($request->validated());

        return to_route('admin.manual-stock.index')->with('success', 'تمت إضافة المنتج للستوك اليدوي.');
    }

    public function update(ManualStockRequest $request, ManualStockItem $item)
    {
        DB::transaction(function () use ($request, $item) {
            ManualStockItem::whereKey($item->id)->increment('revision');
            $item = $item->fresh();
            if ($item->unit !== $request->validated('unit') && $item->movements()->exists()) {
                throw ValidationException::withMessages(['unit' => 'المنتج له حركات؛ لا يمكن تغيير وحدة القياس حتى تظل الكميات السابقة واضحة.']);
            }
            $item->update(collect($request->validated())->only(['name', 'unit'])->all());
            ActivityLogger::log('manual_stock.updated', $item);
        }, 5);

        return to_route('admin.manual-stock.index')->with('success', 'تم حفظ بيانات المنتج.');
    }

    public function move(ManualStockRequest $request, ManualStockService $service)
    {
        $service->move($request->validated());

        return to_route('admin.manual-stock.index')->with('success', 'تم تسجيل الحركة وتحديث كمية المنتج.');
    }
}
