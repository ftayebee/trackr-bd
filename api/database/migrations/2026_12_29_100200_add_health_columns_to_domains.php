<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Active custom domains are rechecked every hour. failing_since is set once two checks in a row found the DNS
 * record gone or pointing elsewhere, and holds the time of the first of them; a good check empties it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->timestamp('health_checked_at')->nullable()->after('verified_at');
            $table->timestamp('health_failed_at')->nullable()->after('health_checked_at');
            $table->timestamp('failing_since')->nullable()->after('health_failed_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropIndex(['failing_since']);
            $table->dropColumn(['health_checked_at', 'health_failed_at', 'failing_since']);
        });
    }
};
