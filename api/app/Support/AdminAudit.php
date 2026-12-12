<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;

/** Audit entries for admin actions: the same log customers see, marked via=admin. */
class AdminAudit
{
    public static function record(string $action, ?Model $subject = null, ?Workspace $workspace = null, array $props = []): AuditLog
    {
        return AuditLog::record($action, $subject, $workspace, [...$props, 'via' => 'admin']);
    }
}
