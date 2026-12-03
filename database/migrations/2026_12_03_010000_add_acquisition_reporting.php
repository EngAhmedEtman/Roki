<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('visitor_id')->index();
            $table->string('device_type', 20);
            $table->string('operating_system', 30);
            $table->string('browser', 30);
            $table->string('acquisition_source', 120);
            $table->string('medium', 120)->nullable();
            $table->string('campaign', 120)->nullable();
            $table->string('content', 120)->nullable();
            $table->string('referrer_host', 253)->nullable();
            $table->boolean('is_new_visitor');
            $table->timestamp('engaged_at')->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->index('created_at');
        });
        Schema::table('analytics', function (Blueprint $table) {
            $table->uuid('visit_id')->nullable()->index();
            $table->uuid('page_id')->nullable();
            $table->string('navigation_type', 20)->nullable();
            $table->unique(['visitor_id', 'page_id', 'event'], 'analytics_page_event_unique');
        });
    }

    public function down(): void
    {
        Schema::table('analytics', function (Blueprint $table) {
            $table->dropUnique('analytics_page_event_unique');
            $table->dropIndex(['visit_id']);
            $table->dropColumn(['visit_id', 'page_id', 'navigation_type']);
        });
        Schema::dropIfExists('analytics_visits');
    }
};
