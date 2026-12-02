@php
    $waNumber = $contact->number;
    $contactUrl = $contact->url();
    $brandVersion = substr(md5($settings['site_logo'] ?? 'designs'), 0, 12);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="اختار تصميم مناسبتك واطلبه مباشرة على واتساب. دعوات زفاف وخطوبة وكتب كتاب وتخرج وتهنئة، بتفاصيل على ذوقك.">
    <meta name="theme-color" content="#352b49">
    <title>Designs | فرحتك تبدأ بتصميم · 2027</title>
    <link rel="canonical" href="{{ route('home') }}">
    @include('partials.brand-icons')
    <meta property="og:type" content="website">
    <meta property="og:locale" content="ar_EG">
    <meta property="og:site_name" content="Designs">
    <meta property="og:title" content="لكل فرحة، تصميم | Designs">
    <meta property="og:description" content="ألف مبروك، خلّي الدعوة بداية الحكاية. اختار اللي يشبه فرحتك، واحسب سعر توزيعاتك واطلبها على واتساب.">
    <meta property="og:url" content="{{ route('home') }}">
    <meta property="og:image" content="{{ route('brand.preview', ['v' => $brandVersion.'-cards-v2']) }}">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Designs — لكل فرحة، تصميم">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="لكل فرحة، تصميم | Designs">
    <meta name="twitter:description" content="خلّي الدعوة بداية الحكاية. اختار تصميمك واحسب سعر توزيعاتك.">
    <meta name="twitter:image" content="{{ route('brand.preview', ['v' => $brandVersion.'-cards-v2']) }}">
    <link rel="preload" href="{{ asset('fonts/tajawal-regular.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/tajawal-bold.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/storefront.css', 'resources/js/storefront.js'])
