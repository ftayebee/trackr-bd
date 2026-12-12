<?php

namespace App\Services;

use App\Enums\DomainStatus;
use App\Models\Container;
use App\Models\Domain;
use App\Notifications\DomainLimitNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Notification;

/**
 * Custom domains above the plan's limit (after a downgrade, cancellation or comp end) keep
 * working for 14 days. Then the oldest `limit` domains stay and the rest go over_limit:
 * unrouted, not deleted. Back within the limit (upgrade or removal), they return.
 */
class DomainLimits
{
    public const GRACE_DAYS = 14;

    public function check(Container $c, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $c->loadMissing(['plan', 'workspace']);
        $limit = (int) $c->plan->domain_limit;
        $custom = $c->domains()->where('kind', 'custom')->orderBy('created_at')->orderBy('id')->get();
        $custom->each(fn (Domain $d) => $d->setRelation('container', $c));

        if ($custom->count() <= $limit) {
            $custom->each(fn (Domain $d) => $this->restore($d));
            if ($c->domains_grace_until) {
                $c->forceFill(['domains_grace_until' => null])->save();
            }

            return;
        }

        if (! $c->domains_grace_until) {
            $c->forceFill(['domains_grace_until' => $now->copy()->addDays(self::GRACE_DAYS)])->save();
            $this->notify($c, 'started', $custom->count());

            return;
        }

        if ($c->domains_grace_until->gt($now)) {
            return;
        }

        $newlyOver = 0;
        foreach ($custom as $i => $domain) {
            if ($i < $limit) {
                $this->restore($domain);
            } elseif ($domain->status !== DomainStatus::OverLimit) {
                $domain->forceFill([
                    'status_before_limit' => $domain->status->value,
                    'status' => DomainStatus::OverLimit,
                    'status_reason' => "Your {$c->plan->name} plan includes {$limit} custom domain".($limit === 1 ? '' : 's').'.',
                    'over_limit_since' => $now,
                ])->save(); // the observer forgets the route
                $newlyOver++;
            }
        }
        if ($newlyOver > 0) {
            $this->notify($c, 'ended', $custom->count());
        }
    }

    /** Sends the 3-days-left reminder once: when the reminder time fell in the last hour. */
    public function remindIfDue(Container $c, CarbonInterface $now): void
    {
        if (! $c->domains_grace_until) {
            return;
        }
        $at = $c->domains_grace_until->copy()->subDays(3);
        if ($at->gt($now->copy()->subHour()) && $at->lte($now)) {
            $this->notify($c, 'reminder', $c->domains()->where('kind', 'custom')->count());
        }
    }

    private function restore(Domain $domain): void
    {
        if ($domain->status !== DomainStatus::OverLimit) {
            return;
        }
        $domain->forceFill([
            'status' => DomainStatus::tryFrom((string) $domain->status_before_limit) ?? DomainStatus::Active,
            'status_reason' => null,
            'over_limit_since' => null,
            'status_before_limit' => null,
        ])->save(); // the observer republishes a routable domain
    }

    private function notify(Container $c, string $kind, int $count): void
    {
        $recipients = $c->workspace->members()->wherePivotIn('role', ['owner', 'admin', 'developer'])->get();
        Notification::send($recipients, new DomainLimitNotification($c, $kind, $count, (int) $c->plan->domain_limit, $c->domains_grace_until));
    }
}
