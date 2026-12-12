<?php

namespace App\Services\Admin;

use App\Enums\ContainerStatus;
use App\Events\WorkspaceSuspended;
use App\Events\WorkspaceUnsuspended;
use App\Models\User;
use App\Models\Workspace;
use App\Support\AdminAudit;
use Illuminate\Support\Facades\DB;

/**
 * Suspending a customer disables every container (the observer stops each sGTM and the gateway
 * answers 410/403) and remembers each one's status; unsuspending restores it, and the observer
 * redeploys what was running. Containers an admin had already disabled are left alone both ways.
 */
class WorkspaceSuspension
{
    public function suspend(Workspace $workspace, string $reason, User $by): void
    {
        if ($workspace->suspended_at) {
            return;
        }

        DB::transaction(function () use ($workspace, $reason) {
            $workspace->forceFill(['suspended_at' => now(), 'suspended_reason' => $reason])->save();

            foreach ($workspace->containers()->get() as $container) {
                if ($container->status === ContainerStatus::Disabled) {
                    continue;
                }
                $container->forceFill([
                    'status_before_suspend' => $container->status->value,
                    'status' => ContainerStatus::Disabled,
                    'status_reason' => $reason,
                ])->save();
            }
        });

        AdminAudit::record('workspace.suspended', $workspace, $workspace, ['reason' => $reason]);
        WorkspaceSuspended::dispatch($workspace, $by);
    }

    public function unsuspend(Workspace $workspace, User $by): void
    {
        if (! $workspace->suspended_at) {
            return;
        }

        DB::transaction(function () use ($workspace) {
            $workspace->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();

            foreach ($workspace->containers()->whereNotNull('status_before_suspend')->get() as $container) {
                $container->forceFill([
                    'status' => ContainerStatus::from($container->status_before_suspend),
                    'status_before_suspend' => null,
                    'status_reason' => null,
                ])->save();
            }
        });

        AdminAudit::record('workspace.unsuspended', $workspace, $workspace);
        WorkspaceUnsuspended::dispatch($workspace, $by);
    }
}
