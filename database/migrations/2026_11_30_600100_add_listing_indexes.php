<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Composite indexes for the public archives (status + sort column), the
 * moderation counters shown on every /admin page, and the admin/digest lists.
 */
return new class extends Migration
{
    private const INDEXES = [
        'routes' => [['status', 'published_at'], ['status', 'updated_at']],
        'guides' => [['status', 'published_at']],
        'actions' => [['status', 'published_at']],
        'refuges' => [['status', 'created_at']],
        'trail_reports' => [['moderation_status', 'created_at']],
        'water_reports' => [['moderation_status', 'created_at']],
        'water_points' => [['status']],
        'contact_messages' => [['created_at']],
        'users' => [['created_at']],
        'organization_members' => [['status']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $columns) {
                $name = $this->name($table, $columns);
                if (array_diff($columns, Schema::getColumnListing($table)) !== [] || Schema::hasIndex($table, $name)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $columns) {
                $name = $this->name($table, $columns);
                if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }

    private function name(string $table, array $columns): string
    {
        return 'perf_'.$table.'_'.implode('_', $columns).'_index';
    }
};
