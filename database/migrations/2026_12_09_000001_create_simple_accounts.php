<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simple_account_books', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('opening_cash_cents')->default(0);
            $table->bigInteger('opening_courier_cents')->default(0);
            $table->date('started_on')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
        });

        DB::table('simple_account_books')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('simple_account_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('simple_account_book_id')->constrained()->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->string('type', 30);
            $table->bigInteger('amount_cents');
            $table->string('category', 30)->nullable();
            $table->date('occurred_on');
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['simple_account_book_id', 'occurred_on', 'id'], 'simple_entries_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simple_account_entries');
        Schema::dropIfExists('simple_account_books');
    }
};
