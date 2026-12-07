<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Legacy coordinates carry up to 8 decimals; the mobile API returns them verbatim
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            foreach (['start_lat', 'start_lng', 'parking_lat', 'parking_lng'] as $column) {
                $table->decimal($column, 11, 8)->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            foreach (['start_lat', 'start_lng', 'parking_lat', 'parking_lng'] as $column) {
                $table->decimal($column, 10, 7)->nullable()->change();
            }
        });
    }
};
