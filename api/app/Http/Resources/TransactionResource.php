<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transaction */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $unpaid = in_array($this->status, ['billed', 'past_due', 'ready'], true);

        return [
            'id' => $this->id,
            'paddle_id' => $this->paddle_id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status,
            'total_cents' => (int) $this->total,
            'tax_cents' => (int) $this->tax,
            'currency' => $this->currency,
            'billed_at' => $this->billed_at,
            'refund_status' => $this->refund_status,
            'kind' => $this->kind,
            'pay_url' => $unpaid ? $this->checkout_url : null,
            'container' => $this->whenLoaded('container', fn () => $this->container ? ['id' => $this->container->id, 'name' => $this->container->name] : null),
        ];
    }
}
