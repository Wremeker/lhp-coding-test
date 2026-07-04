<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supports the cell-based geocode backfill: each processed cell updates
     * pending events by coordinate range, which needs (geocoded_at IS NULL,
     * latitude range, longitude) to be an index scan rather than a full
     * table scan. Safe to drop once the backfill is complete.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->index(['geocoded_at', 'latitude', 'longitude'], 'events_geocode_backfill_index');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex('events_geocode_backfill_index');
        });
    }
};
