<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** History of OpenStreetMap pipeline runs (CLI and /admin/osm). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('osm_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 30)->index();
            $table->string('status', 20)->default('queued'); // queued | running | success | failed
            $table->boolean('dry_run')->default(false);
            $table->string('triggered_by', 10)->default('cli'); // cli | admin
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('options')->nullable();
            $table->json('stats')->nullable();
            $table->mediumText('log')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('osm_runs');
    }
};
