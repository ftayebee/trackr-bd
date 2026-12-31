<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coupon codes: a discount on the first payment of a new subscription. A redemption is written when a checkout
 * starts with the code and gets its redeemed_at when the payment arrives; the invoice keeps the code and the
 * amount taken off, so its document can show them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('note')->nullable();
            $table->string('type', 10); // percent | fixed
            $table->unsignedInteger('value'); // percent: 1-99; fixed: minor units of its currency
            $table->string('currency', 3)->nullable(); // fixed only: BDT or USD
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->boolean('new_customers_only')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('currency', 3);
            $table->unsignedInteger('full_minor');
            $table->unsignedInteger('discount_minor');
            $table->foreignId('gateway_subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('gateway_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_id')->nullable()->index(); // the Paddle discount or Stripe coupon made for this checkout
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();
            $table->unique(['coupon_id', 'workspace_id']);
        });

        Schema::table('gateway_invoices', function (Blueprint $table) {
            $table->string('coupon_code', 40)->nullable()->after('amount_minor');
            $table->unsignedInteger('discount_minor')->default(0)->after('coupon_code');
        });
    }

    public function down(): void
    {
        Schema::table('gateway_invoices', function (Blueprint $table) {
            $table->dropColumn(['coupon_code', 'discount_minor']);
        });
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
