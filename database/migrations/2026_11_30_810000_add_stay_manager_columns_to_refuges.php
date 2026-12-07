<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refuge stay requests: where requests are emailed (contact_email) and who
 * manages the refuge from the dashboard (a user and/or an EcoSystem organisation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refuges', function (Blueprint $table) {
            $table->string('contact_email', 191)->nullable();
            $table->foreignId('manager_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('manager_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->boolean('accepts_requests')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('refuges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_user_id');
            $table->dropConstrainedForeignId('manager_organization_id');
            $table->dropColumn(['contact_email', 'accepts_requests']);
        });
    }
};
