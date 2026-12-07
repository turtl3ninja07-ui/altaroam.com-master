<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // id = legacy WP attachment ID
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 20)->default('public');
            $table->string('path', 500);
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->json('sizes')->nullable();
            $table->string('alt', 500)->nullable();
            $table->string('title', 255)->nullable();
            $table->text('caption')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->nullableMorphs('attached_to');
            $table->timestamps();
        });

        // Term tables keep the WP term_id
        foreach (['route_regions', 'refuge_regions'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug', 200)->unique();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->text('description')->nullable();
                $table->integer('sort')->default(0);
                $table->string('seo_title')->nullable();
                $table->string('seo_description')->nullable();
            });
        }

        foreach (['activities', 'action_categories', 'organization_types', 'organization_categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug', 200)->unique();
                $table->integer('sort')->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (['organization_categories', 'organization_types', 'action_categories', 'activities', 'refuge_regions', 'route_regions', 'media'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
