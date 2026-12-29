<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What follow-up emails and SMS need to know about a user: the language to write in, when they last opened
 * the dashboard, and what they agreed to receive. A consent is its date: empty means "no".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 2)->nullable()->after('email');
            $table->string('phone', 16)->nullable()->unique()->after('locale');
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->timestamp('sms_opt_in_at')->nullable()->after('phone_verified_at');
            $table->timestamp('marketing_opt_in_at')->nullable()->after('sms_opt_in_at');
            $table->timestamp('unsubscribed_at')->nullable()->after('marketing_opt_in_at');
            $table->timestamp('email_bounced_at')->nullable()->after('unsubscribed_at');
            $table->timestamp('last_seen_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['locale', 'phone', 'phone_verified_at', 'sms_opt_in_at', 'marketing_opt_in_at', 'unsubscribed_at', 'email_bounced_at', 'last_seen_at']);
        });
    }
};
