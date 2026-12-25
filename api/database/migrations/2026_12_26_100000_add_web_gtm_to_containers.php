<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer's web container ID and Tag serving path, saved so the "Load GTM from your domain" snippet
 * is there for the whole team on every device.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->string('web_gtm_id', 20)->nullable()->after('gtm_container_id');
            $table->string('gtm_serving_path', 200)->nullable()->after('web_gtm_id');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn(['web_gtm_id', 'gtm_serving_path']);
        });
    }
};
