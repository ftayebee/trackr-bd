<?php

namespace App\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Developer = 'developer';
    case Billing = 'billing';
    case Viewer = 'viewer';

    /** Create, change and delete containers and domains. */
    public function canManageInfrastructure(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Developer], true);
    }

    /** Invite, remove and re-role members; rename the workspace. */
    public function canManageMembers(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageBilling(): bool
    {
        return in_array($this, [self::Owner, self::Billing], true);
    }

    /** Roles that can be granted by invitation (ownership is transferred, never invited). */
    public static function assignable(): array
    {
        return [self::Admin->value, self::Developer->value, self::Billing->value, self::Viewer->value];
    }
}
