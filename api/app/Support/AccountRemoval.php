<?php

namespace App\Support;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Removing a customer's login when an admin deletes their workspace, so the email can register again.
 * The user row is anonymised rather than deleted: the soft-deleted workspace (and its invoices) still points at it.
 */
class AccountRemoval
{
    /** Only a plain customer whose one workspace is the one being deleted, and never the admin doing it. */
    public static function removable(User $owner, Workspace $except, ?User $actor): bool
    {
        if ($owner->is_admin || ($actor && $owner->is($actor))) {
            return false;
        }

        return ! $owner->workspaces()->whereKeyNot($except->getKey())->exists()
            && ! Workspace::where('owner_id', $owner->id)->whereKeyNot($except->getKey())->exists();
    }

    /** Frees the email and locks the account for good: no sign-in, tokens, sessions or pending resets. */
    public static function remove(User $user): void
    {
        $email = $user->email;
        DB::transaction(function () use ($user, $email) {
            $user->forceFill([
                'name' => 'Deleted user',
                'email' => "deleted-{$user->id}@deleted.invalid",
                'password' => Hash::make(Str::random(64)),
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => Str::random(60),
                'disabled_at' => now(),
                'disabled_reason' => self::REASON,
                'intended_plan' => null,
            ])->save();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $email)->delete();
        });
    }

    public const REASON = 'Account removed by an admin';
}
