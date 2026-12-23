<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-container limits an admin can set over the plan's: monthly requests and custom domains. Null means the
 * plan's own limit, so a container can stay on Free (or any plan) with higher or lower limits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->unsignedBigInteger('request_limit_override')->nullable()->after('comped_until');
            $table->unsignedInteger('domain_limit_override')->nullable()->after('request_limit_override');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn(['request_limit_override', 'domain_limit_override']);
        });
    }
};
