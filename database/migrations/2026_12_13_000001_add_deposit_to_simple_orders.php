<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simple_orders', fn (Blueprint $table) => $table->unsignedBigInteger('deposit_cents')->default(0));
    }

    public function down(): void
    {
        Schema::table('simple_orders', fn (Blueprint $table) => $table->dropColumn('deposit_cents'));
    }
};
