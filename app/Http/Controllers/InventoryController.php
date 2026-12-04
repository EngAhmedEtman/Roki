<?php

namespace App\Http\Controllers;

use App\Models\LedgerTransaction;
use App\Models\PackagingTemplate;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\ActivityLogger;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseService;
use App\Support\CairoDate;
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

    /** Quantity per product (optionally for one location) in a single grouped query. */
    private function quantities(?int $location = null)
    {
        return StockMovement::when($location !== null, fn ($q) => $q->where('stock_location_id', $location))
            ->selectRaw('product_id, SUM(quantity) as qty')->groupBy('product_id')->pluck('qty', 'product_id')->map(fn ($v) => (int) $v);
    }

    public function products(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|integer', 'kind' => 'nullable|in:stock,on_demand', 'state' => 'nullable|in:low,to_buy,inactive']);
        $location = $this->location($r);
        $quantities = $this->quantities($location);
        $totals = $location === null ? $quantities : $this->quantities();
        $reserved = $location === null ? app(InventoryService::class)->reserved() : collect();
        $need = fn ($p) => InventoryService::toBuy($totals[$p->id] ?? 0, $reserved[$p->id] ?? 0);
        $all = Product::with('category')->orderByDesc('is_active')->orderBy('name')->get();
        $products = $all
            ->when($d['q'] ?? null, fn ($c, $q) => $c->filter(fn ($p) => str_contains(mb_strtolower($p->name.' '.$p->sku), mb_strtolower($q))))
            ->when($d['category'] ?? null, fn ($c, $id) => $c->where('product_category_id', (int) $id))
            ->when(($d['kind'] ?? null) === 'stock', fn ($c) => $c->where('track_stock', true))
            ->when(($d['kind'] ?? null) === 'on_demand', fn ($c) => $c->where('track_stock', false))
            ->when(($d['state'] ?? null) === 'low', fn ($c) => $c->filter(fn ($p) => $p->is_active && $p->track_stock && ($quantities[$p->id] ?? 0) <= $p->min_qty))
            ->when(($d['state'] ?? null) === 'to_buy', fn ($c) => $c->filter(fn ($p) => $need($p) > 0))
            ->when(($d['state'] ?? null) === 'inactive', fn ($c) => $c->where('is_active', false));
        $active = $all->where('is_active', true);
        $summary = [
            'count' => $active->count(),
            'value' => $active->sum(fn ($p) => max(0, $quantities[$p->id] ?? 0) * (int) $p->cost_cents),
            'low' => $active->filter(fn ($p) => $p->track_stock && ($quantities[$p->id] ?? 0) <= $p->min_qty)->count(),
            'to_buy' => $active->filter(fn ($p) => $need($p) > 0)->count(),
        ];

        return view('admin.inventory.products', [
            'products' => $products,
            'quantities' => $quantities,
            'reserved' => $reserved,
            'need' => $all->mapWithKeys(fn ($p) => [$p->id => $need($p)]),
            'summary' => $summary,
            'categories' => ProductCategory::orderBy('name')->pluck('name', 'id'),
            'templates' => PackagingTemplate::with('items')->orderBy('name')->get(),
            'productNames' => $all->pluck('name', 'id'),
        ]);
    }

    public function product(Request $r, Product $product)
    {
        $location = $this->location($r);
        $byLocation = StockMovement::where('product_id', $product->id)->when($location !== null, fn ($q) => $q->where('stock_location_id', $location))
            ->selectRaw('stock_location_id, SUM(quantity) as qty')->groupBy('stock_location_id')->pluck('qty', 'stock_location_id');
        $locations = StockLocation::when($location !== null, fn ($q) => $q->where('id', $location))->orderByDesc('is_default')->orderBy('name')->get();
        $movements = $product->movements()->with('location')->when($location !== null, fn ($q) => $q->where('stock_location_id', $location))->latest('occurred_on')->latest('id')->paginate(30);
        $purchases = \App\Models\PurchaseItem::where('product_id', $product->id)->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->select('purchase_items.*', 'purchases.occurred_on', 'suppliers.name as supplier_name')->latest('purchases.occurred_on')->latest('purchase_items.id')->limit(8)->get();

        $reserved = $location === null ? (int) (app(InventoryService::class)->reserved($product->id)[$product->id] ?? 0) : 0;
        $openOrders = $location === null ? \App\Models\CustomerOrder::whereNull('stock_deducted_at')->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'delivered', 'completed'])
            ->where(fn ($q) => $q->whereHas('items', fn ($i) => $i->where('kind', 'product')->where('product_id', $product->id))->orWhereHas('supplies', fn ($i) => $i->where('product_id', $product->id)))
            ->latest('id')->limit(20)->get() : collect();

        return view('admin.inventory.product', compact('product', 'movements', 'location', 'byLocation', 'locations', 'purchases', 'reserved', 'openOrders') + ['categories' => ProductCategory::orderBy('name')->pluck('name', 'id')]);
    }

    public function saveProduct(Request $r, ?Product $product = null)
    {
        $d = $r->validate(['name' => 'required|string|max:200', 'sku' => ['nullable', 'string', 'max:100', Rule::unique('products')->ignore($product?->id)], 'unit' => 'required|string|max:40', 'sale_price' => 'nullable|string', 'cost' => 'nullable|string', 'min_qty' => 'nullable|integer|min:0', 'track_stock' => 'required|boolean', 'is_active' => 'required|boolean', 'product_category_id' => 'nullable|exists:product_categories,id', 'notes' => 'nullable|string|max:3000']);
        $d['sale_price_cents'] = Money::parse(Money::normalize((string) ($d['sale_price'] ?? '')) ?: '0');
        $cost = Money::normalize((string) ($d['cost'] ?? ''));
        unset($d['sale_price'], $d['cost']);
        $d['min_qty'] = (int) ($d['min_qty'] ?? 0);
        if ($cost !== '') {
            // The cost price is the current price: changing it re-values the stock on hand and every later order.
            $d['cost_cents'] = Money::parse($cost);
        }
        DB::transaction(function () use ($d, $product) {
            $before = $product?->toArray();
            $product ??= new Product;
            $product->fill($d)->save();
            ActivityLogger::log('product.saved', $product, ['before' => $before, 'after' => $product->toArray()]);
        });

        return back()->with('success', 'تم حفظ الصنف.');
    }

    public function purchases(Request $r)
    {
        $d = $r->validate(['supplier_id' => 'nullable|integer', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $query = Purchase::with(['supplier', 'items.product'])
            ->when($d['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($d['from'] ?? null, fn ($q, $v) => $q->whereDate('occurred_on', '>=', $v))
            ->when($d['to'] ?? null, fn ($q, $v) => $q->whereDate('occurred_on', '<=', $v));
        $total = (int) (clone $query)->sum('total_cents');

        return view('admin.inventory.purchases', [
            'purchases' => $query->latest('occurred_on')->latest('id')->paginate(25)->withQueryString(),
            'total' => $total,
            'suppliers' => Supplier::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function purchaseCreate(Request $r)
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $quantities = $this->quantities();
        $reserved = app(InventoryService::class)->reserved();
        $toBuy = $products->map(fn ($p) => ['product' => $p, 'on_hand' => $quantities[$p->id] ?? 0, 'reserved' => $reserved[$p->id] ?? 0, 'need' => InventoryService::toBuy($quantities[$p->id] ?? 0, $reserved[$p->id] ?? 0)])->where('need', '>', 0)->values();
        $default = StockLocation::where('is_default', true)->value('id');
        $fill = $r->boolean('fill') ? $toBuy->map(fn ($row) => ['product_id' => $row['product']->id, 'quantity' => $row['need'], 'unit_cost' => Money::number((int) $row['product']->cost_cents), 'stock_location_id' => $default])->all() : [];

        return view('admin.inventory.purchase-form', [
            'toBuy' => $toBuy,
            'fill' => $fill,
            'products' => $products,
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'locations' => StockLocation::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id'),
            'quantities' => $quantities,
        ]);
    }

    public function purchaseShow(Purchase $purchase)
    {
        $purchase->load(['supplier', 'items.product']);
        $locations = StockLocation::pluck('name', 'id');
        $payments = LedgerTransaction::with('fromAccount')->where('type', 'supplier_payment')->where('idempotency_key', $purchase->idempotency_key)->get();

        return view('admin.inventory.purchase', compact('purchase', 'locations', 'payments'));
    }

    public function purchase(Request $r, PurchaseService $s)
    {
        $d = $r->validate(['supplier_id' => 'required|exists:suppliers,id', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid', 'reference' => 'nullable|string|max:100', 'paid' => 'nullable|string', 'account_id' => 'nullable|exists:accounts,id', 'items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'required|exists:products,id', 'items.*.stock_location_id' => 'nullable|exists:stock_locations,id', 'items.*.quantity' => 'required|integer|min:1|max:1000000', 'items.*.unit_cost' => 'required|string'], [], ['items.*.product_id' => 'الصنف', 'items.*.quantity' => 'الكمية', 'items.*.unit_cost' => 'سعر الوحدة', 'supplier_id' => 'المورد']);
        $paid = Money::parse(Money::normalize((string) ($d['paid'] ?? '')) ?: '0');
        if ($paid > 0 && empty($d['account_id'])) {
            throw ValidationException::withMessages(['account_id' => 'اختار الحساب اللي اتدفع منه.']);
        }
        $default = app(InventoryService::class)->defaultLocation();
        $items = array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'stock_location_id' => (int) ($i['stock_location_id'] ?? 0) ?: $default, 'quantity' => (int) $i['quantity'], 'unit_cost_cents' => Money::parse($i['unit_cost'])], array_values($d['items']));
        $purchase = $s->purchase((int) $d['supplier_id'], $items, $d['occurred_on'], $d['idempotency_key'], $paid, isset($d['account_id']) ? (int) $d['account_id'] : null, $d['reference'] ?? null);

        if ($r->boolean('add_another')) {
            return redirect()->route('admin.purchases.create')->with('success', 'تم تسجيل الفاتورة #'.$purchase->id.'. سجّل الفاتورة التالية.');
        }

        return redirect()->route('admin.purchases.show', $purchase)->with('success', 'تم تسجيل فاتورة الشراء وتحديث المخزون وسعر التكلفة.');
    }

    public function stock(Request $r)
    {
        $d = $r->validate(['product_id' => 'nullable|integer', 'stock_location_id' => 'nullable|integer', 'type' => 'nullable|string|max:30', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $movements = StockMovement::with(['product', 'location'])
            ->when($d['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))
            ->when($d['stock_location_id'] ?? null, fn ($q, $v) => $q->where('stock_location_id', $v))
            ->when($d['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($d['from'] ?? null, fn ($q, $v) => $q->whereDate('occurred_on', '>=', $v))
            ->when($d['to'] ?? null, fn ($q, $v) => $q->whereDate('occurred_on', '<=', $v))
            ->latest('occurred_on')->latest('id')->paginate(40)->withQueryString();

        return view('admin.inventory.stock', [
            'movements' => $movements,
            'products' => Product::orderBy('name')->pluck('name', 'id'),
            'locations' => StockLocation::orderByDesc('is_default')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function transferForm()
    {
        $locations = StockLocation::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();
        $balances = StockMovement::selectRaw('product_id, stock_location_id, SUM(quantity) as qty')->groupBy('product_id', 'stock_location_id')->get()
            ->groupBy('stock_location_id')->map(fn ($rows) => $rows->pluck('qty', 'product_id')->map(fn ($v) => (int) $v));

        return view('admin.inventory.transfer', ['locations' => $locations, 'products' => Product::where('is_active', true)->where('track_stock', true)->orderBy('name')->get(), 'balances' => $balances]);
    }

    public function countForm(Request $r)
    {
        $locations = StockLocation::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();
        $location = (int) $r->query('location', $locations->first()?->id);

        return view('admin.inventory.count', [
            'locations' => $locations,
            'location' => $location,
            'products' => Product::where('is_active', true)->where('track_stock', true)->with('category')->orderBy('name')->get(),
            'quantities' => $this->quantities($location),
        ]);
    }

    public function transfer(Request $r, InventoryService $s)
    {
        $r->merge(['items' => array_values(array_filter($r->input('items', []), fn ($i) => ! empty($i['product_id']) || ! empty($i['quantity'])))]);
        $d = $r->validate(['idempotency_key' => 'required|uuid', 'from' => 'required|exists:stock_locations,id', 'to' => 'required|different:from|exists:stock_locations,id', 'occurred_on' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:2000', 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.quantity' => 'required|integer|min:1|max:1000000'], [], ['from' => 'من مخزن', 'to' => 'إلى مخزن', 'reason' => 'السبب', 'items.*.product_id' => 'الصنف', 'items.*.quantity' => 'الكمية']);
        $s->transfer((int) $d['from'], (int) $d['to'], $d['items'], $d['occurred_on'], $d['reason'], $d['idempotency_key']);

        return redirect()->route('admin.stock')->with('success', 'تم تحويل المخزون.');
    }

    public function adjust(Request $r, InventoryService $s)
    {
        $r->merge(['counts' => array_filter($r->input('counts', []), fn ($v) => $v !== null && $v !== '')]);
        $d = $r->validate(['idempotency_key' => 'required|uuid', 'stock_location_id' => 'required|exists:stock_locations,id', 'occurred_on' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:2000', 'counts' => 'required|array|min:1', 'counts.*' => 'integer|min:0|max:1000000'], ['counts.required' => 'اكتب الكمية الفعلية لصنف واحد على الأقل.']);
        $s->adjust((int) $d['stock_location_id'], $d['counts'], $d['occurred_on'], $d['reason'], $d['idempotency_key']);

        return redirect()->route('admin.stock')->with('success', 'تم تسجيل الجرد وفروقاته.');
    }

    public function suppliers(PurchaseService $service)
    {
        $suppliers = Supplier::orderByDesc('is_active')->orderBy('name')->get();
        $billed = SupplierBill::selectRaw('supplier_id, SUM(amount_cents) as total')->groupBy('supplier_id')->pluck('total', 'supplier_id');
        $paid = LedgerTransaction::effective()->where('type', 'supplier_payment')->selectRaw('supplier_id, SUM(amount_cents) as total')->groupBy('supplier_id')->pluck('total', 'supplier_id');
        $balances = $suppliers->mapWithKeys(fn ($s) => [$s->id => (int) ($billed[$s->id] ?? 0) - (int) ($paid[$s->id] ?? 0)]);

        return view('admin.inventory.suppliers', compact('suppliers', 'balances', 'billed', 'paid'));
    }

    public function supplier(Request $r, Supplier $supplier)
    {
        $bills = SupplierBill::where('supplier_id', $supplier->id)->get()->map(fn ($b) => (object) ['date' => $b->occurred_on, 'id' => 'b'.$b->id, 'label' => match ($b->type) {
            'purchase' => 'فاتورة شراء #'.$b->purchase_id, 'print' => 'طباعة طلب #'.$b->customer_order_id, default => 'فاتورة'
        }, 'url' => $b->purchase_id ? route('admin.purchases.show', $b->purchase_id) : ($b->customer_order_id ? route('admin.orders.show', $b->customer_order_id) : null), 'debit' => (int) $b->amount_cents, 'credit' => 0]);
        $payments = LedgerTransaction::effective()->with('fromAccount')->where('type', 'supplier_payment')->where('supplier_id', $supplier->id)->get()
            ->map(fn ($p) => (object) ['date' => $p->occurred_on, 'id' => 'p'.$p->id, 'label' => 'دفعة من '.($p->fromAccount?->name ?? '—').($p->notes ? ' — '.$p->notes : ''), 'url' => null, 'debit' => 0, 'credit' => (int) $p->amount_cents]);
        $running = 0;
        $rows = $bills->concat($payments)->sortBy(fn ($row) => $row->date->format('Y-m-d').$row->id)->values()->map(function ($row) use (&$running) {
            $running += $row->debit - $row->credit;
            $row->balance = $running;

            return $row;
        })->reverse()->values();

        return view('admin.inventory.supplier', ['supplier' => $supplier, 'rows' => $rows, 'balance' => $running, 'billed' => $bills->sum('debit'), 'paid' => $payments->sum('credit')]);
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
        $r->merge(['items' => array_values(array_filter($r->input('items', []), fn ($i) => ! empty($i['product_id'])))]);
        $d = $r->validate(['name' => 'required|string|max:200', 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id', 'items.*.quantity' => 'required|integer|min:1'], ['items.required' => 'ضيف صنف واحد على الأقل.']);
        DB::transaction(function () use ($d) {
            $t = PackagingTemplate::create(['name' => $d['name']]);
            $t->items()->createMany($d['items']);
            ActivityLogger::log('packaging.created', $t);
        });

        return back()->with('success', 'تم حفظ قالب التغليف.');
    }

    public function category(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100']);
        ProductCategory::create($d);

        return back()->with('success', 'تم حفظ التصنيف.');
    }
}
