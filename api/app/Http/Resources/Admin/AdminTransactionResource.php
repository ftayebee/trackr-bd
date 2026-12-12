<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\TransactionResource;
use Illuminate\Http\Request;

class AdminTransactionResource extends TransactionResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'checkout_url' => $this->checkout_url,
            'billing_email' => $this->whenLoaded('billable', fn () => $this->billable?->email),
            'customer' => $this->whenLoaded('workspace', fn () => $this->workspace ? ['id' => $this->workspace->id, 'name' => $this->workspace->name] : null),
            'paddle_subscription_id' => $this->paddle_subscription_id,
            'paddle_url' => 'https://'.(config('cashier.sandbox') ? 'sandbox-' : '').'vendors.paddle.com/transactions-v2/'.$this->paddle_id,
        ];
    }
}
