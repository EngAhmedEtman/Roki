<nav class="floating-actions" aria-label="تواصل وحساب الأسعار">
    <a class="floating-action floating-whatsapp" href="{{ $contactUrl }}" @if($contactUrl !== '#contact') target="_blank" rel="noopener noreferrer" @endif data-order aria-label="تواصل على واتساب">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/><path d="M9 7.5c-2 2 3.5 7.5 5.5 5.5l1-1-2-1-1 1-2.5-2.5 1-1-1-2-1 1Z"/></svg>
    </a>
    <button class="floating-action floating-pricing" type="button" data-open-pricing aria-haspopup="dialog" aria-controls="pricing-dialog" aria-label="افتح حاسبة الأسعار">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 7h6M9 11h6M9 15h2m3 0h1"/></svg>
        <span class="pricing-icon-label">الأسعار</span>
        <span class="pricing-prompt" aria-hidden="true">احسب سعر طلبك <span>←</span></span>
    </button>
</nav>

<dialog id="pricing-dialog" class="pricing-dialog" aria-labelledby="pricing-heading" data-pricing-config="{{ json_encode($pricing, JSON_UNESCAPED_UNICODE) }}" data-whatsapp="{{ $waNumber }}">
    @php
        $minimumQuantity = $pricing['minimumQuantity'];
        $quantityPresets = collect([50, 100, 200, 300])->filter(fn ($quantity) => $quantity >= $minimumQuantity)->values();
        $defaultQuantity = $quantityPresets->first() ?? $minimumQuantity;
    @endphp
    <div class="pricing-header">
        <div><p class="eyebrow">توزيعة على ذوقك</p><h2 id="pricing-heading">احسب سعر فرحتك</h2><p>اختار الكمية والتفاصيل، وشوف الحساب لحظياً.</p></div>
        <button type="button" class="pricing-close" data-close-pricing aria-label="إغلاق حاسبة الأسعار"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
    </div>
    <div class="pricing-layout">
        <form id="pricing-form" class="pricing-options" novalidate>
            <fieldset>
                <legend>محتاج كام كارت؟</legend>
                <div class="quantity-presets">
                    @foreach($quantityPresets as $quantity)
                        <label class="quantity-choice"><input type="radio" name="quantity_preset" value="{{ $quantity }}" @checked($quantity === $defaultQuantity)><span>{{ $quantity }}</span></label>
                    @endforeach
                    <label class="quantity-choice custom-choice"><input type="radio" name="quantity_preset" value="custom" @checked($quantityPresets->isEmpty())><span>كمية تانية</span></label>
                </div>
                <div id="custom-quantity-field" class="custom-quantity" @if($quantityPresets->isNotEmpty()) hidden @endif>
                    <label for="pricing-quantity">اكتب العدد اللي محتاجه</label>
                    <input id="pricing-quantity" type="number" min="{{ $minimumQuantity }}" step="1" inputmode="numeric" value="{{ $defaultQuantity }}" aria-describedby="quantity-error quantity-hint" @disabled($quantityPresets->isNotEmpty())>
                    <p id="quantity-error" class="pricing-error" hidden>أقل كمية {{ $minimumQuantity }} كارت. اكتب عدد صحيح بدون كسور.</p>
                </div>
                @if($pricing['tiers'])<p id="quantity-hint" class="quantity-hint">أقل كمية {{ $minimumQuantity }} كارت، وأي كمية أكبر من آخر شريحة بنفس سعر الكارت فيها.</p>@endif
                <div id="quantity-upgrade" class="quantity-upgrade" hidden><div><strong>كمّل فرحتك بكمية أوفر</strong><p id="quantity-upgrade-text"></p></div><button type="button" id="quantity-upgrade-button"></button></div>
            </fieldset>
            <fieldset>
                <legend>تحب الكارت إزاي؟</legend>
                <div class="card-type-options">
                    <label class="type-choice"><input type="radio" name="card_type" value="empty" checked><span><strong>كارت فارغ</strong><small>الكارت المطبوع من غير شوكولاتة</small></span></label>
                    <label class="type-choice"><input type="radio" name="card_type" value="chocolate"><span><strong>كارت بشوكولاتة</strong><small>توزيعة حلوة لفرحتك</small></span></label>
                </div>
            </fieldset>
            <fieldset>
                <legend>كمّل تفاصيل التوزيعة</legend>
                @foreach(\App\Support\FavorPricing::COMPONENTS as $component => $label)
                    @continue($component === 'card')
                    <label class="addon-choice" for="addon-{{ $component }}">
                        <input id="addon-{{ $component }}" type="checkbox" name="{{ $component }}" @disabled($component === 'sticker') @if($component === 'sticker') aria-describedby="sticker-hint" @endif>
                        <span><strong>{{ $label }}</strong>@if($component === 'sticker')<small id="sticker-hint">اختار الشوكولاتة الأول عشان تضيف الاستيكر</small>@endif</span>
                        <span class="addon-price">{{ $pricing['prices'][$component] !== null ? \App\Support\Money::number($pricing['prices'][$component], true).' ج.م. / قطعة' : 'السعر لم يحدد' }}</span>
                    </label>
                @endforeach
            </fieldset>
        </form>
        <aside class="pricing-receipt" aria-labelledby="receipt-heading">
            <div class="receipt-top"><span class="receipt-brand" lang="en">Designs</span><span>حساب توزيعاتك</span></div>
            <h3 id="receipt-heading">تفاصيل التسعيرة</h3>
            <p class="receipt-quantity">الكمية <strong id="receipt-quantity">{{ $defaultQuantity }} كارت</strong></p>
            <p id="receipt-tier" class="receipt-tier"></p>
            <div class="receipt-columns"><span>البند</span><span>الإجمالي</span></div>
            <dl id="receipt-items"></dl>
            <div class="receipt-unit"><span>سعر الكارت بالإضافات</span><strong id="receipt-unit">—</strong></div>
            <div class="receipt-total" role="status" aria-live="polite" aria-atomic="true"><span>الإجمالي بدون الشحن</span><strong id="receipt-total">—</strong></div>
            <div class="receipt-shipping">
                <h4>والشحن حسب المنطقة</h4>
                @if($pricing['shippingRates'])
                    <dl>
                    @foreach($pricing['shippingRates'] as $rate)
                        <div><dt>{{ $rate['label'] ?: 'مجموعة مناطق '.($loop->iteration) }}</dt><dd>{{ \App\Support\Money::number($rate['cents'], true) }} ج.م.</dd></div>
                    @endforeach
                    </dl>
                    @php $shippingPrices = array_column($pricing['shippingRates'], 'cents'); @endphp
                    @if(min($shippingPrices) !== max($shippingPrices))<p>أقل شحن {{ \App\Support\Money::number(min($shippingPrices), true) }} ج.م. · أعلى شحن {{ \App\Support\Money::number(max($shippingPrices), true) }} ج.م.</p>@endif
                @else
                    <p>بنتفق على تكلفة الشحن حسب عنوانك.</p>
                @endif
            </div>
            <p id="pricing-note" class="receipt-note">الأسعار بالجنيه المصري، ولا تشمل الشحن.</p>
        </aside>
    </div>
    <div class="pricing-footer"><div class="pricing-footer-summary"><span>الإجمالي بدون الشحن</span><strong id="pricing-footer-total">—</strong><small id="pricing-footer-quantity"></small></div><a id="pricing-order" class="button button-dark" href="{{ $contactUrl }}" @if($contactUrl !== '#contact') target="_blank" rel="noopener noreferrer" @endif data-order>اطلب التسعيرة على واتساب <span aria-hidden="true">↗</span></a></div>
    <noscript><p class="receipt-note">فعّل JavaScript لاستخدام الحاسبة، أو تواصل معانا لمعرفة السعر.</p></noscript>
</dialog>
