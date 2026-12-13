<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The end date the "plan ends soon" email was last sent for, so hourly runs send it once per date. */
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->timestamp('plan_ending_notified_for')->nullable()->after('comped_until');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn('plan_ending_notified_for');
        });
    }
};
