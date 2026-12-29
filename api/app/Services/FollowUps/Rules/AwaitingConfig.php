<?php

namespace App\Services\FollowUps\Rules;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use App\Services\FollowUps\Timing;
use Carbon\CarbonInterface;

/**
 * A container was created but its GTM config was never pasted: two reminders per container, 1 and 3 days later
 * unless the admin panel says otherwise.
 */
class AwaitingConfig implements FollowUpRule
{
    private const KEYS = ['awaiting_config_1', 'awaiting_config_3'];

    public function due(CarbonInterface $now): iterable
    {
        $days = Timing::days(...self::KEYS);
        $containers = Container::query()
            ->where('status', ContainerStatus::AwaitingConfig)
            ->where('created_at', '>', $now->copy()->subDays(max($days) + 3))
            ->whereHas('workspace', fn ($query) => $query->whereNull('suspended_at'))
            ->with('workspace.owner')
            ->lazyById(200);
        foreach ($containers as $container) {
            $owner = $container->workspace->owner;
            $key = Steps::due($container->created_at, $days, $now);
            if ($key !== null && Owners::includes($owner) && ! $owner->needsVerification()) {
                yield new Due($owner, $key, "container:{$container->id}",
                    params: ['container' => $container->name, 'url' => Links::app("/containers/{$container->id}")]);
            }
        }
    }
}
