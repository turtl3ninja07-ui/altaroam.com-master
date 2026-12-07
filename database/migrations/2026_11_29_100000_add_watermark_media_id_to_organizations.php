<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Hero watermark image (legacy _alt_eco_watermark_id was shown in the dashboard but never saved)
    public function up(): void
    {
        if (! Schema::hasColumn('organizations', 'watermark_media_id')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->unsignedBigInteger('watermark_media_id')->nullable()->after('cta_watermark_media_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('organizations', 'watermark_media_id')) {
            Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('watermark_media_id'));
        }
    }
};
