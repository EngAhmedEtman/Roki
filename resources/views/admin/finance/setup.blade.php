@extends('layouts.admin')
@section('title', 'إعداد البداية')
@section('content')
    <x-ui.page-header title="إعداد البداية" description="مرة واحدة بس: أسماء الشريكين وأرصدة الحسابات يوم بداية التشغيل." />

    <form method="post" action="{{ route('admin.setup.store') }}" class="stack" data-confirm="تأكيد حفظ أرصدة البداية؟ لا يمكن تكرار هذه الخطوة.">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <div class="grid grid-sidebar">
            <div class="stack">
                <x-ui.panel title="الشريكان" description="الشراكة 50/50. صافي المساهمة السابق مستقل عن رصيد حسابات الشركة." icon="users">
                    <div class="form-grid">
                        @for($i = 0; $i < 2; $i++)
                            <x-ui.input :name="'partners['.$i.'][name]'" :label="'اسم الشريك '.($i + 1)" required />
                            <x-ui.money-input :name="'partners['.$i.'][opening]'" label="صافي مساهمته حتى الآن" value="0" />
                        @endfor
                    </div>
                </x-ui.panel>
                <x-ui.panel title="حسابات الشركة" description="تقدر تضيف حسابات تانية بعدين من الخزنة." icon="wallet">
                    <div class="form-grid">
                        @foreach(['cash' => 'نقدي', 'vodafone_cash' => 'فودافون كاش', 'instapay' => 'إنستاباي', 'bank' => 'بنك'] as $type => $name)
                            <input type="hidden" name="accounts[{{ $loop->index }}][type]" value="{{ $type }}">
                            <x-ui.input :name="'accounts['.$loop->index.'][name]'" label="اسم الحساب" :value="$name" required />
                            <x-ui.money-input :name="'accounts['.$loop->index.'][opening]'" label="الرصيد الحالي" value="0" />
                        @endforeach
                    </div>
                </x-ui.panel>
            </div>
            <x-ui.panel title="تاريخ البداية" icon="calendar">
                <div class="form-grid form-grid--1">
                    <x-ui.input type="date" name="occurred_on" label="تاريخ بداية التشغيل" :value="\App\Support\CairoDate::today()" required />
                </div>
                <x-slot:footer><button class="btn btn-primary btn-block"><i data-lucide="check"></i>حفظ إعداد البداية</button></x-slot:footer>
            </x-ui.panel>
        </div>
    </form>
@endsection
