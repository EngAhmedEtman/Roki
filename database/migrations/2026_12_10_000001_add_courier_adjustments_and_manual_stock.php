<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simple_account_entries', function (Blueprint $table) {
            $table->bigInteger('balance_before_cents')->nullable();
            $table->bigInteger('balance_after_cents')->nullable();
        });
        Schema::create('manual_stock_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('creation_key')->unique();
            $table->string('name', 160)->unique();
            $table->string('unit', 30);
            $table->bigInteger('quantity_milli')->default(0);
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('manual_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_stock_item_id')->constrained()->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->string('type', 20);
            $table->bigInteger('quantity_milli');
            $table->bigInteger('before_milli');
            $table->bigInteger('after_milli');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['manual_stock_item_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_stock_movements');
        Schema::dropIfExists('manual_stock_items');
        Schema::table('simple_account_entries', function (Blueprint $table) {
            $table->dropColumn(['balance_before_cents', 'balance_after_cents']);
        });
    }
};
