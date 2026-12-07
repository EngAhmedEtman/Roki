<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_stock_items', function (Blueprint $table) {
            $table->string('image_path')->nullable();
            $table->string('image_sha256', 64)->nullable();
        });
        Schema::table('simple_orders', fn (Blueprint $table) => $table->string('aramex_code', 100)->nullable());
        Schema::table('simple_order_items', fn (Blueprint $table) => $table->string('image_path')->nullable());
        Schema::create('simple_order_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('simple_order_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('file_name');
            $table->string('sha256', 64);
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simple_order_attachments');
        Schema::table('simple_order_items', fn (Blueprint $table) => $table->dropColumn('image_path'));
        Schema::table('simple_orders', fn (Blueprint $table) => $table->dropColumn('aramex_code'));
        Schema::table('manual_stock_items', fn (Blueprint $table) => $table->dropColumn(['image_path', 'image_sha256']));
    }
};
