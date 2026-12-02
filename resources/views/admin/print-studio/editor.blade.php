@extends('layouts.admin')

@section('content')
@vite(['resources/css/print-studio.css', 'resources/js/print-studio.js'])
<script id="studio-config" type="application/json">{!! json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<div id="print-studio" class="print-studio" data-mobile-tab="preview" aria-busy="true">
    <div class="studio-heading"><div><a href="{{ route('admin.print-studio.index') }}" class="studio-back">← سجل العملاء</a><h1>استوديو الطباعة <span>نسخة تجريبية</span></h1><p>غيّر النص، ظبّط مكانه، واحفظه بالمقاس اللي تحتاجه.</p></div>
        <div class="studio-actions"><button id="save-project" class="studio-button secondary" type="button" disabled>حفظ السجل</button><button id="export-pdf" class="studio-button primary" type="button" disabled>حفظ وتحميل PDF ↓</button></div>
    </div>
    <p id="studio-status" class="studio-status" role="status" aria-live="polite">بنجهّز الخطوط والمحرر…</p>
    @if($config['revision'])<p class="studio-warning">أنت فاتح نسخة سابقة رقم {{ $config['revision'] }}. الحفظ هيضيف نسخة جديدة للسجل ويحافظ على النسخ القديمة.</p>@endif
    @if($config['designId'])<p class="studio-note">دي نسخة مستقلة من التصميم الأصلي. الكتابة الموجودة داخل صورة الخلفية ثابتة؛ ارفع الخلفية الفارغة لو عايز تستبدلها بنصوص قابلة للتعديل.</p>@endif
    <fieldset id="studio-controls" disabled>
        <div class="studio-layout">
            <aside class="studio-panel">
                <section class="panel-section"><h2>مقاس الورقة <span>بالسنتيمتر</span></h2>
                    <div class="fields-row"><label>العرض (سم)<input id="paper-width" type="number" min="0.5" max="100" step="any" inputmode="decimal" dir="ltr" data-document="width_cm"></label><label>الارتفاع (سم)<input id="paper-height" type="number" min="0.5" max="100" step="any" inputmode="decimal" dir="ltr" data-document="height_cm"></label></div>
                    <div class="size-presets"><button type="button" data-size="10,15">10 × 15</button><button type="button" data-size="15,10">15 × 10</button><button type="button" data-size="14.8,21">A5</button><button type="button" data-size="21,29.7">A4</button></div>
                    <p class="field-help">المقاس ده هو مقاس صفحة الـPDF الفعلي، بدون هوامش إضافية.</p>
                </section>
                <section class="panel-section"><h2>الخلفية الثابتة</h2>
                    <div class="fields-row"><button id="upload-background" type="button" class="studio-button secondary">رفع خلفية</button><button id="clear-background" type="button" class="text-button">ورقة فارغة</button></div>
                    <label>طريقة عرض الخلفية<select id="background-mode" data-document="background_mode"><option value="contain">الصورة كاملة بدون قص</option><option value="cover">ملء الورقة مع قص الأطراف</option></select></label>
                    <label class="color-field">لون الورقة<input type="color" id="paper-color" data-document="paper_color" aria-label="لون الورقة"></label>
                    <p class="field-help">ارفع الصورة الأصلية بأعلى جودة متاحة. الخلفية بتتحفظ مع السجل.</p>
                </section>
                <section class="panel-section"><div class="panel-section-title"><h2>النصوص والأيقونات</h2><span id="layers-count"></span></div>
                    <div class="fields-row"><button id="add-text" type="button" class="studio-button secondary">+ نص</button><button id="add-icon" type="button" class="studio-button secondary">+ أيقونة</button></div>
                    <button id="upload-element" type="button" class="text-button">+ رفع صورة أو أيقونة خاصة</button>
                    <div id="layers-list" class="layers-list" aria-label="عناصر التصميم"></div>
                </section>
            </aside>
            <section class="studio-preview" aria-label="معاينة التصميم">
                <div class="preview-toolbar"><span id="paper-label"></span><div><button id="undo" type="button" class="tool-button" aria-label="تراجع" title="تراجع">↶</button><button id="redo" type="button" class="tool-button" aria-label="إعادة" title="إعادة">↷</button></div></div>
                <div class="paper-workspace"><canvas id="print-canvas" aria-label="معاينة الورقة، اختار عنصر من القائمة لتعديله">معاينة التصميم</canvas></div>
                <p class="preview-hint">اختار عنصر من القائمة أو اضغط عليه في الورقة. تقدر تسحبه أو تحرّكه بالأزرار.</p>
                <p id="quality-note" class="studio-note"></p>
                <p class="studio-note">عند الطباعة اختار «الحجم الفعلي / 100%» عشان المقاس يفضل مضبوط.</p>
            </section>
            <aside class="studio-panel inspector-panel">
                <section class="panel-section"><h2>تعديل العنصر</h2><p id="no-selection" class="field-help">اختار نص أو أيقونة عشان تعدّلها.</p>
                    <div id="element-inspector" hidden>
                        <label>اسم العنصر<input id="layer-label" data-layer="label" maxlength="100"></label>
                        <div id="text-options"><label>النص<textarea id="layer-text" data-layer="text" rows="3" maxlength="2000"></textarea></label>
                            <div class="fields-row"><label>حجم الخط (نقطة)<input id="font-size" data-layer="font_size" type="number" min="1" max="200" step="1" dir="ltr"></label><label>الخط<select id="font-family" data-layer="font_family"><option value="amiri">أميري</option><option value="tajawal">تجوال</option></select></label></div>
                            <div class="fields-row"><label>المحاذاة<select id="text-align" data-layer="align"><option value="center">وسط</option><option value="right">يمين</option><option value="left">يسار</option></select></label><label>اتجاه النص<select id="text-direction" data-layer="direction"><option value="rtl">عربي</option><option value="ltr">إنجليزي / أرقام</option></select></label></div>
                            <label>عرض مساحة النص (%)<input id="text-width" data-layer="width" type="number" min="1" max="100" step="1" dir="ltr"></label>
                            <label class="checkbox-field"><input type="checkbox" id="font-bold" data-layer="bold">خط عريض</label>
                        </div>
                        <div id="icon-options" hidden><label>شكل الأيقونة<select id="icon-symbol" data-layer="symbol"><option value="heart">قلب</option><option value="flower">زهرة</option><option value="star">نجمة</option><option value="rings">خاتمان</option></select></label></div>
                        <div id="image-options" hidden><button type="button" id="replace-element" class="studio-button secondary">استبدال الصورة</button></div>
                        <label id="element-size-field" hidden>حجم العنصر (سم)<input id="element-size" data-layer="size_cm" type="number" min="0.1" max="50" step="0.1" dir="ltr"></label>
                        <label id="element-color-field" class="color-field">اللون<input type="color" id="element-color" data-layer="color" aria-label="لون العنصر"></label>
                        <div class="position-controls"><h3>تحريك العنصر</h3><div class="move-pad" dir="ltr"><button type="button" data-move="0,-1" aria-label="تحريك لأعلى">↑</button><button type="button" data-move="-1,0" aria-label="تحريك لليسار">←</button><button type="button" data-move="0,1" aria-label="تحريك لأسفل">↓</button><button type="button" data-move="1,0" aria-label="تحريك لليمين">→</button></div>
                            <label>مقدار الحركة<select id="move-step"><option value="0.05">نصف مليمتر</option><option value="0.1" selected>1 مليمتر</option><option value="0.5">نصف سنتيمتر</option></select></label>
                            <div class="fields-row"><label>من اليسار (%)<input id="position-x" type="number" data-layer="x" min="0" max="100" step="0.1" dir="ltr"></label><label>من الأعلى (%)<input id="position-y" type="number" data-layer="y" min="0" max="100" step="0.1" dir="ltr"></label></div>
                        </div>
                        <div class="fields-row"><button id="duplicate-layer" type="button" class="text-button">تكرار العنصر</button><button id="delete-layer" type="button" class="text-button danger">حذف العنصر</button></div>
                    </div>
                </section>
                <section class="panel-section"><h2>سجل العميل</h2><label>اسم السجل<input id="project-title" data-project="title" maxlength="255" required></label><label>اسم العميل<input id="client-name" data-project="client_name" maxlength="120"></label><label>رقم الهاتف<input id="client-phone" data-project="client_phone" type="tel" dir="ltr" maxlength="50"></label><p id="save-note" class="field-help">لسه ما اتحفظش. تحميل PDF بيحفظ السجل تلقائيًا.</p><div id="revision-links" class="revision-links"></div></section>
            </aside>
        </div>
    </fieldset>
    <input id="asset-file" type="file" accept="image/png,image/jpeg,image/webp" hidden>
    <nav class="studio-mobile-nav" aria-label="أدوات محرر الطباعة"><button type="button" data-studio-tab="preview">المعاينة</button><button type="button" data-studio-tab="tools">المقاس والعناصر</button><button type="button" data-studio-tab="inspector">التعديل والسجل</button><button type="button" id="mobile-export">PDF ↓</button></nav>
</div>
@endsection
