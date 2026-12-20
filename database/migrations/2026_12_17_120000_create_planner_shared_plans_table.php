<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trip planner v2 (/trips/plan-v2): shared plans. A plan is kept whole as the
 * planner's compressed payload; anyone with the link can view it and add a copy
 * to their own plans. Separate from trips/trip_items, so v1 is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planner_shared_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 12)->unique();
            $table->string('name', 120);
            $table->unsignedSmallInteger('days');
            $table->decimal('distance_km', 7, 1)->nullable();
            $table->string('format', 4)->default('v1');
            $table->longText('payload');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planner_shared_plans');
    }
};
