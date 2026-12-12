<?php

namespace App\Http\Middleware;

use App\Models\Container;
use App\Models\Domain;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Members of a suspended workspace can read everything but change nothing (billing excepted). */
class EnsureWorkspaceNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->workspaceFor($request);

        if ($workspace?->suspended_at) {
            return response()->json([
                'error' => 'workspace_suspended',
                'message' => 'This workspace is suspended: '.$workspace->suspended_reason,
            ], 403);
        }

        return $next($request);
    }

    private function workspaceFor(Request $request): ?Workspace
    {
        $route = $request->route();

        return match (true) {
            ($w = $route?->parameter('workspace')) instanceof Workspace => $w,
            ($c = $route?->parameter('container')) instanceof Container => $c->workspace,
            ($d = $route?->parameter('domain')) instanceof Domain => $d->container?->workspace,
            ($i = $route?->parameter('invitation')) instanceof WorkspaceInvitation => $i->workspace,
            default => null,
        };
    }
}
