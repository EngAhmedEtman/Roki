<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_orders', fn (Blueprint $t) => $t->uuid('idempotency_key')->nullable()->unique());
        Schema::create('operation_keys', function (Blueprint $t) {
            $t->uuid('key')->primary();
            $t->string('operation');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_keys');
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->dropUnique(['idempotency_key']);
            $t->dropColumn('idempotency_key');
        });
    }
};
