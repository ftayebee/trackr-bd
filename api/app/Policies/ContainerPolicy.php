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

    public function delete(User $user, Container $container): bool
    {
        return $this->update($user, $container);
    }
}
