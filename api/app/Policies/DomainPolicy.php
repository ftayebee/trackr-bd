<?php

namespace App\Policies;

use App\Models\Domain;
use App\Models\User;

class DomainPolicy
{
    public function view(User $user, Domain $domain): bool
    {
        return $user->belongsToWorkspace($domain->container->workspace);
    }

    public function update(User $user, Domain $domain): bool
    {
        return (bool) $user->roleIn($domain->container->workspace)?->canManageInfrastructure();
    }

    public function delete(User $user, Domain $domain): bool
    {
        return ! $domain->isBuiltin() && $this->update($user, $domain);
    }
}
