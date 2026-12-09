<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManualStockRequest;
use App\Models\ManualStockItem;
use App\Models\ManualStockMovement;
use App\Services\IndependentMediaService;
use App\Services\Inventory\ManualStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ManualStockController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.manual-stock.index', $this->data($request));
    }

    public function data(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'availability' => ['nullable', Rule::in(['available', 'empty'])], 'item' => ['nullable', 'integer', 'exists:manual_stock_items,id']]);

        return DB::transaction(function () use ($filters) {
            $items = ManualStockItem::query()->when($filters['q'] ?? null, fn ($q, $text) => $q->where('name', 'like', '%'.$text.'%'))
                ->when($filters['item'] ?? null, fn ($q, $item) => $q->whereKey($item))
                ->when($filters['availability'] ?? null, fn ($q, $availability) => $availability === 'empty' ? $q->where('quantity_milli', 0) : $q->where('quantity_milli', '>', 0))
                ->orderBy('name')->paginate(15, ['*'], 'items_page')->withQueryString();
            $movements = ManualStockMovement::with('item')->when($filters['item'] ?? null, fn ($q, $item) => $q->where('manual_stock_item_id', $item))
                ->when($filters['q'] ?? null, fn ($q, $text) => $q->whereHas('item', fn ($q) => $q->where('name', 'like', '%'.$text.'%')))
                ->when($filters['availability'] ?? null, fn ($q, $availability) => $q->whereHas('item', fn ($q) => $availability === 'empty' ? $q->where('quantity_milli', 0) : $q->where('quantity_milli', '>', 0)))
                ->latest('id')->paginate(15, ['*'], 'movements_page')->withQueryString();

            return [
                'items' => $items, 'movements' => $movements, 'filters' => $filters,
                'choices' => ManualStockItem::orderBy('name')->get(['id', 'name', 'unit', 'quantity_milli']),
                'counts' => ['all' => ManualStockItem::count(), 'available' => ManualStockItem::where('quantity_milli', '>', 0)->count(), 'empty' => ManualStockItem::where('quantity_milli', 0)->count()],
            ];
        });
    }

    public function store(ManualStockRequest $request, ManualStockService $service)
    {
        $service->create($request->validated());

        return to_route('admin.manual-stock.index')->with('success', 'تمت إضافة المنتج للستوك اليدوي.');
    }

    public function update(ManualStockRequest $request, ManualStockItem $item, ManualStockService $service)
    {
        $service->update($item, $request->validated());

        return to_route('admin.manual-stock.index')->with('success', 'تم حفظ بيانات المنتج.');
    }

    public function image(ManualStockItem $item, IndependentMediaService $media)
    {
        return $media->image($item->image_path);
    }

    public function move(ManualStockRequest $request, ManualStockService $service)
    {
        $service->move($request->validated());

        return to_route('admin.manual-stock.index')->with('success', 'تم تسجيل الحركة وتحديث كمية المنتج.');
    }
}
