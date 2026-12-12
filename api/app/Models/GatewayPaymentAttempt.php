<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One redirect of a customer to a gateway to pay an invoice. tran_id is what the gateway echoes back. */
#[Fillable(['gateway_invoice_id', 'gateway', 'tran_id', 'status', 'external_id', 'reference', 'failure_reason', 'response'])]
class GatewayPaymentAttempt extends Model
{
    protected function casts(): array
    {
        return ['response' => 'array'];
    }

    public static function newTranId(): string
    {
        return 'TRK'.now()->format('ymdHis').strtoupper(Str::random(8));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(GatewayInvoice::class, 'gateway_invoice_id');
    }
}
