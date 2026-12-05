<?php

use App\Services\Orders\OrderFinanceService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the courier will charge is kept on the order until it ships; only then does the money
     * leave the account. Orders whose shipping was charged before they shipped get it back.
     */
    public function up(): void
    {
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('courier_cost_cents')->nullable();
            $t->foreignId('courier_cost_account_id')->nullable()->constrained('accounts')->nullOnDelete();
        });
        app(OrderFinanceService::class)->planExistingCourierCosts();
    }

    public function down(): void
    {
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('courier_cost_account_id');
            $t->dropColumn('courier_cost_cents');
        });
    }
};
