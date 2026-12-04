<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Products are valued at one current cost price (the last purchase price or a
 * manually set price) instead of a weighted average. Printed items (cards and
 * stickers) carry their own per-unit print cost on the order line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('avg_cost_cents', 'cost_cents');
        });

        // Start from the most recent purchase price where one exists.
        $latest = DB::table('purchase_items')
            ->select('product_id', DB::raw('MAX(id) AS id'))
            ->groupBy('product_id')
            ->pluck('id', 'product_id');
        foreach ($latest as $productId => $itemId) {
            $cost = DB::table('purchase_items')->where('id', $itemId)->value('unit_cost_cents');
            DB::table('products')->where('id', $productId)->update(['cost_cents' => (int) $cost]);
        }

        DB::table('settings')->insertOrIgnore([
            'key' => 'sticker_print_cost_cents',
            'value' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->renameColumn('cost_cents', 'avg_cost_cents');
        });
        DB::table('settings')->where('key', 'sticker_print_cost_cents')->delete();
    }
};
