@forelse($designs as $design)
    @php
        $number = preg_replace('/\D/', '', $settings['whatsapp_number'] ?? '');
        $displayTitle = is_numeric($design->title) ? 'تصميم '.$design->title : $design->title;
        $message = ($settings['whatsapp_message'] ?? 'مرحباً، أريد طلب التصميم')."\nالتصميم: ".$design->title."\nكود التصميم: ".$design->id."\nرابط التصميم: ".($design->image_url ?? route('home').'#design-'.$design->id);
        $orderUrl = $number ? 'https://wa.me/'.$number.'?text='.rawurlencode($message) : ($settings['contact_page_url'] ?? '#contact');
    @endphp
    <article id="design-{{ $design->id }}" class="design-card" data-design-id="{{ $design->id }}" aria-labelledby="design-title-{{ $design->id }}">
        <div class="design-visual">
            @if($design->image_url)
                <img src="{{ $design->image_url }}" alt="{{ $displayTitle }}" width="600" height="800" loading="{{ $loop->index < 2 && request('page', 1) == 1 ? 'eager' : 'lazy' }}" decoding="async">
            @else
                <span class="image-placeholder">{{ $design->title }}</span>
            @endif
            <a class="design-whatsapp" href="{{ $orderUrl }}" @if($number || !empty($settings['contact_page_url'])) target="_blank" rel="noopener noreferrer" @endif data-order data-design-id="{{ $design->id }}" aria-label="{{ $number ? 'ابعت' : 'اطلب' }} {{ $displayTitle }}{{ $number ? ' على واتساب' : '' }}">
                @if($number)
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/><path d="M9 7.5c-2 2 3.5 7.5 5.5 5.5l1-1-2-1-1 1-2.5-2.5 1-1-1-2-1 1Z"/></svg>
                @endif
                {{ $number ? 'ابعت التصميم على واتساب' : 'اطلب التصميم' }}
                <span aria-hidden="true">↗</span>
            </a>
        </div>
        <div class="design-info">
            <div><h3 id="design-title-{{ $design->id }}">{{ $displayTitle }}</h3>
                @if($design->subtitle)<p>{{ $design->subtitle }}</p>@endif
            </div>
            <span class="design-code">#{{ $design->id }}</span>
        </div>
    </article>
@empty
    <div class="empty-state">
        <h3>{{ request('q') ? 'مفيش تصاميم بالبحث ده' : 'تصاميم جديدة قريباً' }}</h3>
        <p>{{ request('q') ? 'جرّب اسم مناسبة تانية أو شوف كل التصاميم.' : 'تقدر تتواصل معانا وتطلب تصميم مخصوص لمناسبتك.' }}</p>
        <a class="button button-dark" href="{{ request('q') ? route('home').'#designs' : '#contact' }}">{{ request('q') ? 'كل التصاميم' : 'تواصل معانا' }}</a>
    </div>
@endforelse
