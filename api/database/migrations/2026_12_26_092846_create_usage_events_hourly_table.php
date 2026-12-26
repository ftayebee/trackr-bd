<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event counts per container per UTC hour, copied (not added) from the gateway's Redis counters.
 * GA4 names are case-sensitive, so `event` has a binary collation: the default one would merge "Purchase"
 * into "purchase".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_events_hourly', function (Blueprint $table) {
            $table->uuid('container_id');
            $table->dateTime('hour')->index();
            $table->string('event', 64)->collation('utf8mb4_nopad_bin');
            $table->unsignedBigInteger('count')->default(0);
            $table->primary(['container_id', 'hour', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_events_hourly');
    }
};
