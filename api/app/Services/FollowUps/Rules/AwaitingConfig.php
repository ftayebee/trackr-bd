<?php

namespace App\Services\FollowUps\Rules;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use Carbon\CarbonInterface;

/** A container was created but its GTM config was never pasted: reminders 1 and 3 days later, per container. */
class AwaitingConfig implements FollowUpRule
{
    private const DAYS = [1, 3];

    public function due(CarbonInterface $now): iterable
    {
        $containers = Container::query()
            ->where('status', ContainerStatus::AwaitingConfig)
            ->where('created_at', '>', $now->copy()->subDays(max(self::DAYS) + 3))
            ->whereHas('workspace', fn ($query) => $query->whereNull('suspended_at'))
            ->with('workspace.owner')
            ->lazyById(200);
        foreach ($containers as $container) {
            $owner = $container->workspace->owner;
            $day = Steps::due($container->created_at, self::DAYS, $now);
            if ($day !== null && Owners::includes($owner) && ! $owner->needsVerification()) {
                yield new Due($owner, "awaiting_config_{$day}", "container:{$container->id}",
                    params: ['container' => $container->name, 'url' => Links::app("/containers/{$container->id}")]);
            }
        }
    }
}
