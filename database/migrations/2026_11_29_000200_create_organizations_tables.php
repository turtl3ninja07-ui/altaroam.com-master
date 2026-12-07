<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // EcoSystem partner profiles (WP alt_ecosystem); id = WP post ID
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->string('profile_slug', 200)->nullable()->index();
            $table->string('status', 20)->default('draft')->index();
            $table->string('dashboard_status', 20)->default('draft');
            $table->string('subtitle', 500)->nullable();
            $table->text('mission')->nullable();
            $table->text('vision')->nullable();
            $table->string('location')->nullable();
            $table->string('since', 20)->nullable();
            $table->string('partner_level', 50)->nullable();
            $table->string('member_type', 50)->nullable();
            $table->json('focus_keywords')->nullable();
            $table->string('email', 191)->nullable();
            foreach (['website', 'facebook', 'instagram', 'linkedin', 'youtube', 'strava', 'tiktok'] as $network) {
                $table->string("{$network}_url", 500)->nullable();
            }
            foreach (['logo', 'hero', 'cover', 'cta_watermark'] as $image) {
                $table->unsignedBigInteger("{$image}_media_id")->nullable();
            }
            foreach (['gallery', 'achievements', 'highlights', 'projects', 'timeline'] as $block) {
                $table->json($block)->nullable();
            }
            foreach (['routes', 'actions', 'guides', 'areas', 'contributors'] as $counter) {
                $table->unsignedInteger("{$counter}_count")->nullable();
            }
            $table->string('main_cta_label')->nullable();
            $table->string('main_cta_url', 500)->nullable();
            $table->string('volunteer_title')->nullable();
            $table->text('volunteer_text')->nullable();
            $table->string('volunteer_button')->nullable();
            $table->string('volunteer_url', 500)->nullable();
            foreach (['about', 'achievements', 'projects', 'timeline', 'gallery', 'members', 'footer_cta'] as $section) {
                $table->boolean("show_{$section}")->default(true);
            }
            $table->boolean('home_featured')->default(false)->index();
            $table->integer('home_order')->default(0);
            $table->string('connected_mode', 20)->default('auto');
            $table->string('living_profile_mode', 20)->nullable();
            $table->json('ai_import')->nullable();
            $table->boolean('demo_mode')->default(false);
            $table->string('demo_token', 64)->nullable()->unique();
            $table->longText('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('organization_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->string('status', 20)->default('approved');
            $table->timestamp('joined_at')->nullable();
            $table->unique(['organization_id', 'user_id']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('organization_content_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->json('payload');
            $table->string('context', 50)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('organization_organization_type', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['organization_id', 'organization_type_id']);
        });

        Schema::create('organization_organization_category', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained(indexName: 'org_org_category_org_fk')->cascadeOnDelete();
            $table->foreignId('organization_category_id')->constrained(indexName: 'org_org_category_cat_fk')->cascadeOnDelete();
            $table->primary(['organization_id', 'organization_category_id']);
        });
    }

    public function down(): void
    {
        foreach (['organization_organization_category', 'organization_organization_type', 'organization_content_backups', 'organization_members', 'organizations'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
