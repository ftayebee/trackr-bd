<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            // Fixed host port for the local Docker runtime. Docker keeps an explicit binding
            // across daemon restarts, so a route can never land on another tenant's container.
            $table->unsignedInteger('host_port')->nullable()->unique()->after('runtime');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropUnique(['host_port']);
            $table->dropColumn('host_port');
        });
    }
};
