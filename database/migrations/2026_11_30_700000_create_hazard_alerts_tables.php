<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trail closures and hazard alerts (admin-managed). An alert applies to the routes,
 * refuges and route regions it is attached to, and/or to everything within
 * radius_km of a centre point. English title/body live in `translations`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hazard_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // closure | fire_risk | snow | flood | rockfall | other
            $table->string('severity', 20)->default('warning'); // info | warning | danger
            $table->string('title');
            $table->text('body')->nullable();
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_until')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('radius_km', 6, 2)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('status', 20)->default('draft'); // draft | published
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'valid_until']);
        });

        Schema::create('hazard_alert_route', function (Blueprint $table) {
            $table->foreignId('hazard_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->primary(['hazard_alert_id', 'route_id']);
        });

        Schema::create('hazard_alert_refuge', function (Blueprint $table) {
            $table->foreignId('hazard_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('refuge_id')->constrained()->cascadeOnDelete();
            $table->primary(['hazard_alert_id', 'refuge_id']);
        });

        Schema::create('hazard_alert_route_region', function (Blueprint $table) {
            $table->foreignId('hazard_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_region_id')->constrained()->cascadeOnDelete();
            $table->primary(['hazard_alert_id', 'route_region_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hazard_alert_route_region');
        Schema::dropIfExists('hazard_alert_refuge');
        Schema::dropIfExists('hazard_alert_route');
        Schema::dropIfExists('hazard_alerts');
    }
};
