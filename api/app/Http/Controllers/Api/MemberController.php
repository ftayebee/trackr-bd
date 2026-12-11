<?php

namespace App\Http\Controllers\Api;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\MemberResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    public function index(Workspace $workspace)
    {
        $this->authorize('view', $workspace);

        return MemberResource::collection($workspace->members()->orderBy('name')->get());
    }

    public function update(Request $request, Workspace $workspace, User $user)
    {
        $this->authorize('manageMembers', $workspace);
        $data = $request->validate(['role' => ['required', Rule::in(WorkspaceRole::assignable())]]);

        $current = $user->roleIn($workspace);
        abort_if($current === null, 404);
        abort_if($current === WorkspaceRole::Owner, 422, 'The owner\'s role cannot be changed.');
        abort_if(
            $request->user()->roleIn($workspace) !== WorkspaceRole::Owner && $data['role'] === WorkspaceRole::Admin->value && $current !== WorkspaceRole::Admin,
            403, 'Only the owner can grant admin.'
        );

        $workspace->members()->updateExistingPivot($user->id, ['role' => $data['role']]);
        AuditLog::record('member.role_changed', $user, $workspace, ['from' => $current->value, 'to' => $data['role']]);

        return new MemberResource($workspace->members()->whereKey($user->id)->first());
    }

    public function destroy(Request $request, Workspace $workspace, User $user)
    {
        $actor = $request->user();
        $leaving = $actor->is($user);

        if (! $leaving) {
            $this->authorize('manageMembers', $workspace);
        }

        $role = $user->roleIn($workspace);
        abort_if($role === null, 404);
        abort_if($role === WorkspaceRole::Owner, 422, 'The owner cannot leave or be removed. Transfer ownership first.');

        $workspace->members()->detach($user->id);
        if ($user->current_workspace_id === $workspace->id) {
            $user->forceFill(['current_workspace_id' => $user->workspaces()->value('workspaces.id')])->save();
        }
        AuditLog::record($leaving ? 'member.left' : 'member.removed', $user, $workspace);

        return response()->noContent();
    }
}
