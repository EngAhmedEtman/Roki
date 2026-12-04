<?php

namespace App\Http\Controllers;

use App\Models\PackagingTemplate;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    private function location(Request $r): ?int
    {
        return $r->user()->restrictToOwnCustody() ? ($r->user()->employee?->stockLocation?->id ?? 0) : null;
    }

    public function products(Request $r, InventoryService $inventory)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|integer']);
        $query = Product::query();
        if ($d['q'] ?? null) {
            $query->where('name', 'like', '%'.$d['q'].'%');
        }
        if ($d['category'] ?? null) {
            $query->where('product_category_id', $d['category']);
        }

        return view('admin.inventory.products', ['products' => $query->orderBy('name')->paginate(30), 'inventory' => $inventory, 'location' => $this->location($r)]);
    }

    public function product(Request $r, Product $product, InventoryService $inventory)
    {
        $location = $this->location($r);
        $movements = $product->movements()->with('location')->when($location !== null, fn ($q) => $q->where('stock_location_id', $location))->latest('id')->paginate(40);

        return view('admin.inventory.product', compact('product', 'inventory', 'movements', 'location'));
    }

    public function saveProduct(Request $r, ?Product $product = null)
    {
        $d = $r->validate(['name' => 'required|string|max:200', 'sku' => ['nullable', 'string', 'max:100', Rule::unique('products')->ignore($product?->id)], 'unit' => 'required|string|max:40', 'sale_price' => 'required|string', 'min_qty' => 'required|integer|min:0', 'track_stock' => 'required|boolean', 'is_active' => 'required|boolean', 'product_category_id' => 'nullable|exists:product_categories,id', 'notes' => 'nullable|string|max:3000']);
        $d['sale_price_cents'] = Money::parse($d['sale_price']);
        unset($d['sale_price']);
        DB::transaction(function () use ($d, $product) {
            if ($product && $product->movements()->exists() && (bool) $d['track_stock'] !== $product->track_stock) {
                throw ValidationException::withMessages(['track_stock' => 'لا يمكن تغيير تتبع المخزون لصنف له حركات.']);
            }
            $before = $product?->toArray();
            $product ??= new Product;
            $product->fill($d)->save();
            ActivityLogger::log('product.saved', $product, ['before' => $before, 'after' => $product->toArray()]);
        });

        return back()->with('success', 'تم حفظ المنتج.');
    }

    public function purchases()
    {
        return view('admin.inventory.purchases', ['purchases' => Purchase::with('supplier')->latest('id')->paginate(30)]);
    }

    public function purchase(Request $r, PurchaseService $s)
    {
        $d = $r->validate(['supplier_id' => 'required|exists:suppliers,id', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid', 'reference' => 'nullable|string|max:100', 'paid' => 'required|string', 'account_id' => 'nullable|exists:accounts,id', 'items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'required|exists:products,id', 'items.*.stock_location_id' => 'required|exists:stock_locations,id', 'items.*.quantity' => 'required|integer|min:1|max:1000000', 'items.*.unit_cost' => 'required|string']);
        $items = array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'stock_location_id' => (int) $i['stock_location_id'], 'quantity' => (int) $i['quantity'], 'unit_cost_cents' => Money::parse($i['unit_cost'])], $d['items']);
        $s->purchase((int) $d['supplier_id'], $items, $d['occurred_on'], $d['idempotency_key'], Money::parse($d['paid']), isset($d['account_id']) ? (int) $d['account_id'] : null, $d['reference'] ?? null);

        return back()->with('success', 'تم تسجيل المشتريات والمخزون وحساب المورد.');
    }

    public function stock()
    {
        return view('admin.inventory.stock', ['movements' => StockMovement::with(['product', 'location'])->latest('id')->paginate(40)]);
    }

    public function transfer(Request $r, InventoryService $s)
    {
        $d = $r->validate(['idempotency_key' => 'required|uuid', 'from' => 'required|exists:stock_locations,id', 'to' => 'required|exists:stock_locations,id', 'occurred_on' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:2000', 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.quantity' => 'required|integer|min:1|max:1000000']);
        $s->transfer((int) $d['from'], (int) $d['to'], $d['items'], $d['occurred_on'], $d['reason'], $d['idempotency_key']);

        return back()->with('success', 'تم تحويل المخزون.');
    }

    public function adjust(Request $r, InventoryService $s)
    {
        $r->merge(['counts' => array_filter($r->input('counts', []), fn ($v) => $v !== null && $v !== '')]);
        $d = $r->validate(['idempotency_key' => 'required|uuid', 'stock_location_id' => 'required|exists:stock_locations,id', 'occurred_on' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:2000', 'counts' => 'required|array|min:1', 'counts.*' => 'integer|min:0|max:1000000']);
        $s->adjust((int) $d['stock_location_id'], $d['counts'], $d['occurred_on'], $d['reason'], $d['idempotency_key']);

        return back()->with('success', 'تم تسجيل الجرد.');
    }

    public function suppliers(PurchaseService $service)
    {
        return view('admin.inventory.suppliers', ['suppliers' => Supplier::all(), 'service' => $service]);
    }

    public function saveSupplier(Request $r, ?Supplier $supplier = null)
    {
        $d = $r->validate(['name' => 'required|string|max:200', 'phone' => 'nullable|string|max:30', 'type' => 'required|in:goods,print,other', 'is_active' => 'required|boolean', 'notes' => 'nullable|string|max:2000']);
        $supplier ??= new Supplier;
        $supplier->fill($d)->save();
        ActivityLogger::log('supplier.saved', $supplier);

        return back()->with('success', 'تم حفظ المورد.');
    }

    public function template(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:200', 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.quantity' => 'required|integer|min:1']);
        DB::transaction(function () use ($d) {
            $t = PackagingTemplate::create(['name' => $d['name']]);
            $t->items()->createMany($d['items']);
            ActivityLogger::log('packaging.created', $t);
        });

        return back()->with('success', 'تم حفظ القالب.');
    }

    public function category(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100']);
        ProductCategory::create($d);

        return back()->with('success', 'تم حفظ التصنيف.');
    }
}
