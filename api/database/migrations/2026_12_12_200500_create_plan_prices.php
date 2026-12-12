<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prices move from two columns on plans to plan_prices rows, so a price change can create a new
 * Paddle price while subscribers keep the old one. Retired feature flags are dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('interval', 8);
            $table->unsignedInteger('amount_cents');
            $table->string('paddle_price_id')->nullable()->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['plan_id', 'interval', 'active']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->string('paddle_product_id')->nullable()->after('public');
            $table->text('paddle_sync_error')->nullable()->after('paddle_product_id');
            $table->timestamp('retired_at')->nullable()->after('paddle_sync_error');
        });

        $now = now();
        foreach (DB::table('plans')->get() as $plan) {
            foreach (['month' => $plan->price_monthly_cents, 'year' => $plan->price_annual_cents] as $interval => $amount) {
                if ($amount !== null) {
                    DB::table('plan_prices')->insert([
                        'plan_id' => $plan->id, 'interval' => $interval, 'amount_cents' => $amount,
                        'active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
            $features = array_values(array_diff(json_decode($plan->features ?? '[]', true) ?: [], ['grace_period', 'soft_block_over_limit']));
            DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features)]);
        }

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['price_monthly_cents', 'price_annual_cents']);
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('price_monthly_cents')->nullable();
            $table->unsignedInteger('price_annual_cents')->nullable();
        });
        foreach (DB::table('plan_prices')->where('active', true)->get() as $price) {
            DB::table('plans')->where('id', $price->plan_id)->update([
                $price->interval === 'month' ? 'price_monthly_cents' : 'price_annual_cents' => $price->amount_cents,
            ]);
        }
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn(['paddle_product_id', 'paddle_sync_error', 'retired_at']));
        Schema::dropIfExists('plan_prices');
    }
};
