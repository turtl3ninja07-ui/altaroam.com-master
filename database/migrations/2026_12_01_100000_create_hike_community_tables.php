<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Community layer on top of routes: hike logs (with photos placed on the map),
 * reports against logs, star ratings + perceived difficulty votes, and region
 * follows with a dedupe log of "new route in your region" emails.
 * Favorites ("saved routes") reuse the existing `favorites` table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hike_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->date('hiked_on');
            // Sanitized rich text (Html::sanitize) or plain text with newlines
            $table->text('report')->nullable();
            $table->json('conditions')->nullable();
            $table->boolean('is_public')->default(true);
            // published (visible when public) | reported (hidden pending review) | rejected (hidden)
            $table->string('moderation_status', 20)->default('published');
            $table->unsignedInteger('reports_count')->default(0);
            $table->timestamps();
            $table->index(['route_id', 'is_public', 'moderation_status', 'hiked_on'], 'hike_logs_route_visible_index');
            $table->index(['user_id', 'hiked_on']);
            $table->index(['moderation_status', 'created_at']);
        });

        Schema::create('hike_log_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hike_log_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('media_id');
            $table->unsignedBigInteger('route_id')->index();
            // Kept server-side only (the stored file has its EXIF removed)
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('location_source', 10)->nullable(); // exif | manual
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('hike_log_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hike_log_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 500)->default('');
            $table->timestamp('created_at')->nullable();
            $table->unique(['hike_log_id', 'user_id']);
        });

        Schema::create('route_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('difficulty', 10)->nullable(); // easy | moderate | hard
            $table->unsignedBigInteger('hike_log_id')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'route_id']);
            $table->index(['route_id', 'rating']);
        });

        Schema::create('region_follows', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_region_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'route_region_id']);
            $table->index('route_region_id');
        });

        Schema::create('region_route_notifications', function (Blueprint $table) {
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->primary(['route_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['region_route_notifications', 'region_follows', 'route_ratings', 'hike_log_reports', 'hike_log_photos', 'hike_logs'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
