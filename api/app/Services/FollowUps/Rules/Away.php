<?php

namespace App\Services\FollowUps\Rules;

use App\Enums\ContainerStatus;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use Carbon\CarbonInterface;

/**
 * Set a container up, then stayed away for three days while none of their containers has ever received a
 * request. Sent once per person. Owners with no container, or only unconfigured ones, are left to NoContainer
 * and AwaitingConfig, so nobody gets two reminders about the same unfinished setup.
 */
class Away implements FollowUpRule
{
    private const DAYS = 3;

    /** Statuses of a container whose config was pasted and that its owner has not switched off. */
    private const SET_UP = [ContainerStatus::Provisioning, ContainerStatus::Running, ContainerStatus::Error];

    public function due(CarbonInterface $now): iterable
    {
        $users = Owners::verified()
            ->whereRaw('COALESCE(last_seen_at, last_login_at, created_at) BETWEEN ? AND ?', [
                $now->copy()->subDays(self::DAYS)->subHours(Steps::WINDOW_HOURS), $now->copy()->subDays(self::DAYS),
            ])
            ->whereHas('ownedWorkspaces.containers', fn ($query) => $query->whereIn('status', self::SET_UP))
            ->whereDoesntHave('ownedWorkspaces.containers', fn ($query) => $query->whereNotNull('first_request_at'))
            ->cursor();
        foreach ($users as $user) {
            $since = $user->last_seen_at ?? $user->last_login_at ?? $user->created_at;
            if (Steps::within($since->copy()->addDays(self::DAYS), $now)) {
                yield new Due($user, 'away_3', params: ['url' => Links::app()]);
            }
        }
    }
}
