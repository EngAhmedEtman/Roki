<form method="post" action="{{ route('admin.simple-orders.status', $order) }}" class="simple-order-status" data-simple-status-form data-order-status="{{ $order->status }}" data-no-lock>
    @csrf
    <input type="hidden" name="version" value="{{ $order->version }}">
    <label for="simple-status-{{ $order->id }}">الحالة</label>
    <select name="status" id="simple-status-{{ $order->id }}" aria-label="حالة {{ $order->code }}" required>
        @if(!isset(\App\Models\SimpleOrder::STATUSES[$order->status]))<option value="{{ $order->status }}" selected disabled>{{ $order->status_label }}</option>@endif
        @foreach(\App\Models\SimpleOrder::STATUSES as $key => $label)<option value="{{ $key }}" @selected($order->status === $key)>{{ $label }}</option>@endforeach
    </select>
    <button type="submit" class="btn btn-soft btn-sm">تحديث</button>
</form>
