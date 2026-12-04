<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_transactions', function (Blueprint $t) {
            $t->foreign('supplier_id')->references('id')->on('suppliers');
            $t->foreign('courier_settlement_id')->references('id')->on('courier_settlements');
            $t->foreign('custody_count_id')->references('id')->on('custody_counts');
        });
        if (DB::getDriverName() === 'sqlite') {
            $columns = array_diff(Schema::getColumnListing('ledger_transactions'), ['reversed_at', 'updated_at']);
            $condition = implode(' OR ', array_map(fn ($c) => 'NEW."'.$c.'" IS NOT OLD."'.$c.'"', $columns));
            DB::unprepared("CREATE TRIGGER ledger_immutable_update BEFORE UPDATE ON ledger_transactions WHEN $condition OR (OLD.reversed_at IS NOT NULL AND NEW.reversed_at IS NOT OLD.reversed_at) BEGIN SELECT RAISE(ABORT, 'ledger is immutable'); END");
            DB::unprepared("CREATE TRIGGER ledger_immutable_delete BEFORE DELETE ON ledger_transactions BEGIN SELECT RAISE(ABORT, 'ledger is immutable'); END");
            DB::unprepared("CREATE TRIGGER ledger_positive_amount BEFORE INSERT ON ledger_transactions WHEN NEW.amount_cents <= 0 BEGIN SELECT RAISE(ABORT, 'amount must be positive'); END");
            DB::unprepared("CREATE TRIGGER stock_immutable_update BEFORE UPDATE ON stock_movements BEGIN SELECT RAISE(ABORT, 'stock is immutable'); END");
            DB::unprepared("CREATE TRIGGER stock_immutable_delete BEFORE DELETE ON stock_movements BEGIN SELECT RAISE(ABORT, 'stock is immutable'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['ledger_immutable_update', 'ledger_immutable_delete', 'ledger_positive_amount', 'stock_immutable_update', 'stock_immutable_delete'] as $name) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$name);
            }
        }Schema::table('ledger_transactions', function (Blueprint $t) {
            foreach (['supplier_id', 'courier_settlement_id', 'custody_count_id'] as $field) {
                $t->dropForeign([$field]);
            }
        });
    }
};
