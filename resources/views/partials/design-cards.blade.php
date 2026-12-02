@forelse($designs as $design)
    @php
        $number = $contact->number;
        $displayTitle = is_numeric($design->title) ? 'تصميم '.$design->title : $design->title;
        $message = $contact->message."\nالتصميم: ".$design->title."\nكود التصميم: ".$design->id."\nرابط التصميم: ".($design->image_url ?? route('home').'#design-'.$design->id);
        $orderUrl = $contact->url($message);
        [$imageWidth, $imageHeight] = $design->image_dimensions;
    @endphp
    <article id="design-{{ $design->id }}" class="design-card" style="--design-ratio: {{ round($imageWidth / $imageHeight, 6) }}" data-design-id="{{ $design->id }}" aria-labelledby="design-title-{{ $design->id }}">
        <div class="design-visual">
            @if($design->image_url)
                @if($loop->first && request()->routeIs('home') && !request()->ajax() && (int) request('page', 1) === 1)
                    <img class="design-image is-loaded" src="{{ $design->image_url }}" alt="{{ $displayTitle }}" width="{{ $imageWidth }}" height="{{ $imageHeight }}" loading="eager" fetchpriority="high" decoding="async">
                @else
                    <img class="design-image" data-src="{{ $design->image_url }}" alt="{{ $displayTitle }}" width="{{ $imageWidth }}" height="{{ $imageHeight }}" loading="lazy" decoding="async">
                    <noscript><img src="{{ $design->image_url }}" alt="{{ $displayTitle }}" width="{{ $imageWidth }}" height="{{ $imageHeight }}" loading="lazy" decoding="async"></noscript>
                @endif
            @else
                <span class="image-placeholder">{{ $design->title }}</span>
            @endif
        </div>
        <div class="design-info">
            <div class="design-details"><h3 id="design-title-{{ $design->id }}"><svg class="design-spark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m12 2 2.5 7.5L22 12l-7.5 2.5L12 22l-2.5-7.5L2 12l7.5-2.5L12 2Z"/></svg>{{ $displayTitle }}</h3>
                @if($design->subtitle)<p>{{ $design->subtitle }}</p>@endif
            </div>
            <a class="design-whatsapp" href="{{ $orderUrl }}" @if($orderUrl !== '#contact') target="_blank" rel="noopener noreferrer" @endif data-order data-design-id="{{ $design->id }}" aria-label="{{ $number ? 'ابعت' : 'اطلب' }} {{ $displayTitle }}{{ $number ? ' على واتساب' : '' }}">
                @if($number)
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/><path d="M9 7.5c-2 2 3.5 7.5 5.5 5.5l1-1-2-1-1 1-2.5-2.5 1-1-1-2-1 1Z"/></svg>
                @endif
                اطلبه
            </a>
        </div>
    </article>
@empty
    <div class="empty-state">
        <h3>{{ request('q') ? 'مفيش تصاميم بالبحث ده' : 'تصاميم جديدة قريباً' }}</h3>
        <p>{{ request('q') ? 'جرّب اسم مناسبة تانية أو شوف كل التصاميم.' : 'تقدر تتواصل معانا وتطلب تصميم مخصوص لمناسبتك.' }}</p>
        <a class="button button-dark" href="{{ request('q') ? route('home').'#designs' : '#contact' }}">{{ request('q') ? 'كل التصاميم' : 'تواصل معانا' }}</a>
    </div>
@endforelse
