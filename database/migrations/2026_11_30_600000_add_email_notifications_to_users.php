<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-user opt-out for activity emails (moderation results, join requests, editor digest). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'email_notifications')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('email_notifications')->default(true)->after('locale');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'email_notifications')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('email_notifications'));
        }
    }
};
