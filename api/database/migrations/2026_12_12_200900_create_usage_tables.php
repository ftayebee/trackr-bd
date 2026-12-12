<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Requests per container per UTC hour, copied (not added) from the gateway's Redis counters.
        Schema::create('usage_hourly', function (Blueprint $table) {
            $table->uuid('container_id');
            $table->dateTime('hour');
            $table->unsignedBigInteger('requests')->default(0);
            $table->primary(['container_id', 'hour']);
        });

        Schema::table('containers', function (Blueprint $table) {
            $table->dateTime('period_started_at')->nullable()->after('limit_state');
            $table->dateTime('period_ends_at')->nullable()->after('period_started_at')->index();
            $table->unsignedBigInteger('period_requests')->default(0)->after('period_ends_at');
            $table->dateTime('grace_started_at')->nullable()->after('period_requests');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropIndex(['period_ends_at']);
            $table->dropColumn(['period_started_at', 'period_ends_at', 'period_requests', 'grace_started_at']);
        });
        Schema::dropIfExists('usage_hourly');
    }
};
