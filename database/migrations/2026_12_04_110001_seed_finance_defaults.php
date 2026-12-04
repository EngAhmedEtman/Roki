<?php

use App\Services\Finance\FinanceSetup;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(FinanceSetup::class)->run();
    }

    public function down(): void
    { /* Operational categories and accounts may already have transactions. */
    }
};
