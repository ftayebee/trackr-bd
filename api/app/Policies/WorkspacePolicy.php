<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $user->belongsToWorkspace($workspace);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->canManageMembers();
    }

    /** Invoices, the billing email and subscriptions: Owner and Billing members. */
    public function manageBilling(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->canManageBilling();
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->canManageMembers();
    }

    public function manageInfrastructure(User $user, Workspace $workspace): bool
    {
        return (bool) $user->roleIn($workspace)?->canManageInfrastructure();
    }

    public function delete(User $user, Workspace $workspace): bool
    {
        return $user->roleIn($workspace) === WorkspaceRole::Owner;
    }
}
