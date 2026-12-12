<?php

namespace App\Policies;

use App\Models\Container;
use App\Models\User;

class ContainerPolicy
{
    public function view(User $user, Container $container): bool
    {
        return $user->belongsToWorkspace($container->workspace);
    }

    public function update(User $user, Container $container): bool
    {
        return (bool) $user->roleIn($container->workspace)?->canManageInfrastructure();
    }

    /** Subscribe, change plan, cancel, update the card: Owner and Billing members. */
    public function manageBilling(User $user, Container $container): bool
    {
        return (bool) $user->roleIn($container->workspace)?->canManageBilling();
    }

    public function delete(User $user, Container $container): bool
    {
        return $this->update($user, $container);
    }
}
