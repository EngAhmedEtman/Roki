<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('independent_custody_holders', function (Blueprint $table) {
            $table->id();
            $table->uuid('creation_key')->unique();
            $table->string('name', 160)->unique();
            $table->date('opened_on');
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('independent_custody_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('independent_custody_holder_id')->constrained()->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->string('type', 20);
            $table->bigInteger('amount_cents');
            $table->string('category', 30)->nullable();
            $table->date('occurred_on');
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['independent_custody_holder_id', 'occurred_on', 'id'], 'independent_custody_date_index');
        });
        Schema::create('simple_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('creation_key')->unique();
            $table->char('request_hash', 64);
            $table->unsignedInteger('version')->default(1);
            $table->string('customer_name', 200);
            $table->string('phone', 25);
            $table->string('alternate_phone', 25)->nullable();
            $table->text('address')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('status', 20)->default('new');
            $table->text('notes')->nullable();
            $table->bigInteger('subtotal_cents');
            $table->bigInteger('shipping_cents')->default(0);
            $table->bigInteger('discount_cents')->default(0);
            $table->bigInteger('extra_cents')->default(0);
            $table->bigInteger('total_cents');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('phone');
        });
        Schema::create('simple_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('simple_order_id')->constrained()->cascadeOnDelete();
            $table->string('catalog_key', 60)->nullable();
            $table->string('title', 255);
            $table->unsignedInteger('quantity');
            $table->bigInteger('unit_price_cents');
            $table->bigInteger('total_cents');
            $table->unsignedInteger('position');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simple_order_items');
        Schema::dropIfExists('simple_orders');
        Schema::dropIfExists('independent_custody_entries');
        Schema::dropIfExists('independent_custody_holders');
    }
};
