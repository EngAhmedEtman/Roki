<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerOrderRequest;
use App\Models\CustomerOrder;
use App\Models\Design;
use App\Models\Setting;
use App\Services\CustomerOrderService;
use App\Support\FavorPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerOrderController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in(array_keys(CustomerOrder::STATUSES))], 'archived' => 'nullable|boolean', 'overdue' => 'nullable|boolean', 'payment_status' => ['nullable', Rule::in(array_keys(CustomerOrder::PAYMENT_STATUSES))], 'source' => ['nullable', Rule::in(array_keys(CustomerOrder::SOURCES))], 'delivery_method' => 'nullable|in:aramex,employee,pickup', 'sales_employee_id' => 'nullable|integer', 'no_courier_cost' => 'nullable|boolean', 'no_cost' => 'nullable|boolean']);
        $query = CustomerOrder::query();
        if ($request->user()->restrictToOwnCustody()) {
            $query->forEmployee($request->user()->employee?->id);
        }
        if ($request->boolean('archived')) {
            $query->onlyTrashed();
        }
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        if ($request->boolean('overdue')) {
            $query->whereDate('delivery_date', '<', today('Africa/Cairo'))->whereNotIn('status', ['delivered', 'completed', 'cancelled']);
        }
        if ($search = trim($filters['q'] ?? '')) {
            $id = preg_match('/^(?:ROK-)?0*(\d+)$/i', $search, $match) ? (int) $match[1] : null;
            $query->where(function ($query) use ($search, $id) {
                $query->where('customer_name', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')->orWhere('alternate_phone', 'like', '%'.$search.'%')->orWhere('aramex_code', 'like', '%'.$search.'%');
                if ($id) {
                    $query->orWhere('id', $id);
                }
            });
        }
        if ($request->boolean('no_cost') && $request->user()->can('orders.view_costs')) {
            $query->missingItemCost();
        }
        if ($request->boolean('no_courier_cost') && $request->user()->can('orders.view_costs')) {
            $query->missingCourierCost();
        }
        if (($filters['sales_employee_id'] ?? null) && $request->user()->can('employees.view')) {
            $query->where('sales_employee_id', $filters['sales_employee_id']);
        }
        foreach (['payment_status', 'source', 'delivery_method'] as $field) {
            if ($filters[$field] ?? null) {
                $query->where($field, $filters[$field]);
            }
        }
        $orders = $query->with('items')->latest('id')->paginate(15)->withQueryString();
        $scope = CustomerOrder::query();
        if ($request->user()->restrictToOwnCustody()) {
            $scope->forEmployee($request->user()->employee?->id);
        }
        $stats = ['active' => (clone $scope)->whereNotIn('status', ['delivered', 'completed', 'cancelled'])->count(), 'today' => (clone $scope)->whereDate('delivery_date', today('Africa/Cairo'))->whereNotIn('status', ['delivered', 'completed', 'cancelled'])->count(), 'balance' => (int) (clone $scope)->where('status', '!=', 'cancelled')->selectRaw('COALESCE(SUM(total_cents-paid_cents),0) AS balance')->value('balance'), 'courier' => (int) (clone $scope)->where('payment_status', 'with_courier')->count()];

        return response()->view('admin.orders.index', compact('orders', 'filters', 'stats'))->header('Cache-Control', 'private, no-store');
    }

    public function create()
    {
        return $this->form(new CustomerOrder(['status' => 'new']));
    }

    public function edit(CustomerOrder $order)
    {
        return $this->form($order);
    }

    private function form(CustomerOrder $order)
    {
        $order->load(['items', 'attachments' => fn ($query) => $query->latest()]);
        $designs = Design::with('media')->ordered()->get();
        $pricing = FavorPricing::fromSettings(Setting::pluck('value', 'key')->all());

        return response()->view('admin.orders.form', compact('order', 'designs', 'pricing'))->header('Cache-Control', 'private, no-store');
    }

    public function store(CustomerOrderRequest $request, CustomerOrderService $service)
    {
        $order = $service->save($request->validated(), $request->user()->id);

        return redirect()->route('admin.orders.show', $order)->with('success', 'تم حفظ الطلب وكل مرفقاته.');
    }

    public function update(CustomerOrderRequest $request, CustomerOrder $order, CustomerOrderService $service)
    {
        $service->save($request->validated(), $request->user()->id, $order);

        return redirect()->route('admin.orders.show', $order)->with('success', 'تم تحديث الطلب وحفظ نسخة من التعديلات.');
    }

    public function show(CustomerOrder $order)
    {
        $order->load(['items', 'attachments' => fn ($query) => $query->withTrashed()->latest(), 'revisions.user']);

        return response()->view('admin.orders.show', compact('order'))->header('Cache-Control', 'private, no-store');
    }

    public function destroy(CustomerOrder $order, Request $request, CustomerOrderService $service)
    {
        DB::transaction(function () use ($order, $request, $service) {
            $locked = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $locked->increment('version');
            $locked->delete();
            $service->revision($locked, $request->user()->id, 'أرشفة الطلب');
        });

        return redirect()->route('admin.orders.index')->with('success', 'تمت أرشفة الطلب. يمكنك استرجاعه من الأرشيف.');
    }

    public function restore(int $id, Request $request, CustomerOrderService $service)
    {
        $order = DB::transaction(function () use ($id, $request, $service) {
            $order = CustomerOrder::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $order->restore();
            $order->increment('version');
            $service->revision($order, $request->user()->id, 'استرجاع الطلب');

            return $order;
        });

        return redirect()->route('admin.orders.show', $order)->with('success', 'تم استرجاع الطلب.');
    }
}
