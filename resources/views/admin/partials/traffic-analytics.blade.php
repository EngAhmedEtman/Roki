<section class="traffic-analytics" aria-labelledby="traffic-heading">
    <div class="traffic-heading">
        <div>
            <p class="traffic-eyebrow">من أول زيارة، لأول تواصل</p>
            <h2 id="traffic-heading">إحصائيات الموقع</h2>
            <p>اعرف الناس بتتفاعل مع موقعك إزاي <span class="traffic-live">{{ number_format($activeUsers) }} نشط خلال آخر 5 دقائق</span></p>
        </div>
        <nav class="traffic-periods" aria-label="فترة الإحصائيات">
            @foreach(['today' => 'اليوم', '7d' => 'آخر 7 أيام', '30d' => 'آخر 30 يوم', 'all' => 'كل الوقت'] as $period => $label)
                <a href="{{ route('admin.dashboard', ['period' => $period]) }}" @if($traffic['period'] === $period) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
    <p class="traffic-range">الأرقام للفترة: <strong>{{ $traffic['periodLabel'] }}</strong> · بتوقيت القاهرة · <a href="{{ route('admin.dashboard', ['period' => $traffic['period']]) }}">تحديث الأرقام ↻</a></p>
    <div class="traffic-metrics">
        <article class="traffic-metric" data-metric="visitors">
            <span class="traffic-icon"><i data-lucide="users" aria-hidden="true"></i></span>
            <h3>زوار الموقع</h3><strong>{{ number_format($traffic['visitors']) }}</strong>
            <p>زوار مميزون حسب المتصفح</p>
        </article>
        <article class="traffic-metric" data-metric="pageViews">
            <span class="traffic-icon"><i data-lucide="eye" aria-hidden="true"></i></span>
            <h3>فتح الصفحة</h3><strong>{{ number_format($traffic['pageNavigations']) }}</strong>
            <p>فتح مباشر أو من رابط؛ بدون ريفريش</p>
        </article>
        <article class="traffic-metric" data-metric="pageReloads">
            <span class="traffic-icon"><i data-lucide="refresh-cw" aria-hidden="true"></i></span>
            <h3>إعادة تحميل الصفحة</h3><strong>{{ number_format($traffic['pageReloads']) }}</strong>
            <p>ريفريش، منفصل عن الفتح من رابط</p>
        </article>
        <article class="traffic-metric" data-metric="pricingVisitors">
            <span class="traffic-icon"><i data-lucide="calculator" aria-hidden="true"></i></span>
            <h3>فتحوا حاسبة الأسعار</h3><strong>{{ number_format($traffic['pricingVisitors']) }}</strong>
            <p>{{ number_format($traffic['pricingOpens']) }} مرة فتح في الفترة</p>
        </article>
        <article class="traffic-metric" data-metric="whatsappVisitors">
            <span class="traffic-icon"><i data-lucide="message-circle" aria-hidden="true"></i></span>
            <h3>ضغطوا على واتساب</h3><strong>{{ number_format($traffic['whatsappVisitors']) }}</strong>
            <p>{{ number_format($traffic['whatsappClicks']) }} ضغطة في الفترة</p>
        </article>
        <article class="traffic-metric" data-metric="visits">
            <span class="traffic-icon"><i data-lucide="footprints" aria-hidden="true"></i></span>
            <h3>الزيارات المستقلة</h3><strong>{{ number_format($traffic['reports']['totals']['visits']) }}</strong>
            <p>جلسات بدأت في الفترة المختارة</p>
        </article>
    </div>
    <p class="traffic-range">إجمالي مرات العرض المسجّلة: {{ number_format($traffic['pageViews']) }} · رجوع أو تقدّم بالمتصفح: {{ number_format($traffic['pageBackReturns']) }} · مشاهدات قديمة أو غير مصنّفة: {{ number_format($traffic['pageUnknown']) }}.</p>
    @include('admin.partials.acquisition-reports', ['reports' => $traffic['reports']])
    <div class="traffic-detail-grid">
        <article class="traffic-panel">
            <h3>حركة الزوار يومياً</h3>
            <p class="traffic-subtitle">{{ $traffic['period'] === 'all' ? 'آخر 30 يوم من إجمالي السجلات' : $traffic['periodLabel'] }} · نفس الزائر بيتحسب مرة في اليوم لكل إجراء</p>
            @if(count($traffic['daily']) > 3)
                @php
                    $daily = $traffic['daily'];
                    $maximum = max(1, ...array_column($daily, 'visitors'), ...array_column($daily, 'pricingVisitors'), ...array_column($daily, 'whatsappVisitors'));
                    $points = function ($key) use ($daily, $maximum) {
                        return collect($daily)->map(fn ($row, $index) => round(30 + $index * 660 / max(1, count($daily) - 1), 2).','.round(172 - $row[$key] * 144 / $maximum, 2))->implode(' ');
                    };
                @endphp
                <svg class="traffic-chart" viewBox="0 0 720 205" role="img" aria-labelledby="traffic-chart-title traffic-chart-desc">
                    <title id="traffic-chart-title">الزوار وفتح الحاسبة وضغطات واتساب لكل يوم</title>
                    <desc id="traffic-chart-desc">الخط المتصل للزوار، والمتقطع لحاسبة الأسعار، والمنقط لواتساب. الأرقام متاحة في الجدول أسفل الرسم.</desc>
                    <path d="M30 28H690M30 100H690M30 172H690" fill="none" stroke="#e9eaf3" stroke-dasharray="4 5"/>
                    <text x="6" y="32">{{ $maximum }}</text><text x="12" y="176">0</text>
                    <polyline points="{{ $points('visitors') }}" fill="none" stroke="#5b55c7" stroke-width="3"/>
                    <polyline points="{{ $points('pricingVisitors') }}" fill="none" stroke="#b4772a" stroke-width="3" stroke-dasharray="9 5"/>
                    <polyline points="{{ $points('whatsappVisitors') }}" fill="none" stroke="#168164" stroke-width="3" stroke-dasharray="2 6" stroke-linecap="round"/>
                    <text x="30" y="198">{{ $daily[0]['label'] }}</text><text x="665" y="198">{{ $daily[array_key_last($daily)]['label'] }}</text>
                </svg>
                <div class="traffic-legend"><span>━━ زوار الموقع</span><span>┄┄ حاسبة الأسعار</span><span>··· واتساب</span></div>
            @endif
            <details class="traffic-daily" @if(count($traffic['daily']) === 1) open @endif>
                <summary>الأرقام اليومية بالتفصيل</summary>
                <div class="traffic-table-scroll"><table>
                    <caption class="sr-only">عدد الزوار المميزين لكل إجراء في كل يوم</caption>
                    <thead><tr><th scope="col">اليوم</th><th scope="col">زوار</th><th scope="col">فتحوا الأسعار</th><th scope="col">ضغطوا واتساب</th></tr></thead>
                    <tbody>@foreach(array_reverse($traffic['daily']) as $day)<tr><th scope="row"><time datetime="{{ $day['date'] }}">{{ $day['label'] }}</time></th><td>{{ number_format($day['visitors']) }}</td><td>{{ number_format($day['pricingVisitors']) }}</td><td>{{ number_format($day['whatsappVisitors']) }}</td></tr>@endforeach</tbody>
                </table></div>
            </details>
        </article>
        <article class="traffic-panel traffic-sources">
            <h3>التواصل بييجي منين؟</h3>
            <p class="traffic-subtitle">مكان زر واتساب اللي العميل ضغط عليه · {{ $traffic['periodLabel'] }}</p>
            @foreach($traffic['sources'] as $source)
                <div class="traffic-source">
                    <div><strong>{{ $source['label'] }}</strong><span>{{ number_format($source['clicks']) }} ضغطة · {{ number_format($source['visitors']) }} زائر</span></div>
                    <div class="traffic-source-track" aria-hidden="true"><span style="width: {{ $traffic['whatsappClicks'] ? round($source['clicks'] * 100 / $traffic['whatsappClicks'], 2) : 0 }}%"></span></div>
                </div>
            @endforeach
            @if(!$traffic['whatsappClicks'])<p class="traffic-empty">لسه مفيش ضغطات واتساب في الفترة دي.</p>@endif
        </article>
    </div>
    <details class="traffic-explanation">
        <summary>الأرقام دي بتتحسب إزاي؟</summary>
        <p>الزائر بيتحسب مرة خلال الفترة حسب المتصفح، حتى لو فتح الصفحة أو الحاسبة أكتر من مرة. تغيير الجهاز أو حذف ملفات الارتباط ممكن يخليه يتحسب كزائر جديد. العدد اليومي مش لازم مجموعه يساوي الزوار المميزين للفترة.</p>
        <p>ضغطات واتساب معناها فتح رابط التواصل؛ إرسال الرسالة نفسها من داخل واتساب مش متاح تأكيده من الموقع.</p>
        <p>تسجيل فتح الحاسبة والعدّ التفصيلي لكل زيارة وضغطة بيبدأ مع التحديث ده. السجلات الأقدم متاحة حسب اللي كان متسجّل وقتها، وكان التكرار في نفس الجلسة بيتحسب مرة واحدة.</p>
        <p>فتح الصفحة من رابط، وإعادة التحميل، والرجوع بالمتصفح أرقام منفصلة حسب البيانات المتاحة من المتصفح. مش بنفترض نوع الفتح للسجلات القديمة.</p>
    </details>
    <div class="traffic-admin-summary"><span>{{ $activeDesignsCount }} تصميم مفعّل من {{ $designsCount }}</span><a href="{{ route('admin.messages.index') }}">{{ $unreadMessagesCount }} رسالة غير مقروءة من {{ $messagesCount }}</a></div>
</section>

@push('scripts')
    @vite('resources/css/admin-analytics.css')
@endpush
