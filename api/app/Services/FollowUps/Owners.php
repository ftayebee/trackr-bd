<?php

namespace App\Services\FollowUps;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Who follow-ups are written to: the owner of a workspace. Never an admin, a disabled user or a mere member. */
final class Owners
{
    /** @return Builder<User> */
    public static function query(): Builder
    {
        return User::query()->where('is_admin', false)->whereNull('disabled_at')->whereHas('ownedWorkspaces');
    }

    /** Whether this user may be written to at all. */
    public static function includes(?User $user): bool
    {
        return $user !== null && ! $user->is_admin && $user->disabled_at === null;
    }
}
