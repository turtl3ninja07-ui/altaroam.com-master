<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // id = WP post ID (exposed by the mobile API)
        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->unsignedBigInteger('thumbnail_media_id')->nullable();

            // Free-text stats keep the raw value next to the parsed one
            $table->string('distance_raw', 100)->nullable();
            $table->decimal('distance_km', 7, 2)->nullable()->index();
            $table->string('duration_raw', 150)->nullable();
            $table->unsignedInteger('duration_minutes')->nullable()->index();
            $table->string('elevation_raw', 150)->nullable();
            $table->integer('ascent_m')->nullable();
            $table->integer('descent_m')->nullable();
            $table->integer('max_altitude_m')->nullable();
            $table->string('difficulty', 20)->nullable()->index();
            $table->string('difficulty_raw', 50)->nullable();
            $table->string('season')->nullable();
            $table->text('overview')->nullable();
            $table->mediumText('description')->nullable();
            foreach (['highlights', 'tips', 'gear', 'extra_info', 'attention'] as $text) {
                $table->text($text)->nullable();
            }
            foreach (['location', 'start_point', 'end_point', 'suitable_for'] as $string) {
                $table->string($string)->nullable();
            }
            $table->string('route_type', 150)->nullable();
            $table->string('primary_activity', 30)->nullable();
            $table->text('wikiloc_embed_raw')->nullable();
            $table->unsignedBigInteger('wikiloc_id')->nullable();
            $table->json('social_links')->nullable();

            $table->decimal('start_lat', 10, 7)->nullable();
            $table->decimal('start_lng', 10, 7)->nullable();
            $table->string('parking_name')->nullable();
            $table->decimal('parking_lat', 10, 7)->nullable();
            $table->decimal('parking_lng', 10, 7)->nullable();
            $table->string('last_car_point')->nullable();
            $table->string('access_type')->nullable();
            $table->string('access_road')->nullable();
            $table->integer('gpx_min_ele')->nullable();
            $table->integer('gpx_max_ele')->nullable();

            // Authority / Trail Passport
            $table->string('source', 20)->default('community')->index();
            $table->foreignId('managed_by_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('certification_type', 30)->nullable();
            $table->string('certification_body')->nullable();
            $table->string('official_source_url', 500)->nullable();
            $table->string('trail_status', 30)->default('unknown');
            $table->string('trail_condition', 30)->default('unknown');
            $table->string('trail_marking', 30)->default('unknown');
            $table->text('trail_warning')->nullable();
            foreach (['last_verified_at', 'last_inspection_at', 'last_maintenance_at', 'next_inspection_at'] as $date) {
                $table->date($date)->nullable();
            }
            $table->json('data_quality')->nullable();
            $table->string('verification_status', 30)->nullable();
            $table->text('verification_note')->nullable();

            $table->string('format', 20)->default('single');
            $table->unsignedSmallInteger('total_days')->nullable();
            $table->string('long_distance_type', 150)->nullable();

            $table->boolean('is_autosave_draft')->default(false);
            $table->timestamp('autosaved_at')->nullable();
            $table->boolean('demo_mode')->default(false);
            $table->string('demo_token', 64)->nullable()->unique();

            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            // Unmapped legacy meta, kept so nothing is lost in the import
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
            // SQLite (local preview without MySQL) has no FULLTEXT indexes
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->fullText(['title', 'overview', 'description']);
            }
        });

        Schema::create('route_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('day')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('title')->nullable();
            $table->string('start')->nullable();
            $table->string('finish')->nullable();
            $table->decimal('distance_km', 7, 2)->nullable();
            $table->integer('ascent_m')->nullable();
            $table->string('difficulty', 20)->nullable();
            $table->text('description')->nullable();
            $table->string('gpx_url', 500)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->foreignId('linked_route_id')->nullable()->constrained('routes')->nullOnDelete();
            $table->string('verification_status', 30)->nullable();
            $table->text('verification_reason')->nullable();
            $table->date('last_verified_at')->nullable();
            $table->string('managed_by')->nullable();
            $table->string('evidence_url', 500)->nullable();
            $table->text('attention')->nullable();
            $table->json('map_bounds')->nullable();
            $table->json('extra')->nullable();
            $table->index(['route_id', 'day']);
        });

        Schema::create('route_partners', function (Blueprint $table) {
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['route_id', 'organization_id']);
        });

        Schema::create('route_timeline_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('route_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->date('date')->nullable();
            $table->string('title')->nullable();
            $table->string('issuer')->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('route_gallery_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->unsignedBigInteger('media_id')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('route_gpx_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('disk', 20);
            $table->string('path', 500);
            $table->string('original_name')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->integer('min_ele')->nullable();
            $table->integer('max_ele')->nullable();
            $table->string('legacy_url', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('route_route_region', function (Blueprint $table) {
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_region_id')->constrained()->cascadeOnDelete();
            $table->primary(['route_id', 'route_region_id']);
        });

        Schema::create('activity_route', function (Blueprint $table) {
            $table->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->primary(['activity_id', 'route_id']);
        });
    }

    public function down(): void
    {
        foreach (['activity_route', 'route_route_region', 'route_gpx_files', 'route_gallery_images', 'route_certifications', 'route_timeline_entries', 'route_partners', 'route_stages', 'routes'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
