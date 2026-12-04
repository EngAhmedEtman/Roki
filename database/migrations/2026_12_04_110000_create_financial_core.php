<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('user_id')->nullable()->unique()->constrained();
            $t->unsignedInteger('share_bp');
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->foreignId('user_id')->nullable()->unique()->constrained();
            $t->unsignedBigInteger('monthly_salary_cents')->nullable();
            $t->date('hired_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type', 30);
            $t->string('identifier')->nullable();
            $t->foreignId('partner_id')->nullable()->constrained();
            $t->foreignId('employee_id')->nullable()->unique()->constrained();
            $t->boolean('allow_negative')->default(false);
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->string('color')->nullable();
            $t->timestamps();
        });
        Schema::create('ledger_categories', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20);
            $t->string('key')->nullable()->unique();
            $t->string('name');
            $t->boolean('is_system')->default(false);
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('period_locks', function (Blueprint $t) {
            $t->id();
            $t->string('month', 7)->unique();
            $t->foreignId('locked_by')->nullable()->constrained('users');
            $t->timestamp('locked_at');
            $t->text('notes');
        });
        Schema::create('ledger_transactions', function (Blueprint $t) {
            $t->id();
            $t->uuid('group_id')->index();
            $t->uuid('idempotency_key')->nullable()->unique();
            $t->string('type', 30)->index();
            $t->date('occurred_on')->index();
            $t->string('period_month', 7)->index();
            $t->unsignedBigInteger('amount_cents');
            $t->foreignId('from_account_id')->nullable()->constrained('accounts');
            $t->foreignId('to_account_id')->nullable()->constrained('accounts');
            $t->foreignId('ledger_category_id')->nullable()->constrained();
            $t->foreignId('customer_order_id')->nullable()->constrained();
            $t->foreignId('partner_id')->nullable()->constrained();
            $t->foreignId('counter_partner_id')->nullable()->constrained('partners');
            $t->foreignId('employee_id')->nullable()->constrained();
            $t->unsignedBigInteger('supplier_id')->nullable()->index();
            $t->unsignedBigInteger('courier_settlement_id')->nullable()->index();
            $t->unsignedBigInteger('custody_count_id')->nullable()->index();
            $t->string('platform', 30)->nullable();
            $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('ledger_transactions');
            $t->timestamp('reversed_at')->nullable();
            $t->text('notes')->nullable();
            $t->string('receipt_path')->nullable();
            $t->boolean('is_opening')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            foreach ([['occurred_on', 'type'], ['period_month', 'type'], ['from_account_id', 'occurred_on'], ['to_account_id', 'occurred_on']] as $index) {
                $t->index($index);
            }
        });
    }

    public function down(): void
    {
        foreach (['ledger_transactions', 'period_locks', 'ledger_categories', 'accounts', 'employees', 'partners'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
