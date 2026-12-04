<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custody_counts', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20);
            $t->foreignId('account_id')->nullable()->constrained();
            $t->foreignId('stock_location_id')->nullable()->constrained();
            $t->json('expected');
            $t->json('counted');
            $t->bigInteger('difference_cents')->default(0);
            $t->string('status', 20)->default('pending')->index();
            $t->date('occurred_on');
            $t->foreignId('counted_by')->nullable()->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->uuid('group_id')->nullable();
            $t->uuid('idempotency_key')->unique();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('custody_remittances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('from_account_id')->constrained('accounts');
            $t->foreignId('to_account_id')->constrained('accounts');
            $t->unsignedBigInteger('amount_cents');
            $t->date('occurred_on');
            $t->string('status', 20)->default('pending')->index();
            $t->uuid('idempotency_key')->unique();
            $t->uuid('group_id')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custody_remittances');
        Schema::dropIfExists('custody_counts');
    }
};
