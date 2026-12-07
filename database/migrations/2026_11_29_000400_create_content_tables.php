<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // All ids = WP post IDs
        Schema::create('refuges', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->string('status', 20)->default('published');
            $table->foreignId('refuge_region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mountain')->nullable();
            $table->string('location')->nullable();
            $table->string('elevation_raw', 50)->nullable();
            $table->integer('elevation_m')->nullable();
            $table->string('beds_raw', 50)->nullable();
            $table->string('notes')->nullable();
            $table->string('contact_info')->nullable();
            $table->string('region_name', 100)->nullable();
            $table->longText('body')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['refuge_region_id', 'status']);
        });

        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->string('status', 20)->default('published');
            $table->timestamp('published_at')->nullable();
            $table->text('excerpt')->nullable();
            $table->text('subtitle')->nullable();
            $table->string('category', 30)->nullable();
            $table->boolean('show_navigator')->default(true);
            $table->string('reading_time', 50)->nullable();
            $table->unsignedBigInteger('thumbnail_media_id')->nullable();
            $table->boolean('source_enabled')->default(false);
            $table->string('source_mode', 20)->nullable();
            $table->foreignId('source_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('source_external_name')->nullable();
            $table->string('source_external_url', 500)->nullable();
            $table->unsignedBigInteger('source_external_logo_media_id')->nullable();
            $table->text('source_text')->nullable();
            $table->longText('body')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('guide_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guide_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('title')->nullable();
            $table->longText('content')->nullable();
            $table->unsignedBigInteger('image_media_id')->nullable();
            $table->string('box_type', 20)->default('none');
            $table->longText('box_content')->nullable();
            $table->unique(['guide_id', 'position']);
        });

        // Δράσεις (WP draseis)
        Schema::create('actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->string('status', 20)->default('published');
            $table->timestamp('published_at')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('type', 20)->nullable()->index();
            $table->text('subtitle')->nullable();
            $table->string('date_label', 100)->nullable();
            $table->date('starts_on')->nullable();
            foreach (['location', 'participants', 'duration', 'level', 'partner_name', 'cta_text'] as $string) {
                $table->string($string)->nullable();
            }
            foreach (['intro', 'learnings', 'takeaway', 'body'] as $text) {
                $table->longText($text)->nullable();
            }
            $table->unsignedBigInteger('partner_logo_media_id')->nullable();
            $table->string('cta_url', 500)->nullable();
            $table->unsignedBigInteger('thumbnail_media_id')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('action_gallery_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('action_action_category', function (Blueprint $table) {
            $table->foreignId('action_id')->constrained()->cascadeOnDelete();
            $table->foreignId('action_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['action_id', 'action_category_id']);
        });

        // Geographic labels for route intelligence (WP ar_landscape)
        Schema::create('landscapes', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->string('label')->nullable();
            $table->string('narrative_label')->nullable();
            $table->json('aliases')->nullable();
            $table->string('type', 30)->nullable();
            $table->decimal('north', 9, 6)->nullable();
            $table->decimal('south', 9, 6)->nullable();
            $table->decimal('east', 9, 6)->nullable();
            $table->decimal('west', 9, 6)->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('title_eligible')->default(true);
            $table->timestamps();
            $table->index(['north', 'south', 'east', 'west']);
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('title');
            $table->string('slug', 200);
            $table->string('locale', 5)->default('el');
            $table->unsignedBigInteger('translation_group_id')->nullable()->index();
            $table->string('template', 50)->nullable();
            $table->longText('body')->nullable();
            $table->json('blocks')->nullable();
            $table->string('status', 20)->default('published');
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->unsignedBigInteger('og_image_media_id')->nullable();
            $table->timestamps();
            $table->unique(['locale', 'slug']);
        });
    }

    public function down(): void
    {
        foreach (['pages', 'landscapes', 'action_action_category', 'action_gallery_images', 'actions', 'guide_sections', 'guides', 'refuges'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
