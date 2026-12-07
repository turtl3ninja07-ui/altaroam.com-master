<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public events calendar (group hikes, cleanups, workshops) run by EcoSystem
 * organisations or the AltaRoam team. Peer-to-peer "Together" outings from the
 * app stay in `outings` (mobile API contract) and are only listed alongside.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug', 200)->unique();
            $table->string('type', 20)->index(); // group_hike | cleanup | workshop | other
            $table->string('status', 20)->default('draft'); // draft | published | cancelled
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->foreignId('route_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('route_region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('meeting_point')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('capacity')->nullable(); // null = unlimited
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->unsignedBigInteger('thumbnail_media_id')->nullable();
            $table->string('contact_email', 191)->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email', 191);
            $table->string('phone', 50)->nullable();
            $table->unsignedTinyInteger('spots')->default(1);
            $table->string('status', 20); // confirmed | waitlist | cancelled
            $table->string('locale', 5)->default('el');
            $table->string('token', 64)->unique();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'email']);
            $table->index(['event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
        Schema::dropIfExists('events');
    }
};
