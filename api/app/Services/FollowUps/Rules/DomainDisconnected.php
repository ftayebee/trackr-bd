<?php

namespace App\Services\FollowUps\Rules;

use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Messages;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use Carbon\CarbonInterface;

/**
 * A connected custom domain stopped pointing to Trackr (two hourly DNS checks in a row failed, see
 * DomainHealth). A service alert: email and SMS, sent even to someone who unsubscribed. Each outage alerts
 * once, and a record that keeps dropping alerts at most once a day.
 */
class DomainDisconnected implements FollowUpRule
{
    public function due(CarbonInterface $now): iterable
    {
        $domains = Domain::query()
            ->where('kind', 'custom')->where('status', DomainStatus::Active)
            ->where('failing_since', '>', $now->copy()->subHours(Steps::WINDOW_HOURS))
            ->whereHas('container.workspace', fn ($query) => $query->whereNull('suspended_at'))
            ->with('container.workspace.owner')
            ->lazyById(200);
        foreach ($domains as $domain) {
            $owner = $domain->container->workspace->owner;
            if (Owners::includes($owner) && Steps::within($domain->failing_since, $now)) {
                yield new Due($owner, 'domain_disconnected', "domain:{$domain->id}:{$domain->failing_since->format('Ymd')}",
                    channels: ['email', 'sms'],
                    params: ['host' => $domain->host, 'container' => $domain->container->name, 'url' => Links::app("/containers/{$domain->container->id}")],
                    urgent: in_array('domain_disconnected', Messages::URGENT, true));
            }
        }
    }
}
