<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** One billing period of a gateway subscription: open until a verified payment marks it paid. */
#[Fillable([
    'gateway_subscription_id', 'workspace_id', 'container_id', 'plan_id', 'interval', 'currency', 'amount_minor',
    'coupon_code', 'discount_minor', 'status', 'period_start', 'period_end', 'due_at', 'paid_at', 'paid_gateway', 'reference',
])]
#[Hidden(['pay_token'])]
class GatewayInvoice extends Model
{
    protected static function booted(): void
    {
        static::creating(function (GatewayInvoice $invoice) {
            $invoice->pay_token ??= Str::random(40);
        });
        static::created(function (GatewayInvoice $invoice) {
            $invoice->forceFill(['number' => 'TRK-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT)])->saveQuietly();
        });
    }

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'discount_minor' => 'integer',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(GatewaySubscription::class, 'gateway_subscription_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(GatewayPaymentAttempt::class);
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
}
