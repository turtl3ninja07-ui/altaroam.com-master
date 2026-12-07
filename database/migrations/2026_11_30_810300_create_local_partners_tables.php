<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Local partners (guides, outfitters, guesthouses, taverns, transport) shown on
 * route / refuge / region pages and the /partners directory, with sponsored
 * placements, an outbound click counter and "Become a partner" inquiries.
 * Not to be confused with route_partners (EcoSystem organisations on a trail).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_partners', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 200)->unique();
            $table->string('category', 20)->index(); // guide | outfitter | guesthouse | tavern | transport | other
            $table->string('status', 20)->default('published');
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('logo_media_id')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('email', 191)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('location')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('featured')->default(false);
            $table->boolean('sponsored')->default(false);
            $table->date('sponsored_from')->nullable();
            $table->date('sponsored_until')->nullable();
            $table->integer('sort')->default(0);
            $table->text('admin_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Where a partner is shown: routes, refuges, route regions, refuge regions
        Schema::create('local_partner_links', function (Blueprint $table) {
            $table->foreignId('local_partner_id')->constrained()->cascadeOnDelete();
            $table->morphs('linkable');
            $table->primary(['local_partner_id', 'linkable_type', 'linkable_id'], 'local_partner_links_primary');
        });

        Schema::create('local_partner_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('local_partner_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('target', 20); // website | phone | email
            $table->unsignedInteger('clicks')->default(0);
            $table->unique(['local_partner_id', 'day', 'target']);
        });

        Schema::create('partner_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('contact_name');
            $table->string('email', 191);
            $table->string('phone', 50)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('category', 20)->nullable();
            $table->string('area')->nullable();
            $table->text('message')->nullable();
            $table->string('locale', 5)->default('el');
            $table->string('status', 20)->default('new'); // new | contacted | archived
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_inquiries');
        Schema::dropIfExists('local_partner_clicks');
        Schema::dropIfExists('local_partner_links');
        Schema::dropIfExists('local_partners');
    }
};
