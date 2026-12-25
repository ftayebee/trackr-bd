<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * One plan per customer account (workspace) instead of one per container. The workspace now holds the plan, comp,
 * billing state, custom request limit and the shared monthly request pool; each container's plan_id mirrors it.
 * Plans gain a container limit. Each workspace takes the highest plan among its containers; any other live
 * subscription is set to end at its period end, so nobody is charged twice or loses access.
 */
return new class extends Migration
{
    private const CONTAINER_LIMITS = [
        'free' => 1, 'starter' => 1, 'pro' => 2, 'plus' => 3, 'plusplus' => 5, 'business' => 5,
        'businessplus' => 10, 'enterprise' => 20, 'enterpriseplus' => 50,
    ];

    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('container_limit')->nullable()->after('domain_limit');
        });
        foreach (self::CONTAINER_LIMITS as $code => $limit) {
            DB::table('plans')->where('code', $code)->update(['container_limit' => $limit]);
        }

        Schema::table('workspaces', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('owner_id')->constrained('plans');
            $table->foreignId('comped_plan_id')->nullable()->after('plan_id')->constrained('plans')->nullOnDelete();
            $table->timestamp('comped_until')->nullable()->after('comped_plan_id');
            $table->timestamp('plan_ending_notified_for')->nullable()->after('comped_until');
            $table->string('billing_state')->nullable()->after('plan_ending_notified_for');
            $table->unsignedBigInteger('request_limit_override')->nullable()->after('billing_state');
            $table->timestamp('period_started_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->unsignedBigInteger('period_requests')->default(0);
            $table->string('limit_state')->default('ok');
            $table->timestamp('grace_started_at')->nullable();
        });

        Schema::table('gateway_subscriptions', function (Blueprint $table) {
            $table->dropForeign(['container_id']);
        });
        Schema::table('gateway_subscriptions', function (Blueprint $table) {
            $table->foreignUuid('container_id')->nullable()->change();
            $table->foreign('container_id')->references('id')->on('containers')->nullOnDelete();
        });
        if (! Schema::hasIndex('gateway_subscriptions', ['workspace_id', 'status'])) {
            Schema::table('gateway_subscriptions', fn (Blueprint $table) => $table->index(['workspace_id', 'status']));
        }

        $this->moveData();

        Schema::table('containers', function (Blueprint $table) {
            $table->dropForeign(['comped_plan_id']);
            $table->dropForeign(['billing_account_id']);
        });
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn(['comped_plan_id', 'comped_until', 'plan_ending_notified_for', 'billing_state', 'billing_account_id', 'request_limit_override', 'grace_started_at']);
        });
    }

    private function moveData(): void
    {
        $plans = DB::table('plans')->get()->keyBy('id');
        $default = DB::table('settings')->where('key', 'defaults.plan')->value('value');
        $defaultId = DB::table('plans')->where('code', is_string($default) ? trim($default, '"') : 'free')->value('id')
            ?? DB::table('plans')->where('code', 'free')->value('id');
        $rank = fn ($planId) => isset($plans[$planId]) ? [(int) $plans[$planId]->request_limit, (int) $plans[$planId]->price_bdt_month] : [-1, -1];

        foreach (DB::table('workspaces')->get() as $ws) {
            $containers = DB::table('containers')->where('workspace_id', $ws->id)->whereNull('deleted_at')->get();
            $best = $containers->sort(fn ($a, $b) => $rank($b->plan_id) <=> $rank($a->plan_id))->first();
            $planId = $best?->plan_id ?? $defaultId;
            $comped = $containers->whereNotNull('comped_plan_id');

            DB::table('workspaces')->where('id', $ws->id)->update([
                'plan_id' => $planId,
                'comped_plan_id' => $best?->comped_plan_id ?? ($comped->isNotEmpty() && $comped->contains('plan_id', $planId) ? $planId : null),
                'comped_until' => $best?->comped_plan_id ? $comped->max('comped_until') : null,
                'billing_state' => $best?->billing_state,
                'request_limit_override' => $containers->max('request_limit_override'),
                'plan_ending_notified_for' => $best?->plan_ending_notified_for,
                'billing_account_id' => $ws->billing_account_id ?? $best?->billing_account_id,
            ]);
            DB::table('containers')->where('workspace_id', $ws->id)->update(['plan_id' => $planId]);

            // Live subscriptions: the best container's keeps billing; any other ends at its period end.
            $keep = $best?->id;
            foreach (DB::table('gateway_subscriptions')->where('workspace_id', $ws->id)->whereIn('status', ['active', 'past_due'])->get() as $sub) {
                if ($sub->container_id === $keep) {
                    continue;
                }
                DB::table('gateway_subscriptions')->where('id', $sub->id)->update(['cancel_at_period_end' => true, 'scheduled_plan_id' => null, 'scheduled_interval' => null]);
                DB::table('gateway_invoices')->where('gateway_subscription_id', $sub->id)->where('status', 'open')
                    ->where('period_start', '>=', $sub->current_period_end)->update(['status' => 'void']);
                Log::warning('Account plans: an extra subscription ends at its period end', ['workspace' => $ws->id, 'subscription' => $sub->id]);
            }
            DB::table('gateway_subscriptions')->where('workspace_id', $ws->id)->where('status', 'pending')->where('container_id', '!=', $keep)
                ->update(['status' => 'canceled', 'ended_at' => now()]);

            foreach ($containers as $c) {
                $type = "container:{$c->id}";
                if ($c->id === $keep) {
                    DB::table('subscriptions')->where('type', $type)->update(['type' => "workspace:{$ws->id}"]);
                } elseif (DB::table('subscriptions')->where('type', $type)->whereIn('status', ['active', 'trialing', 'past_due', 'paused'])->exists()) {
                    Log::warning('Account plans: an extra Paddle subscription needs canceling in Paddle', ['workspace' => $ws->id, 'container' => $c->id]);
                    DB::table('subscriptions')->where('type', $type)->update(['type' => "retired:{$type}"]);
                }
            }
        }
        // Deleted containers' past subscriptions stay findable by their workspace.
        foreach (DB::table('containers')->whereNotNull('deleted_at')->get(['id', 'workspace_id']) as $c) {
            DB::table('subscriptions')->where('type', "container:{$c->id}")->update(['type' => "retired:container:{$c->id}"]);
        }
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->foreignId('comped_plan_id')->nullable()->after('plan_id')->constrained('plans')->nullOnDelete();
            $table->timestamp('comped_until')->nullable();
            $table->timestamp('plan_ending_notified_for')->nullable();
            $table->string('billing_state')->nullable();
            $table->foreignId('billing_account_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('request_limit_override')->nullable();
            $table->timestamp('grace_started_at')->nullable();
        });
        foreach (DB::table('workspaces')->get() as $ws) {
            DB::table('containers')->where('workspace_id', $ws->id)->update([
                'comped_plan_id' => $ws->comped_plan_id, 'comped_until' => $ws->comped_until, 'billing_state' => $ws->billing_state,
            ]);
        }
        // The (workspace_id, status) index stays: MariaDB now uses it for the workspace foreign key.
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
            $table->dropForeign(['comped_plan_id']);
            $table->dropColumn(['plan_id', 'comped_plan_id', 'comped_until', 'plan_ending_notified_for', 'billing_state', 'request_limit_override',
                'period_started_at', 'period_ends_at', 'period_requests', 'limit_state', 'grace_started_at']);
        });
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('container_limit');
        });
    }
};
