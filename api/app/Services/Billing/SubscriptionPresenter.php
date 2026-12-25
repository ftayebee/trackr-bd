<?php

namespace App\Services\Billing;

use App\Models\Subscription;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

/** The one shape a subscription takes in admin lists and customer detail. */
class SubscriptionPresenter
{
    /** @param Collection<int, Subscription> $subs */
    public static function rows(Collection $subs): array
    {
        $subs->loadMissing(['items', 'billable']);
        $accounts = Workspace::withTrashed()->whereIn('id', $subs->map->workspaceId()->filter()->unique())->get()->keyBy('id');

        return $subs->map(fn (Subscription $s) => self::row($s, $accounts->get($s->workspaceId())))->all();
    }

    public static function row(Subscription $sub, ?Workspace $workspace): array
    {
        $price = $sub->planPrice();
        $scheduled = $sub->scheduledPrice();

        return [
            'id' => $sub->id,
            'paddle_id' => $sub->paddle_id,
            'status' => $sub->status,
            'plan' => $price ? ['code' => $price->plan->code, 'name' => $price->plan->name] : null,
            'interval' => $price?->interval,
            'amount_cents' => $price?->amount_cents,
            'mrr_cents' => $sub->mrrCents($price),
            'next_billed_at' => $sub->ends_at ? null : $sub->next_billed_at,
            'ends_at' => $sub->ends_at,
            'paused_at' => $sub->paused_at,
            'paused_by_suspension' => (bool) $sub->paused_by_suspension,
            'scheduled' => $scheduled ? ['plan' => ['code' => $scheduled->plan->code, 'name' => $scheduled->plan->name], 'interval' => $scheduled->interval, 'at' => $sub->scheduled_for] : null,
            'billing_email' => $sub->billable?->email,
            'customer' => $workspace ? ['id' => $workspace->id, 'name' => $workspace->name, 'deleted' => $workspace->trashed()] : null,
            'paddle_url' => $sub->paddleUrl(),
            'created_at' => $sub->created_at,
        ];
    }
}
