<?php

use App\Services\Orders\LegacyOrderImporter;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(LegacyOrderImporter::class)->run();
    }

    public function down(): void
    {/* Keep the audit trail and imported payments on rollback. */
    }
};
