<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Together / Live tables, mirrored 1:1 from the legacy nkj_altaroam_* tables
 * (same columns, defaults and ids) because the mobile API returns them as-is.
 * outing_id = 0 means "no outing", so those columns carry no foreign keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('route_id');
            $table->unsignedBigInteger('creator_id')->index();
            $table->date('outing_date')->index();
            $table->time('start_time');
            $table->string('meeting_point', 240);
            $table->unsignedTinyInteger('slots')->default(1);
            $table->string('pace', 20);
            $table->string('note', 600)->default('');
            $table->string('status', 20)->default('open');
            $table->dateTime('planned_return')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->index(['route_id', 'status']);
        });

        Schema::create('outing_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outing_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('role', 20)->default('participant');
            $table->dateTime('joined_at');
            $table->unique(['outing_id', 'user_id']);
        });

        Schema::create('outing_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outing_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('status', 20)->default('pending');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->unique(['outing_id', 'user_id']);
            $table->index(['outing_id', 'status']);
        });

        Schema::create('outing_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outing_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('body', 1500);
            $table->dateTime('created_at');
            $table->index(['outing_id', 'id']);
        });

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->unsignedBigInteger('blocker_id');
            $table->unsignedBigInteger('blocked_id')->index();
            $table->dateTime('created_at');
            $table->primary(['blocker_id', 'blocked_id']);
        });

        Schema::create('user_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reporter_id');
            $table->unsignedBigInteger('reported_id');
            $table->unsignedBigInteger('outing_id')->default(0);
            $table->string('reason', 500);
            $table->string('status', 20)->default('open');
            $table->dateTime('created_at');
            $table->index(['reported_id', 'status']);
        });

        Schema::create('emergency_cards', function (Blueprint $table) {
            $table->id();
            $table->char('share_token', 48)->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('route_id');
            $table->unsignedBigInteger('outing_id')->default(0);
            $table->string('trip_status', 20)->default('planned');
            $table->dateTime('planned_start')->nullable();
            $table->dateTime('planned_return')->nullable();
            $table->dateTime('checkin_deadline')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('altitude', 9, 2)->nullable();
            $table->string('emergency_note', 1000)->default('');
            $table->dateTime('created_at');
            $table->dateTime('expires_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['emergency_cards', 'user_reports', 'user_blocks', 'outing_messages', 'outing_interests', 'outing_members', 'outings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
