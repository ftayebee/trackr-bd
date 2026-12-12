<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            // Set when the container has more custom domains than its plan allows.
            $table->dateTime('domains_grace_until')->nullable()->after('grace_started_at')->index();
        });
        Schema::table('domains', function (Blueprint $table) {
            $table->dateTime('over_limit_since')->nullable()->after('status_reason');
            // The status to return to when the domain fits the plan again.
            $table->string('status_before_limit', 32)->nullable()->after('over_limit_since');
        });
    }

    public function down(): void
    {
        Schema::table('domains', fn (Blueprint $table) => $table->dropColumn(['over_limit_since', 'status_before_limit']));
        Schema::table('containers', function (Blueprint $table) {
            $table->dropIndex(['domains_grace_until']);
            $table->dropColumn('domains_grace_until');
        });
    }
};
