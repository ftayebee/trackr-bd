<?php

namespace App\Http\Resources\Admin;

use App\Models\CustomerInvite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CustomerInvite */
class AdminCustomerInviteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $invoice = $this->invoice;

        return [
            'id' => $this->id,
            'status' => $this->accepted_at ? 'accepted' : ($this->expires_at->isPast() ? 'expired' : 'pending'),
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email] : null,
            'workspace' => $this->workspace ? ['id' => $this->workspace->id, 'name' => $this->workspace->name] : null,
            'container_id' => $this->container_id,
            'plan' => $this->plan ? ['id' => $this->plan->id, 'code' => $this->plan->code, 'name' => $this->plan->name] : null,
            'interval' => $this->interval,
            'invoice' => $invoice ? [
                'id' => $invoice->id, 'number' => $invoice->number, 'status' => $invoice->status,
                'amount_minor' => (int) $invoice->amount_minor, 'currency' => $invoice->currency, 'due_at' => $invoice->due_at,
            ] : null,
            'inviter' => $this->inviter?->name,
            'message' => $this->message,
            'expires_at' => $this->expires_at,
            'accepted_at' => $this->accepted_at,
            'sent_at' => $this->sent_at,
            'created_at' => $this->created_at,
        ];
    }
}
