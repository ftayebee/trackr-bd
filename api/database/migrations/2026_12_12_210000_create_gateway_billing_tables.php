<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Billing for every gateway except Paddle (which keeps Cashier's tables): one subscription per
 * billed container, one invoice per period, one attempt per redirect to a gateway.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('container_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('interval', 8);
            $table->string('gateway', 16);
            $table->char('currency', 3);
            $table->unsignedInteger('amount_minor');
            $table->string('status', 12)->default('pending');
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->foreignId('scheduled_plan_id')->nullable()->constrained('plans');
            $table->string('scheduled_interval', 8)->nullable();
            $table->string('external_id')->nullable()->index();
            $table->string('external_customer_id')->nullable();
            $table->string('external_item_id')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['container_id', 'status']);
            $table->index(['status', 'current_period_end']);
        });

        Schema::create('gateway_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique();
            $table->foreignId('gateway_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('container_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('interval', 8);
            $table->char('currency', 3);
            $table->unsignedInteger('amount_minor');
            $table->string('status', 12)->default('open');
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_gateway', 16)->nullable();
            $table->string('reference')->nullable();
            $table->string('pay_token', 40)->unique();
            $table->timestamps();
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('gateway_payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gateway_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 16);
            $table->string('tran_id', 40)->unique();
            $table->string('status', 12)->default('started');
            $table->string('external_id')->nullable();
            $table->string('reference')->nullable();
            $table->string('failure_reason')->nullable();
            $table->json('response')->nullable();
            $table->timestamps();
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('price_bdt_month')->nullable();
            $table->unsignedInteger('price_bdt_year')->nullable();
        });
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('billing_phone', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('billing_phone'));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['price_bdt_month', 'price_bdt_year']));
        Schema::dropIfExists('gateway_payment_attempts');
        Schema::dropIfExists('gateway_invoices');
        Schema::dropIfExists('gateway_subscriptions');
    }
};
