<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Opt-in: the gateway adds the visitor's IP address and country (X-GEO-*) to requests for the tagging server. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->boolean('geo_headers')->default(false)->after('gtm_serving_path');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn('geo_headers');
        });
    }
};
