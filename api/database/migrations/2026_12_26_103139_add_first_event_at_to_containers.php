<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a container's events were first counted, set once by the event rollup. The dashboard's "Counted since"
 * reads it, because the hourly rows themselves are pruned after 100 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->timestamp('first_event_at')->nullable()->after('first_request_at');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn('first_event_at');
        });
    }

    /** Takes the earliest hour already counted, for containers that have one. */
    public function backfill(): void
    {
        $firstHours = DB::table('usage_events_hourly')->selectRaw('container_id, MIN(hour) as first_hour')->groupBy('container_id');

        DB::table('containers')
            ->joinSub($firstHours, 'counted', fn (JoinClause $join) => $join->on('counted.container_id', 'containers.id'))
            ->whereNull('containers.first_event_at')
            ->update(['containers.first_event_at' => DB::raw('counted.first_hour')]);
    }
};
