<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Editable copy for the region landing pages (/route-region/{slug}); English lives in translations. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('route_regions', function (Blueprint $table) {
            $table->unsignedBigInteger('hero_media_id')->nullable();
            $table->text('intro')->nullable();
            $table->text('best_season')->nullable();
            $table->text('getting_there')->nullable();
            // One question per block: first line = question, following lines = answer; blank line between blocks
            $table->text('faq')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('route_regions', function (Blueprint $table) {
            $table->dropColumn(['hero_media_id', 'intro', 'best_season', 'getting_there', 'faq']);
        });
    }
};
