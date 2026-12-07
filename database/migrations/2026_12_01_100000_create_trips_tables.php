<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trip planner: a user's multi-day trip made of routes and refuges, shared by a random token. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('notes')->nullable();
            $table->string('share_token', 24)->unique();
            $table->date('starts_on')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('trip_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('day');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('item_type', 10); // route | refuge
            $table->unsignedBigInteger('item_id');
            $table->string('note', 500)->nullable();
            $table->index(['trip_id', 'day', 'position']);
            $table->index(['item_type', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_items');
        Schema::dropIfExists('trips');
    }
};
