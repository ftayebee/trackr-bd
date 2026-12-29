<?php

namespace App\Services\FollowUps;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who follow-ups are written to: the owner of a workspace that is not suspended. Never an admin, a disabled
 * user or a mere member.
 */
final class Owners
{
    /** @return Builder<User> */
    public static function query(): Builder
    {
        return User::query()->where('is_admin', false)->whereNull('disabled_at')
            ->whereHas('ownedWorkspaces', fn (Builder $query) => $query->whereNull('suspended_at'));
    }

    /**
     * Owners who may use the product: everyone, or only confirmed addresses while confirming is required.
     *
     * @return Builder<User>
     */
    public static function verified(): Builder
    {
        return self::query()->when(Settings::get('signup.require_verification'), fn (Builder $query) => $query->whereNotNull('email_verified_at'));
    }

    /** Whether this user may be written to at all. */
    public static function includes(?User $user): bool
    {
        return $user !== null && ! $user->is_admin && $user->disabled_at === null;
    }
}
