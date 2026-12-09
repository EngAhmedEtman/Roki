<div class="iw-workspace" data-independent-editor>
    <x-independent.navigation active="orders" />
    @if($errors->any())<div class="iw-errors" role="alert" wire:key="order-editor-errors"><strong>راجع البيانات:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div wire:ignore wire:key="order-editor-fields">@include('admin.simple-orders.editor-fields')@include('admin.simple-orders.line-editor')</div>
</div>
