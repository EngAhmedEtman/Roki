<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone')->unique();
            $t->string('alternate_phone')->nullable();
            $t->text('address')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->foreignId('customer_id')->nullable()->constrained();
            $t->string('source', 20)->default('other')->index();
            $t->string('delivery_method', 20)->default('aramex');
            $t->foreignId('courier_account_id')->nullable()->constrained('accounts');
            $t->foreignId('delivery_employee_id')->nullable()->constrained('employees');
            $t->date('delivered_on')->nullable()->index();
            $t->timestamp('collected_at')->nullable();
            $t->string('payment_status', 20)->default('unpaid')->index();
            $t->timestamp('cancelled_at')->nullable();
        });
        Schema::create('courier_settlements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('courier_account_id')->constrained('accounts');
            $t->foreignId('to_account_id')->constrained('accounts');
            $t->date('occurred_on');
            foreach (['expected', 'received', 'fee', 'surplus'] as $f) {
                $t->unsignedBigInteger($f.'_cents');
            }
            $t->uuid('group_id')->nullable()->index();
            $t->uuid('idempotency_key')->unique();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamp('reversed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('courier_settlement_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('courier_settlement_id')->constrained();
            $t->foreignId('customer_order_id')->unique()->constrained();
            $t->unsignedBigInteger('amount_cents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_settlement_orders');
        Schema::dropIfExists('courier_settlements');
        Schema::table('customer_orders', function (Blueprint $t) {
            foreach (['source', 'delivered_on', 'payment_status'] as $field) {
                $t->dropIndex([$field]);
            }
            foreach (['customer_id', 'courier_account_id', 'delivery_employee_id'] as $f) {
                $t->dropConstrainedForeignId($f);
            }
            $t->dropColumn(['source', 'delivery_method', 'delivered_on', 'collected_at', 'payment_status', 'cancelled_at']);
        });
        Schema::dropIfExists('customers');
    }
};
