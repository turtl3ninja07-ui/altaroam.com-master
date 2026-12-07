<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-user app state (legacy usermeta altaroam_mobile_*)
        Schema::create('favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('route_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'route_id']);
        });

        Schema::create('route_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('route_id');
            // Client-supplied and unvalidated in the legacy API, so stored verbatim
            $table->string('completed_at', 100)->default('');
            $table->string('duration', 255)->default('');
            $table->text('note')->nullable();
            $table->string('saved_at', 40);
            $table->unique(['user_id', 'route_id']);
        });

        Schema::create('route_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('route_id');
            $table->text('note');
            $table->string('updated_at', 40);
            $table->unique(['user_id', 'route_id']);
        });

        Schema::create('route_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('payload');
            $table->timestamp('updated_at')->nullable();
        });

        // Field intelligence (legacy CPTs alt_trail_report / alt_water_point / alt_water_report / collections)
        Schema::create('trail_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('categories');
            $table->string('comment', 1000)->default('');
            $table->string('trail_rating', 20)->default('');
            $table->string('marking_rating', 20)->default('');
            $table->string('water_status', 20)->default('');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedBigInteger('photo_media_id')->nullable();
            $table->string('severity', 20)->nullable();
            $table->string('maintenance_status', 20)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('moderation_status', 20)->default('pending');
            $table->timestamps();
            $table->index(['route_id', 'moderation_status']);
        });

        Schema::create('water_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('point_type', 30)->nullable();
            $table->text('notes')->nullable();
            $table->integer('sort')->default(0);
            $table->string('status', 20)->default('published');
            $table->timestamps();
        });

        Schema::create('water_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('water_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);
            $table->text('comment')->nullable();
            $table->string('moderation_status', 20)->default('pending');
            $table->timestamps();
        });

        Schema::create('route_collections', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->text('description')->nullable();
            $table->string('type', 30)->nullable();
            $table->unsignedBigInteger('thumbnail_media_id')->nullable();
            $table->integer('sort')->default(0);
            $table->string('status', 20)->default('published');
            $table->timestamps();
        });

        Schema::create('collection_route', function (Blueprint $table) {
            $table->foreignId('route_collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['route_collection_id', 'route_id']);
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 191)->unique();
            $table->string('source', 50)->nullable();
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email', 191);
            $table->string('subject')->nullable();
            $table->text('message');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 500)->unique();
            $table->string('to_path', 500);
            $table->unsignedSmallInteger('status')->default(301);
        });

        Schema::create('legacy_id_map', function (Blueprint $table) {
            $table->string('wp_type', 40);
            $table->unsignedBigInteger('wp_id')->index();
            $table->string('model', 60);
            $table->unsignedBigInteger('model_id');
            $table->primary(['wp_type', 'wp_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['settings', 'legacy_id_map', 'redirects', 'contact_messages', 'newsletter_subscribers', 'collection_route', 'route_collections', 'water_reports', 'water_points', 'trail_reports', 'route_drafts', 'route_notes', 'route_completions', 'favorites'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
