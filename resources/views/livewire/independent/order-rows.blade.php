<div class="simple-order-cards simple-order-list" data-order-layout="{{ $viewMode }}">
                    @foreach($rows as $order)
                        @php($trackingCode = \App\Support\AramexTracking::code($order->aramex_code))
                        <article wire:key="order-{{ $order->id }}-{{ $order->version }}" class="simple-order-card" data-order-id="{{ $order->id }}" data-state="{{ $order->status }}">
                            <div class="simple-list-identity">
                                <div class="simple-list-heading">@if($trackingCode)<input type="checkbox" name="orders[]" value="{{ $order->id }}" wire:model.live="selected" data-track-order aria-label="تحديد {{ $order->code }} للاستعلام">@endif<a class="cell-title" wire:navigate href="{{ route('admin.simple-orders.show', $order) }}"><small><bdi>{{ $order->code }}</bdi></small><strong>{{ $order->customer_name }}</strong></a></div>
                                <div class="simple-list-contact"><bdi>{{ $order->phone }}</bdi>@if($order->alternate_phone)<span> · </span><bdi>{{ $order->alternate_phone }}</bdi>@endif</div>
                                <div class="simple-list-dates"><span>الطلب {{ $order->created_at->timezone('Africa/Cairo')->format('d/m/Y') }}</span>@if($order->delivery_date)<span>التسليم {{ $order->delivery_date->format('d/m/Y') }}</span>@endif</div>
                                @if($order->aramex_code)<div class="simple-list-tracking">أراميكس <bdi>{{ $order->aramex_code }}</bdi></div>@endif
                                @if($order->address)<p class="simple-list-address" title="{{ $order->address }}">{{ $order->address }}</p>@endif
                                @if($order->notes)<p class="simple-list-address" title="{{ $order->notes }}">{{ $order->notes }}</p>@endif
                            </div>
                            <div class="simple-list-products">
                                <div class="simple-order-card-images">@foreach($order->items->sortByDesc(fn ($item) => (bool) $item->image_path)->take(4) as $item)<div class="simple-order-card-product">@if($item->image_path)<a href="{{ route('admin.simple-orders.items.image', [$order, $item]) }}" target="_blank" rel="noopener noreferrer" aria-label="تكبير تصميم {{ $item->title }}"><img src="{{ route('admin.simple-orders.items.image', [$order, $item]) }}" alt="{{ $item->title }}" loading="lazy" width="96" height="96"></a>@else<div class="simple-image-placeholder" aria-hidden="true"><i data-lucide="package"></i></div>@endif<div><strong>{{ $item->title }}</strong><small>{{ $item->quantity }} × <x-ui.money :cents="$item->unit_price_cents" /></small></div></div>@endforeach</div>
                                @if($order->items->count() > 4)<a class="simple-card-more" wire:navigate href="{{ route('admin.simple-orders.show', $order) }}">+ {{ $order->items->count() - 4 }} أصناف أخرى</a>@endif
                            </div>
                            <div class="simple-list-money"><div class="simple-card-total"><span>الإجمالي</span><strong><x-ui.money :cents="$order->total_cents" /></strong></div>@if($order->deposit_cents > 0)<div class="simple-card-deposit"><span>العربون</span><strong><x-ui.money :cents="$order->deposit_cents" /></strong></div>@endif<div class="simple-list-remaining"><span data-remaining-label>{{ $order->status === 'collected' ? 'تم تحصيل الباقي' : 'المتبقي' }}</span><strong><x-ui.money :cents="$order->remaining_cents" /></strong></div></div>
                            <div class="simple-list-controls">
                                @include('livewire.independent.order-status', ['order' => $order, 'listing' => true])
                                <footer><a class="btn btn-soft btn-sm" wire:navigate href="{{ route('admin.simple-orders.show', $order) }}">عرض</a>@can('simple_orders.manage')<a class="btn btn-outline btn-sm" wire:navigate href="{{ route('admin.simple-orders.edit', $order) }}">تعديل</a>@endcan @if($order->attachments->isNotEmpty())<button type="button" class="btn btn-outline btn-sm" wire:click="downloadPdfs({{ $order->id }})"><i data-lucide="download" aria-hidden="true"></i>PDF ({{ $order->attachments->count() }})</button>@endif</footer>
                                @if($trackingCode)<a class="simple-aramex-link" href="{{ \App\Support\AramexTracking::url([$trackingCode]) }}" target="_blank" rel="noopener noreferrer"><i data-lucide="truck" aria-hidden="true"></i>استعلام أراميكس<i data-lucide="external-link" aria-hidden="true"></i></a>@else<small class="simple-no-tracking">{{ $order->aramex_code ? 'عدّل كود أراميكس للاستعلام' : 'أضف كود أراميكس للاستعلام' }}</small>@endif
                            </div>
                        </article>
                    @endforeach
                </div>