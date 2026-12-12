<?php

namespace App\Listeners\Billing;

use App\Events\WorkspaceSuspended;
use App\Events\WorkspaceUnsuspended;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Support\PlatformEvents;
use Illuminate\Support\Facades\Log;

/**
 * A suspended workspace is not billed: its containers' subscriptions are paused at Paddle right
 * away and resumed on unsuspend. These pauses are flagged so the mapper keeps the plan.
 */
class PauseOnSuspend
{
    public function handleSuspended(WorkspaceSuspended $event): void
    {
        foreach ($this->subscriptions($event->workspace, ['active', 'trialing', 'past_due']) as $sub) {
            $this->attempt($sub, 'pause', function () use ($sub) {
                $sub->forceFill(['paused_by_suspension' => true])->save();
                $sub->pauseNow();
            });
        }
    }

    public function handleUnsuspended(WorkspaceUnsuspended $event): void
    {
        foreach ($this->subscriptions($event->workspace, ['paused'])->where('paused_by_suspension', true) as $sub) {
            $this->attempt($sub, 'resume', function () use ($sub) {
                $sub->resume();
                $sub->forceFill(['paused_by_suspension' => false])->save();
            });
        }
    }

    private function subscriptions(Workspace $workspace, array $statuses)
    {
        $types = $workspace->containers()->pluck('id')->map(fn ($id) => "container:{$id}");

        return Subscription::whereIn('type', $types)->whereIn('status', $statuses)->get();
    }

    private function attempt(Subscription $sub, string $what, \Closure $call): void
    {
        try {
            $call();
        } catch (\Throwable $e) {
            if ($what === 'pause') {
                $sub->forceFill(['paused_by_suspension' => false])->save();
            }
            Log::error("Could not {$what} Paddle subscription", ['subscription' => $sub->paddle_id, 'error' => $e->getMessage()]);
            PlatformEvents::fire('paddle.sync_failed', ['subscription' => $sub->paddle_id, 'summary' => "Could not {$what} subscription {$sub->paddle_id}: {$e->getMessage()}"]);
        }
    }
}
