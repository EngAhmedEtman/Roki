<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_orders', function (Blueprint $table) {
            $table->id();
            $table->string('customer_name')->index();
            $table->string('phone', 25)->index();
            $table->string('alternate_phone', 25)->nullable();
            $table->text('address');
            $table->string('aramex_code', 100)->nullable()->index();
            $table->string('status', 30)->default('new')->index();
            $table->date('delivery_date')->nullable()->index();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('subtotal_cents');
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('shipping_cents')->default(0);
            $table->unsignedBigInteger('total_cents');
            $table->unsignedBigInteger('paid_cents')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('customer_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('design_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price_cents');
            $table->unsignedBigInteger('total_cents');
            $table->text('notes')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('order_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('customer_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('path');
            $table->string('mime_type', 80);
            $table->string('kind', 20);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->boolean('is_public')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('customer_order_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('version');
            $table->string('action', 40);
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['customer_order_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_order_revisions');
        Schema::dropIfExists('order_attachments');
        Schema::dropIfExists('customer_order_items');
        Schema::dropIfExists('customer_orders');
    }
};
