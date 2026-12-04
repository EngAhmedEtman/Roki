<section class="acquisition-reports" aria-labelledby="acquisition-heading">
    <div class="traffic-heading">
        <div><h2 id="acquisition-heading">نتائج الحملات وجودة الزيارات</h2><p>كل التقارير دي لنفس الفترة المختارة: {{ $traffic['periodLabel'] }}.</p></div>
        <a class="report-export" href="{{ route('admin.analytics.campaigns.export', ['period' => $traffic['period']]) }}">تنزيل الحملات CSV <i data-lucide="download" aria-hidden="true"></i></a>
    </div>
    <p class="traffic-subtitle">الزيارات اللي بدأت في الفترة هي أساس النسب هنا. البيانات التفصيلية الجديدة {{ $reports['since'] ? 'بدأت '.\Carbon\Carbon::parse($reports['since'])->timezone('Africa/Cairo')->format('d/m/Y') : 'هتظهر مع أول زيارة بعد التحديث' }}؛ السجلات القديمة مش محسوبة كأجهزة أو مصادر مجهولة بالتخمين.</p>
    @php $totals = $reports['totals']; @endphp
    <div class="report-rates">
        <article><span>نسبة فتح الأسعار</span><strong>{{ $totals['pricingRate'] }}%</strong><small>{{ $totals['pricing'] }} زيارة من {{ $totals['visits'] }}</small></article>
        <article><span>نسبة التواصل على واتساب</span><strong>{{ $totals['whatsappRate'] }}%</strong><small>{{ $totals['whatsapp'] }} زيارة ضغطت الزر</small></article>
        <article><span>زيارات متفاعلة</span><strong>{{ $totals['engagedRate'] }}%</strong><small>{{ $totals['engaged'] }} زيارة من {{ $totals['visits'] }}</small></article>
        <article><span>تصفّحوا الكتالوج</span><strong>{{ $totals['explored'] }}</strong><small>زيارة شافت 3 تصميمات أو أكثر</small></article>
    </div>
    <p class="report-definition">الزيارة المتفاعلة: 10 ثوانٍ والصفحة ظاهرة، أو فتح حاسبة الأسعار، أو ضغطة واتساب. العميل يقدر يتواصل مباشرة من الكارت؛ مش لازم يفتح الحاسبة قبله.</p>
    <div class="report-device-grid">
        @foreach(['devices' => 'نوع الجهاز', 'systems' => 'نظام التشغيل', 'browsers' => 'المتصفح'] as $key => $title)
            <article class="traffic-panel report-device-panel"><h3>{{ $title }}</h3>
                @forelse($reports[$key] as $row)
                    <div class="traffic-source"><div><strong>{{ $row['label'] }}</strong><span>{{ $row['visits'] }} زيارة · {{ $totals['visits'] ? round($row['visits'] * 100 / $totals['visits'], 1) : 0 }}%</span></div><div class="traffic-source-track" aria-hidden="true"><span style="width: {{ $totals['visits'] ? round($row['visits'] * 100 / $totals['visits'], 1) : 0 }}%"></span></div><small>{{ $row['whatsapp'] }} ضغطت واتساب · تحويل {{ $row['whatsappRate'] }}%</small></div>
                @empty<p class="traffic-empty">لسه مفيش بيانات في الفترة دي.</p>@endforelse
            </article>
        @endforeach
    </div>
    <p class="report-definition">تحديد الجهاز ونظام التشغيل تقديري حسب بيانات المتصفح. {{ $totals['new_visits'] }} زيارة من زوار جدد، و{{ $totals['visits'] - $totals['new_visits'] }} من زوار سبق لهم الدخول حسب السجلات المتاحة.</p>
    <article class="traffic-panel report-table-panel">
        <h3>مصادر الزيارات</h3><p class="traffic-subtitle">قارن عدد الزيارات وجودتها؛ النسبة = زيارات ضغطت واتساب ÷ الزيارات من نفس المصدر.</p>
        <div class="traffic-table-scroll"><table class="report-table"><thead><tr><th scope="col">المصدر / نوع الرابط</th><th scope="col">الزيارات</th><th scope="col">فتحوا الأسعار</th><th scope="col">ضغطوا واتساب</th><th scope="col">نسبة التواصل</th></tr></thead><tbody>
            @forelse($reports['sources'] as $row)<tr><th scope="row">{{ $row['label'] }}<small>{{ $row['medium'] ?? 'بدون نوع رابط محدد' }}</small></th><td>{{ $row['visits'] }}</td><td>{{ $row['pricing'] }}</td><td>{{ $row['whatsapp'] }}</td><td><span class="report-rate">{{ $row['whatsappRate'] }}%</span></td></tr>
            @empty<tr><td colspan="5">لسه مفيش زيارات مسجّلة بالمصدر في الفترة دي.</td></tr>@endforelse
        </tbody></table></div>
    </article>
    <article class="traffic-panel report-table-panel">
        <h3>الحملات والإعلانات</h3><p class="traffic-subtitle">اسم الحملة والإعلان بييجوا من رابط التتبّع. أعلى 20 إعلان حسب الزيارات ظاهرين هنا، والتصدير فيه كل النتائج.</p>
        <div class="traffic-table-scroll"><table class="report-table"><thead><tr><th scope="col">الحملة / الإعلان</th><th scope="col">المصدر</th><th scope="col">الزيارات</th><th scope="col">فتح الأسعار</th><th scope="col">واتساب</th><th scope="col">نسبة التواصل</th></tr></thead><tbody>
            @forelse(array_slice($reports['campaigns'], 0, 20) as $row)<tr><th scope="row">{{ $row['label'] }}<small>الإعلان: {{ $row['content'] ?? 'غير محدد' }}</small></th><td>{{ $row['source'] }}<small>{{ $row['medium'] ?? 'غير محدد' }}</small></td><td>{{ $row['visits'] }}</td><td>{{ $row['pricing'] }}</td><td>{{ $row['whatsapp'] }}</td><td><span class="report-rate">{{ $row['whatsappRate'] }}%</span></td></tr>
            @empty<tr><td colspan="6">اعمل رابط تتبّع من النموذج التالي واستخدمه في إعلانك، والنتائج هتبدأ تظهر هنا.</td></tr>@endforelse
        </tbody></table></div>
    </article>
    <details class="campaign-builder traffic-panel">
        <summary><strong>اعمل رابط تتبّع لإعلانك</strong><span>كل حملة وإعلان يبقى لهم اسم واضح في التقارير</span></summary>
        <form id="campaign-link-builder" data-base-url="{{ route('home') }}">
            <div class="campaign-fields">
                <label>المنصة<input name="source" list="campaign-platforms" value="facebook" maxlength="120" required autocomplete="off"><datalist id="campaign-platforms"><option value="facebook"><option value="instagram"><option value="tiktok"><option value="google"><option value="whatsapp"><option value="email"></datalist></label>
                <label>نوع الرابط<select name="medium"><option value="paid_social">إعلان سوشيال مدفوع</option><option value="cpc">إعلان بحث مدفوع</option><option value="social">منشور سوشيال عادي</option><option value="messenger">رسالة واتساب</option><option value="email">بريد إلكتروني</option><option value="referral">إحالة من موقع</option></select></label>
                <label>اسم الحملة<input name="campaign" placeholder="مثال: خطوبة ديسمبر" maxlength="120" required></label>
                <label>اسم أو نسخة الإعلان<input name="content" placeholder="مثال: فيديو الكروت الأزرق" maxlength="120"></label>
            </div>
            <label class="campaign-output-label">الرابط الجاهز<input id="campaign-link-output" readonly dir="ltr" aria-describedby="campaign-link-help"></label>
            <p id="campaign-link-help">انسخ الرابط وحطه كرابط الموقع في الإعلان. أسماء الحملات والإعلانات للتصنيف فقط؛ تجنّب كتابة بيانات العملاء فيها.</p>
            <button type="button" id="copy-campaign-link" disabled>انسخ رابط الإعلان</button><p id="campaign-copy-status" role="status" aria-live="polite"></p>
        </form>
    </details>
    <details class="traffic-explanation"><summary>إزاي أقارن نجاح الإعلانات؟</summary><p>قارن نسبة التواصل بين الحملات، وبعدها قارن تكلفة ضغطة واتساب باستخدام الإنفاق من منصة الإعلان. ضغطة واتساب اهتمام بالتواصل، مش تأكيد طلب أو عملية بيع.</p><p>روابط UTM هي الأدق لتسمية الحملات هنا. لو الرابط بدونها، بنستخدم موقع الإحالة لو المتصفح أرسله؛ المصدر المباشر أو المجهول مش معناه إن الزيارة أكيد بدون إعلان.</p><p>عند فتح الصفحة، بنبدأ زيارة جديدة لو مرّت 30 دقيقة بدون نشاط أو لو رابط الحملة أو الإعلان اتغيّر. إعادة التحميل بتحافظ على نفس الزيارة والحملة ما دام النشاط مستمر. لو الزيارة بدأت قبل الفترة المختارة، مش بتدخل في نسب الحملات للفترة حتى لو حصل تفاعل لاحقاً.</p></details>
</section>

@push('scripts')
    @vite('resources/js/analytics-dashboard.js')
@endpush
