<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trip planner: a member's saved plans («Τα ταξίδια μου»), so they follow the
 * account across devices. A plan is kept whole as the planner's compressed
 * JSON; client_id is the planner's own plan id. v1 trips stay in trips.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planner_user_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_id', 40);
            $table->string('name', 120);
            $table->unsignedSmallInteger('days');
            $table->decimal('distance_km', 7, 1)->nullable();
            $table->longText('payload');
            $table->unsignedBigInteger('client_updated');
            $table->timestamps();
            $table->unique(['user_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planner_user_plans');
    }
};
