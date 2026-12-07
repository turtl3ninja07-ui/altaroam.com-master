<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Local copies of images that used to be hot-linked (Cloudinary galleries)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->string('source_url', 500)->nullable()->after('caption')->index();
        });
        Schema::table('action_gallery_images', function (Blueprint $table) {
            $table->unsignedBigInteger('media_id')->nullable()->after('url');
        });
    }

    public function down(): void
    {
        Schema::table('action_gallery_images', fn (Blueprint $table) => $table->dropColumn('media_id'));
        Schema::table('media', function (Blueprint $table) {
            $table->dropIndex(['source_url']);
            $table->dropColumn('source_url');
        });
    }
};
