<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimpleOrderRequest;
use App\Models\SimpleOrder;
use App\Services\Orders\SimpleOrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SimpleOrderController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(array_keys(SimpleOrder::STATUSES + SimpleOrder::LEGACY_STATUSES))]]);
        $query = SimpleOrder::with(['items', 'attachments'])->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        if ($text = $filters['q'] ?? null) {
            $id = preg_match('/^(?:SO-)?0*(\d+)$/i', $text, $match) ? (int) $match[1] : null;
            $query->where(fn ($q) => $q->where('customer_name', 'like', '%'.$text.'%')->orWhere('phone', 'like', '%'.$text.'%')->orWhere('aramex_code', 'like', '%'.$text.'%')->when($id, fn ($q) => $q->orWhere('id', $id)));
        }

        return view('admin.simple-orders.index', ['rows' => $query->latest('id')->paginate(20)->withQueryString(), 'filters' => $filters]);
    }

    public function create(SimpleOrderService $service)
    {
        return view('admin.simple-orders.form', ['order' => new SimpleOrder, 'catalog' => $service->catalog()]);
    }

    public function edit(SimpleOrder $simpleOrder, SimpleOrderService $service)
    {
        return view('admin.simple-orders.form', ['order' => $simpleOrder->load(['items', 'attachments']), 'catalog' => $service->catalog()]);
    }

    public function store(SimpleOrderRequest $request, SimpleOrderService $service)
    {
        $order = $service->save($request->validated());

        return to_route('admin.simple-orders.show', $order)->with('success', 'تم حفظ الأوردر.');
    }

    public function update(SimpleOrderRequest $request, SimpleOrder $simpleOrder, SimpleOrderService $service)
    {
        $order = $service->save($request->validated(), $simpleOrder);

        return to_route('admin.simple-orders.show', $order)->with('success', 'تم حفظ التعديلات.');
    }

    public function show(SimpleOrder $simpleOrder)
    {
        return view('admin.simple-orders.show', ['order' => $simpleOrder->load(['items', 'attachments'])]);
    }

    public function status(Request $request, SimpleOrder $simpleOrder, SimpleOrderService $service)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(SimpleOrder::STATUSES))], 'version' => ['required', 'integer', 'min:1']]);
        $service->changeStatus($simpleOrder, $data['status'], (int) $data['version']);

        return back()->with('success', 'تم تحديث حالة الطلب.');
    }
}
