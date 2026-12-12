<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Billing accounts are Cashier's billable: one per billing email, shared by every workspace that
 * bills to that email. Each paid container is one Cashier subscription of type "container:<uuid>".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->foreignId('billing_account_id')->nullable()->after('billing_country')->constrained()->nullOnDelete();
        });

        Schema::table('containers', function (Blueprint $table) {
            // Who pays for this container: set when a subscription is first applied (card checkout or
            // an admin's invoiced subscription). Webhooks from any other payer are ignored.
            $table->foreignId('billing_account_id')->nullable()->after('plan_id')->constrained()->nullOnDelete();
            $table->string('billing_state', 16)->nullable()->after('limit_state');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('last_event_at')->nullable();
            $table->boolean('paused_by_suspension')->default(false);
            $table->index('type');
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('event_type', 64);
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn(['last_event_at', 'paused_by_suspension']);
        });
        Schema::table('containers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('billing_account_id');
            $table->dropColumn('billing_state');
        });
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropConstrainedForeignId('billing_account_id'));
        Schema::dropIfExists('billing_accounts');
    }
};
