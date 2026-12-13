<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            // Set by the usage rollup the first time the gateway counts a request; the setup
            // checklist uses it for "Test and go live".
            $table->timestamp('first_request_at')->nullable()->after('provisioned_at');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn('first_request_at');
        });
    }
};
