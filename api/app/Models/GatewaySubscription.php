<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A container billed through a gateway other than Paddle. Taka gateways are prepaid per period and
 * renewed by invoice; Stripe mirrors a real Stripe subscription.
 */
#[Fillable([
    'container_id', 'workspace_id', 'plan_id', 'interval', 'gateway', 'currency', 'amount_minor', 'status',
    'current_period_start', 'current_period_end', 'cancel_at_period_end', 'scheduled_plan_id', 'scheduled_interval',
    'external_id', 'external_customer_id', 'external_item_id', 'grace_ends_at', 'ended_at',
])]
class GatewaySubscription extends Model
{
    public const LIVE = ['active', 'past_due'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'cancel_at_period_end' => 'boolean',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class)->withTrashed();
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function scheduledPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'scheduled_plan_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(GatewayInvoice::class);
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }
}