</head>
<body data-track-url="{{ route('track') }}" data-session-url="{{ route('storefront.session') }}" data-catalog-url="{{ route('catalog.cards') }}">
    <a class="skip-link" href="#designs">انتقل للتصاميم</a>
    <div class="celebration-layer" aria-hidden="true"></div>
    <header class="site-header">
        <nav class="shell header-inner" aria-label="التنقل الرئيسي">
            <a class="logo" href="{{ route('home') }}" aria-label="Designs - الرئيسية">
                @if(!empty($settings['site_logo']))
                    <img src="{{ route('brand.logo', ['v' => $brandVersion]) }}" alt="Designs" width="260" height="148" decoding="async">
                @else
                    <span class="wordmark" lang="en">Designs<span aria-hidden="true">✳</span></span>
                @endif
            </a>
            <div class="header-links"><a href="#designs">التصاميم</a><a href="#how-it-works">إزاي أطلب؟</a></div>
            <a class="button button-dark header-order" href="{{ $contactUrl }}" @if($contactUrl !== '#contact') target="_blank" rel="noopener noreferrer" @endif data-order>اطلب الآن <span aria-hidden="true">↗</span></a>
        </nav>
    </header>
    <main>
        <section class="shell hero" aria-labelledby="hero-heading">
            <div class="hero-copy">
                <p class="eyebrow"><span class="sparkle" aria-hidden="true">✦</span> <span data-typewriter aria-label="لكل فرحة، تصميم"><span class="typing-visual" aria-hidden="true">لكل فرحة، تصميم</span></span></p>
                <h1 id="hero-heading" data-typewriter aria-label="ألف مبروك، خلّي الدعوة بداية الحكاية."><span class="typing-visual" aria-hidden="true">ألف مبروك<span class="accent">،</span><br>خلّي الدعوة <span class="headline-flair">بداية الحكاية.</span></span></h1>
                <p class="hero-description" data-typewriter aria-label="اختار اللي يشبه فرحتك، واطلبه على واتساب."><span class="typing-visual" aria-hidden="true">اختار اللي يشبه فرحتك، واطلبه على واتساب.</span></p>
                <a class="button button-dark hero-button" href="#designs">اختار تصميمك <span aria-hidden="true">↓</span></a>
                <div class="hero-notes"><span>تفاصيل على ذوقك</span><span aria-hidden="true">·</span><span>طلب في خطوة</span></div>
            </div>
            <div class="celebration-art" aria-label="ألف مبروك 2027">
                <span class="art-orbit orbit-one" aria-hidden="true"></span><span class="art-orbit orbit-two" aria-hidden="true"></span>
                <span class="art-star star-one" aria-hidden="true">✦</span><span class="art-star star-two" aria-hidden="true">✳</span>
                <div class="congrats-card"><span class="card-kicker">للبدايات الحلوة</span><strong>ألف<br>مبروك!</strong><span class="card-line"></span><span class="year" dir="ltr">2027</span></div>
                <span class="art-caption">فرحة تستاهل تصميم حلو</span>
            </div>
        </section>
        <section id="designs" class="shell catalog" aria-labelledby="designs-heading">
            <div class="section-heading"><div><p class="eyebrow">تصفّح واطلب مباشرة</p><h2 id="designs-heading" class="occasion-heading">تصميم يليق <span>بمناسبتك</span><svg viewBox="0 0 40 40" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5"><path d="m20 3 4 13 13 4-13 4-4 13-4-13L3 20l13-4 4-13Z"/></svg></h2></div><span class="result-count">{{ $designs->total() }} تصميم</span></div>
            <div id="designs-grid" class="design-grid" aria-busy="false">@include('partials.design-cards')</div>
            <div class="load-more-area">
                <div id="catalog-loading" class="catalog-loading" hidden role="status"><div aria-hidden="true"></div><p>بنجهزلك تصاميم أكتر…</p></div>
                @if($designs->hasMorePages())
                    <a id="load-more" class="button button-outline" href="{{ $designs->nextPageUrl() }}#designs">شوف تصاميم أكتر <span aria-hidden="true">↓</span></a>
                @endif
                <p id="catalog-status" role="status" aria-live="polite"></p>
            </div>
        </section>
        <section id="how-it-works" class="shell how-section" aria-labelledby="how-heading">
            <h2 id="how-heading">من أول اختيار، لحد فرحتك.</h2>
            <ol class="steps"><li><span>01</span><div><h3>اختار تصميمك</h3><p>شوف الصور كاملة وانت بتتصفح.</p></div></li><li><span>02</span><div><h3>ابعت على واتساب</h3><p>رسالة جاهزة باسم ورابط التصميم.</p></div></li><li><span>03</span><div><h3>خلّيه على ذوقك</h3><p>نتفق على بياناتك وميعاد التسليم.</p></div></li></ol>
        </section>
        <section id="contact" class="shell contact-section" aria-labelledby="contact-heading">
            <div><p class="eyebrow">عندك فكرة مختلفة؟</p><h2 id="contact-heading">نصمّم فرحتك بطريقتك.</h2><p>ابعتلنا المناسبة والتفاصيل، ونبدأ سوا.</p></div>
            @if($contactUrl !== '#contact')<a class="button button-dark" href="{{ $contactUrl }}" target="_blank" rel="noopener noreferrer" data-order>خلّينا نتكلم <span aria-hidden="true">↗</span></a>@endif
            @if(!empty($settings['contact_email']))<a href="mailto:{{ $settings['contact_email'] }}">{{ $settings['contact_email'] }}</a>@endif
        </section>
    </main>
    <footer class="shell site-footer"><a class="footer-brand" href="{{ route('home') }}">Designs<span aria-hidden="true">✳</span></a><span>بدايات حلوة، وذكريات أجمل. © 2027</span><div class="social-links">
        @foreach(['social_instagram' => 'انستجرام', 'social_facebook' => 'فيسبوك', 'social_tiktok' => 'تيك توك', 'social_x' => 'X'] as $key => $label)
            @if(!empty($settings[$key]))<a href="{{ $settings[$key] }}" target="_blank" rel="noopener noreferrer">{{ $label }}</a>@endif
        @endforeach
    </div></footer>
    @include('partials.pricing-calculator')
</body>
</html>
