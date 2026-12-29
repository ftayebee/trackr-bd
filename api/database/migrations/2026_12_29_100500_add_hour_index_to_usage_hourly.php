<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The data-stopped follow-up reads the last few days of every container each hour: it looks rows up by hour. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usage_hourly', function (Blueprint $table) {
            $table->index('hour');
        });
    }

    public function down(): void
    {
        Schema::table('usage_hourly', function (Blueprint $table) {
            $table->dropIndex(['hour']);
        });
    }
};
