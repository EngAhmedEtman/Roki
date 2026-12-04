<?php

use App\Models\Employee;
use App\Models\Setting;
use App\Models\StockLocation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('type', 20)->default('goods');
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_category_id')->nullable()->constrained();
            $t->string('name');
            $t->string('sku')->nullable()->unique();
            $t->string('unit')->default('قطعة');
            $t->unsignedBigInteger('sale_price_cents')->nullable();
            $t->unsignedBigInteger('avg_cost_cents')->default(0);
            $t->unsignedInteger('min_qty')->default(0);
            $t->boolean('track_stock')->default(true);
            $t->boolean('is_active')->default(true);
            $t->string('image_path')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('stock_locations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type', 20)->default('warehouse');
            $t->foreignId('employee_id')->nullable()->unique()->constrained();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->date('occurred_on');
            $t->string('reference')->nullable();
            $t->unsignedBigInteger('total_cents');
            $t->text('notes')->nullable();
            $t->uuid('idempotency_key')->unique();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('stock_location_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_cost_cents');
            $t->unsignedBigInteger('total_cents');
            $t->timestamps();
        });
        Schema::create('supplier_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->string('type', 20);
            $t->foreignId('purchase_id')->nullable()->unique()->constrained();
            $t->foreignId('customer_order_id')->nullable()->constrained();
            $t->unsignedBigInteger('amount_cents');
            $t->date('occurred_on');
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['customer_order_id', 'type']);
        });
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('print_cost_cents')->default(0);
            $t->foreignId('print_supplier_id')->nullable()->constrained('suppliers');
            $t->foreignId('stock_location_id')->nullable()->constrained();
            $t->timestamp('stock_deducted_at')->nullable();
        });
        Schema::table('customer_order_items', function (Blueprint $t) {
            $t->foreignId('product_id')->nullable()->constrained();
            $t->unsignedBigInteger('unit_cost_cents')->nullable();
        });
        Schema::create('order_supplies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_order_id')->constrained();
            $t->foreignId('product_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_cost_cents')->nullable();
            $t->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->uuid('group_id')->index();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('stock_location_id')->constrained();
            $t->integer('quantity');
            $t->unsignedBigInteger('unit_cost_cents');
            $t->string('type', 30);
            $t->foreignId('customer_order_id')->nullable()->constrained();
            $t->unsignedBigInteger('customer_order_item_id')->nullable();
            $t->unsignedBigInteger('order_supply_id')->nullable();
            $t->foreignId('purchase_id')->nullable()->constrained();
            $t->text('reason')->nullable();
            $t->date('occurred_on')->index();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('stock_movements');
            $t->timestamps();
            $t->index(['product_id', 'stock_location_id']);
        });
        Schema::create('packaging_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('packaging_template_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('packaging_template_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->unsignedInteger('quantity');
            $t->timestamps();
        });
        StockLocation::create(['name' => 'المخزن الرئيسي', 'type' => 'warehouse', 'is_default' => true]);
        foreach (Employee::all() as $e) {
            StockLocation::firstOrCreate(['employee_id' => $e->id], ['name' => 'عهدة '.$e->name, 'type' => 'custody']);
        }
        foreach (['card_print_cost_cents' => '0', 'courier_aging_warn_days' => '5'] as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    public function down(): void
    {
        foreach (['packaging_template_items', 'packaging_templates', 'stock_movements', 'order_supplies'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('customer_order_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('product_id');
            $t->dropColumn('unit_cost_cents');
        });
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('print_supplier_id');
            $t->dropConstrainedForeignId('stock_location_id');
            $t->dropColumn(['print_cost_cents', 'stock_deducted_at']);
        });
        foreach (['supplier_bills', 'purchase_items', 'purchases', 'stock_locations', 'products', 'product_categories', 'suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
