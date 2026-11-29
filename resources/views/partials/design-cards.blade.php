@forelse($designs as $design)
    @php
        $number = preg_replace('/\D/', '', $settings['whatsapp_number'] ?? '');
        $displayTitle = is_numeric($design->title) ? 'تصميم '.$design->title : $design->title;
        $message = ($settings['whatsapp_message'] ?? 'مرحباً، أريد طلب التصميم')."\n".$design->title."\nكود التصميم: ".$design->id."\n".($design->image_url ?? '');
        $orderUrl = $number ? 'https://wa.me/'.$number.'?text='.rawurlencode($message) : ($settings['contact_page_url'] ?? '#contact');
    @endphp
    <article class="design-card" data-design-id="{{ $design->id }}">
        <button type="button" class="design-preview" data-preview data-title="{{ $displayTitle }}" data-subtitle="{{ $design->subtitle }}" data-image="{{ $design->image_url }}" data-order-url="{{ $orderUrl }}" aria-label="معاينة {{ $displayTitle }}">
            @if($design->image_url)
                <img src="{{ $design->image_url }}" alt="{{ $design->title }}" width="600" height="800" loading="{{ $loop->index < 2 && request('page', 1) == 1 ? 'eager' : 'lazy' }}" decoding="async">
            @else
                <span class="image-placeholder">{{ $design->title }}</span>
            @endif
            <span class="preview-label">معاينة التصميم ↗</span>
            <span class="design-code">#{{ $design->id }}</span>
        </button>
        <div class="design-info">
            <h3>{{ $displayTitle }}</h3>
            @if($design->subtitle)<p>{{ $design->subtitle }}</p>@endif
            <a class="card-order" href="{{ $orderUrl }}" @if($number || !empty($settings['contact_page_url'])) target="_blank" rel="noopener noreferrer" @endif data-order data-design-id="{{ $design->id }}">اطلب التصميم <span aria-hidden="true">↗</span></a>
        </div>
    </article>
@empty
    <div class="empty-state">
        <h3>{{ request('q') ? 'مفيش تصاميم بالبحث ده' : 'تصاميم جديدة قريباً' }}</h3>
        <p>{{ request('q') ? 'جرّب اسم مناسبة تانية أو شوف كل التصاميم.' : 'تقدر تتواصل معانا وتطلب تصميم مخصوص لمناسبتك.' }}</p>
        <a class="button button-dark" href="{{ request('q') ? route('home').'#designs' : '#contact' }}">{{ request('q') ? 'كل التصاميم' : 'تواصل معانا' }}</a>
    </div>
@endforelse
@if($designs->total() > 0 && !$designs->hasMorePages() && $designs->total() % 2 === 1)
    @php
        $number = preg_replace('/\D/', '', $settings['whatsapp_number'] ?? '');
        $customUrl = $number ? 'https://wa.me/'.$number.'?text='.rawurlencode('مرحباً، عندي فكرة وعاوز تصميم مخصوص لمناسبتي') : ($settings['contact_page_url'] ?? '#contact');
    @endphp
    <article class="design-card custom-design-card">
        <span class="custom-star" aria-hidden="true">✳</span>
        <p class="eyebrow">تفاصيل تشبهك</p>
        <h3>فكرتك<br>مش هنا؟</h3>
        <p>نصمّمها سوا، على ذوقك.</p>
        <a class="card-order" href="{{ $customUrl }}" @if($customUrl !== '#contact') target="_blank" rel="noopener noreferrer" @endif data-order>اطلب تصميم مخصوص <span aria-hidden="true">↗</span></a>
    </article>
@endif
