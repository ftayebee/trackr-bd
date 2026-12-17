<?php

namespace App\Support;

use App\Models\User;
use App\Models\Workspace;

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
}
