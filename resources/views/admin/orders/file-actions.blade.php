<div class="order-file-actions" data-file-info>
    <a class="orders-button" href="{{ route('admin.orders.files.download', [$order, $file]) }}">تنزيل الأصل</a>
    @if($file->public_url)<button type="button" class="orders-button" data-copy-url="{{ $file->public_url }}">نسخ الرابط</button><input readonly hidden class="order-public-link" dir="ltr" value="{{ $file->public_url }}" aria-label="الرابط العام للملف {{ $file->name }}">@endif
    @can('orders.edit')<details class="order-file-manage"><summary>إدارة الملف</summary><div>
        <form action="{{ route('admin.orders.files.visibility', [$order, $file]) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="is_public" value="{{ $file->is_public ? '0' : '1' }}"><button type="submit">{{ $file->is_public ? 'إيقاف الرابط العام' : 'تفعيل رابط عام' }}</button></form>
        <form action="{{ route('admin.orders.files.archive', [$order, $file]) }}" method="POST">@csrf @method('DELETE')<button type="submit">أرشفة الملف</button></form>
    </div></details>@endcan
</div>
