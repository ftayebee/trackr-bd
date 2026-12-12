<?php

namespace App\Events;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Events\Dispatchable;

class WorkspaceUnsuspended
{
    use Dispatchable;

    public function __construct(public Workspace $workspace, public ?User $by = null) {}
}
