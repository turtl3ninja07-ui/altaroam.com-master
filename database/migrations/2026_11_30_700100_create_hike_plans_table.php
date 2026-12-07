<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Share my hike" plans: a public, unguessable share link (/hike/{token}) and a
 * secret manage link (only its SHA-256 is stored). Pruned 30 days after creation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hike_plans', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->char('manage_token_hash', 64);
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('expected_return_at');
            $table->unsignedSmallInteger('group_size')->default(1);
            $table->string('contact_name', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('locale', 5)->default('el');
            $table->dateTime('finished_at')->nullable();
            $table->unsignedSmallInteger('extensions')->default(0);
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hike_plans');
    }
};
