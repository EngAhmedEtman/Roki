<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimpleOrderRequest;
use App\Models\SimpleOrder;
use App\Services\Orders\SimpleOrderService;
use App\Support\AramexTracking;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SimpleOrderController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.simple-orders.index', $this->data($request));
    }

    public function data(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(array_keys(SimpleOrder::STATUSES + SimpleOrder::LEGACY_STATUSES))],
            'followup' => ['nullable', Rule::in(['all', 'undelivered', 'uncollected'])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'undelivered_first', 'uncollected_first', 'delivery_soon'])],
            'view' => ['nullable', Rule::in(['rows', 'cards'])], 'per_page' => ['nullable', Rule::in([20, 50])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $view = $filters['view'] ?? $request->session()->get('simple_orders.view', 'rows');
        if (! in_array($view, ['rows', 'cards'], true)) {
            $view = 'rows';
        }
        $request->session()->put('simple_orders.view', $view);
        $filters = array_replace(['view' => $view, 'sort' => 'newest', 'followup' => 'all', 'per_page' => 20], array_filter($filters, fn ($value) => $value !== null && $value !== ''));
        $query = SimpleOrder::query();
        if ($text = $filters['q'] ?? null) {
            $id = preg_match('/^(?:SO-)?0*(\d+)$/i', $text, $match) ? (int) $match[1] : null;
            $query->where(fn ($q) => $q->where('customer_name', 'like', '%'.$text.'%')->orWhere('phone', 'like', '%'.$text.'%')->orWhere('alternate_phone', 'like', '%'.$text.'%')->orWhere('aramex_code', 'like', '%'.$text.'%')->when($id, fn ($q) => $q->orWhere('id', $id)));
        }
        foreach (['from', 'to'] as $key) {
            if (! empty($filters[$key])) {
                $boundary = CarbonImmutable::createFromFormat('!Y-m-d', $filters[$key], 'Africa/Cairo');
                $boundary = ($key === 'to' ? $boundary->addDay() : $boundary)->setTimezone(config('app.timezone'));
                $query->where('created_at', $key === 'from' ? '>=' : '<', $boundary->format('Y-m-d H:i:s'));
            }
        }
        if ($filters['followup'] === 'undelivered') {
            $query->whereIn('status', ['new', 'at_courier']);
        } elseif ($filters['followup'] === 'uncollected') {
            $query->whereIn('status', ['new', 'at_courier', 'delivered', 'collection_requested']);
        }
        $counts = (clone $query)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $query->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        match ($filters['sort']) {
            'oldest' => $query->orderBy('id'),
            'undelivered_first' => $query->orderByRaw("CASE status WHEN 'new' THEN 0 WHEN 'at_courier' THEN 1 WHEN 'delivered' THEN 2 WHEN 'collection_requested' THEN 3 WHEN 'collected' THEN 4 ELSE 5 END")->orderByDesc('id'),
            'uncollected_first' => $query->orderByRaw("CASE status WHEN 'collection_requested' THEN 0 WHEN 'delivered' THEN 1 WHEN 'at_courier' THEN 2 WHEN 'new' THEN 3 WHEN 'collected' THEN 4 ELSE 5 END")->orderByDesc('id'),
            'delivery_soon' => $query->orderByRaw('CASE WHEN delivery_date IS NULL THEN 1 ELSE 0 END')->orderBy('delivery_date')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };

        return ['rows' => $query->with(['items', 'attachments'])->paginate((int) $filters['per_page'])->appends($filters), 'filters' => $filters, 'viewMode' => $view, 'statusCounts' => $counts];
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
        try {
            $order = $service->changeStatus($simpleOrder, $data['status'], (int) $data['version']);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage(), 'errors' => $exception->errors()], 409);
            }
            throw $exception;
        }
        if ($request->expectsJson()) {
            return response()->json(['id' => $order->id, 'status' => $order->status, 'label' => $order->status_label, 'version' => $order->version, 'needs_refresh' => $order->version > (int) $data['version'] + 1]);
        }

        return back()->with('success', 'تم تحديث حالة الطلب.');
    }

    public function aramex(Request $request)
    {
        $data = $request->validate(['orders' => ['required', 'array', 'min:1', 'max:100'], 'orders.*' => ['required', 'integer', 'distinct', 'exists:simple_orders,id']]);
        $orders = SimpleOrder::whereIn('id', $data['orders'])->get(['id', 'aramex_code'])->keyBy('id');
        $groups = AramexTracking::groups(array_map(fn ($id) => $orders[$id]->aramex_code, $data['orders']));
        if (! $groups) {
            throw ValidationException::withMessages(['orders' => 'الطلبات المحددة ليس بها كود أراميكس صالح.']);
        }
        if (count($groups) === 1) {
            return redirect()->away(AramexTracking::url($groups[0]));
        }

        return view('admin.simple-orders.aramex-batches', ['groups' => $groups]);
    }
}
