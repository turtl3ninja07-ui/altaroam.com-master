<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            // id = legacy WP user ID
            $table->id();
            $table->string('username', 60)->unique();
            $table->string('slug', 50)->unique();
            $table->string('email', 191)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('password_legacy')->default(false);
            $table->string('display_name', 250);
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('website', 191)->nullable();
            $table->text('bio')->nullable();
            $table->string('public_email', 191)->nullable();
            $table->string('signature', 500)->nullable();
            $table->unsignedBigInteger('avatar_media_id')->nullable();
            $table->string('role', 20)->default('member')->index();
            $table->boolean('is_verified_creator')->default(false);
            $table->string('locale', 10)->default('el');
            $table->timestamp('last_login_at')->nullable();
            $table->json('meta')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('user_social_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('network', 20);
            $table->string('url', 255);
            $table->unique(['user_id', 'network']);
        });

        // Mobile API tokens: only sha256(token) is stored, fixed 30-day expiry, max 5 per user
        Schema::create('mobile_tokens', function (Blueprint $table) {
            $table->char('token_hash', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mobile_tokens');
        Schema::dropIfExists('user_social_links');
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
