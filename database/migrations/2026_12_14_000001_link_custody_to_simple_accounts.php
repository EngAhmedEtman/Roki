<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simple_account_entries', function (Blueprint $table) {
            $table->foreignId('independent_custody_entry_id')->nullable()->unique('simple_entry_custody_unique')->constrained('independent_custody_entries')->restrictOnDelete();
            $table->boolean('is_legacy_custody')->default(false);
        });

        // Import the old independent history without charging the existing cash balance.
        DB::table('independent_custody_entries')->orderBy('id')->chunkById(200, function ($entries) {
            foreach ($entries as $entry) {
                DB::table('simple_account_entries')->insert([
                    'simple_account_book_id' => 1, 'independent_custody_entry_id' => $entry->id, 'is_legacy_custody' => true,
                    'idempotency_key' => (string) Str::uuid(),
                    'type' => match ($entry->type) {
                        'opening', 'grant' => 'custody_grant', 'return' => 'custody_return', default => 'expense'
                    },
                    'amount_cents' => $entry->amount_cents, 'category' => $entry->category, 'occurred_on' => $entry->occurred_on,
                    'notes' => $entry->notes, 'created_by' => $entry->created_by, 'voided_at' => $entry->voided_at, 'voided_by' => $entry->voided_by,
                    'created_at' => $entry->created_at, 'updated_at' => $entry->updated_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        if (DB::table('simple_account_entries')->whereNotNull('independent_custody_entry_id')->where('is_legacy_custody', false)->exists()) {
            throw new RuntimeException('Linked custody movements exist. Restore the matching full backup instead of dropping their cash history.');
        }
        DB::table('simple_account_entries')->where('is_legacy_custody', true)->delete();
        Schema::table('simple_account_entries', function (Blueprint $table) {
            $table->dropForeign(['independent_custody_entry_id']);
            $table->dropUnique('simple_entry_custody_unique');
            $table->dropColumn(['independent_custody_entry_id', 'is_legacy_custody']);
        });
    }
};
