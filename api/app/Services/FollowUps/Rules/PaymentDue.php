<?php

namespace App\Services\FollowUps\Rules;

use App\Models\GatewaySubscription;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use Carbon\CarbonInterface;

/**
 * A taka subscription's period ended unpaid. SMS only: the app already emails the overdue invoice. Once per
 * unpaid period. Card subscriptions billed through Paddle are not covered: Paddle chases those itself.
 */
class PaymentDue implements FollowUpRule
{
    public function due(CarbonInterface $now): iterable
    {
        $subscriptions = GatewaySubscription::query()
            ->where('status', 'past_due')
            ->whereBetween('current_period_end', [$now->copy()->subHours(Steps::WINDOW_HOURS), $now])
            ->whereHas('workspace', fn ($query) => $query->whereNull('suspended_at'))
            ->with('workspace.owner')
            ->lazyById(200);
        foreach ($subscriptions as $subscription) {
            $owner = $subscription->workspace->owner;
            if (Owners::includes($owner) && Steps::within($subscription->current_period_end, $now)) {
                yield new Due($owner, 'payment_due', "sub:{$subscription->id}:{$subscription->current_period_end->timestamp}",
                    channels: ['sms'],
                    params: ['workspace' => $subscription->workspace->name, 'url' => Links::app('/billing')]);
            }
        }
    }
}
