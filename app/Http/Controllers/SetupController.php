<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Partner;
use App\Models\Setting;
use App\Services\Finance\LedgerService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SetupController extends Controller
{
    public function show()
    {
        if (Setting::where('key', 'system_initialized')->exists()) {
            return redirect()->route('admin.treasury');
        }

        return view('admin.finance.setup');
    }

    public function save(Request $r)
    {
        $d = $r->validate(['occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid', 'partners' => 'required|array|size:2', 'partners.*.name' => 'required|string|max:200', 'partners.*.opening' => 'required|string', 'accounts' => 'required|array|min:1|max:30', 'accounts.*.name' => 'required|string|max:200', 'accounts.*.type' => 'required|in:cash,vodafone_cash,instapay,bank', 'accounts.*.opening' => 'required|string']);
        DB::transaction(function () use ($d) {
            if (Setting::where('key', 'system_initialized')->exists()) {
                return;
            }
            if (Partner::exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['partners' => 'الشركاء مسجلين بالفعل. كمّل الأرصدة من شاشة الخزنة.']);
            }
            $ledger = app(LedgerService::class);
            $rows = [];
            foreach ($d['partners'] as $p) {
                $partner = Partner::create(['name' => $p['name'], 'share_bp' => 5000]);
                if ($amount = Money::parse($p['opening'])) {
                    $rows[] = ['type' => 'partner_contribution', 'partner_id' => $partner->id, 'amount_cents' => $amount, 'is_opening' => true, 'occurred_on' => $d['occurred_on']];
                }
            }
            foreach ($d['accounts'] as $a) {
                $account = Account::create(['name' => $a['name'], 'type' => $a['type']]);
                if ($amount = Money::parse($a['opening'])) {
                    $rows[] = ['type' => 'opening_balance', 'to_account_id' => $account->id, 'amount_cents' => $amount, 'occurred_on' => $d['occurred_on']];
                }
            }
            if ($rows) {
                $ledger->recordGroup($rows, $d['idempotency_key']);
            }Setting::create(['key' => 'system_initialized', 'value' => $d['occurred_on']]);
        });

        return redirect()->route('admin.treasury')->with('success', 'تم إعداد الأرصدة الافتتاحية.');
    }
}
