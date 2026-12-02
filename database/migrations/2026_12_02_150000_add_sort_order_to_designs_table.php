<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->index();
        });

        // Preserve the current order until the administrator chooses a new one.
        DB::table('designs')->orderByDesc('id')->pluck('id')->each(function ($id, $index) {
            DB::table('designs')->where('id', $id)->update(['sort_order' => $index + 1]);
        });
    }

    public function down(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->dropIndex(['sort_order']);
            $table->dropColumn('sort_order');
        });
    }
};
