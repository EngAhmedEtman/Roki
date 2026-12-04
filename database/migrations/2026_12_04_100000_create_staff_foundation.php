<?php

use App\Services\StaffSetup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->string('name');
            $t->json('permissions');
            $t->boolean('is_system')->default(false);
            $t->timestamps();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('role_id')->nullable()->constrained();
            $t->string('phone')->nullable();
            $t->timestamp('last_login_at')->nullable();
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action')->index();
            $t->string('subject_type')->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('changes');
            $t->string('ip')->nullable();
            $t->text('user_agent')->nullable();
            $t->timestamp('created_at')->index();
            $t->index(['subject_type', 'subject_id']);
        });
        app(StaffSetup::class)->roles();
        DB::table('users')->where('is_admin', true)->update(['role_id' => DB::table('roles')->where('key', 'owner')->value('id')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('role_id');
            $t->dropColumn(['phone', 'last_login_at']);
        });
        Schema::dropIfExists('roles');
    }
};
