<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('path');
            $table->string('name');
            $table->string('mime_type');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->timestamps();
        });
        Schema::create('print_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('client_name')->nullable()->index();
            $table->string('client_phone', 50)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->json('document');
            $table->timestamps();
        });
        Schema::create('print_project_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('print_project_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['print_project_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_project_versions');
        Schema::dropIfExists('print_projects');
        Schema::dropIfExists('print_assets');
    }
};
