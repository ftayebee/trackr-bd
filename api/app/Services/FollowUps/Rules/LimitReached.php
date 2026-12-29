<?php

namespace App\Services\FollowUps\Rules;

use App\Models\Workspace;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use Carbon\CarbonInterface;

/**
 * The workspace used up its monthly requests and tracking is paused. SMS only: the app already emails when
 * usage is blocked. Once per usage period.
 */
class LimitReached implements FollowUpRule
{
    public function due(CarbonInterface $now): iterable
    {
        $workspaces = Workspace::query()
            ->where('limit_state', 'blocked')->whereNull('suspended_at')
            ->whereBetween('blocked_at', [$now->copy()->subHours(Steps::WINDOW_HOURS), $now])
            ->with('owner')
            ->lazyById(200);
        foreach ($workspaces as $workspace) {
            if (Owners::includes($workspace->owner) && Steps::within($workspace->blocked_at, $now)) {
                yield new Due($workspace->owner, 'limit_reached', "workspace:{$workspace->id}:".(int) $workspace->period_started_at?->timestamp,
                    channels: ['sms'],
                    params: ['workspace' => $workspace->name, 'url' => Links::app('/billing')]);
            }
        }
    }
}
