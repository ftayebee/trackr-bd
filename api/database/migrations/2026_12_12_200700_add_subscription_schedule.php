<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('next_billed_at')->nullable();
            // A downgrade waits for the end of the paid period, then billing:apply-scheduled swaps it.
            $table->string('scheduled_price_id')->nullable();
            $table->timestamp('scheduled_for')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['scheduled_for']);
            $table->dropColumn(['next_billed_at', 'scheduled_price_id', 'scheduled_for']);
        });
    }
};
