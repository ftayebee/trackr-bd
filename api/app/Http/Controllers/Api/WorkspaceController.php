<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\WorkspaceResource;
use App\Models\AuditLog;
use App\Models\Workspace;
use Illuminate\Http\Request;

class WorkspaceController extends Controller
{
    public function index(Request $request)
    {
        return WorkspaceResource::collection(
            $request->user()->workspaces()->withCount(['containers', 'members'])->orderBy('name')->get()
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $workspace = Workspace::createFor($request->user(), $data['name']);
        AuditLog::record('workspace.created', $workspace, $workspace);

        return (new WorkspaceResource($workspace->loadCount(['containers', 'members'])))->response()->setStatusCode(201);
    }

    public function show(Workspace $workspace)
    {
        $this->authorize('view', $workspace);

        return new WorkspaceResource($workspace->loadCount(['containers', 'members']));
    }

    public function update(Request $request, Workspace $workspace)
    {
        $this->authorize('update', $workspace);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $workspace->update($data);
        AuditLog::record('workspace.renamed', $workspace, $workspace, $data);

        return new WorkspaceResource($workspace);
    }

    public function destroy(Request $request, Workspace $workspace)
    {
        $this->authorize('delete', $workspace);

        if ($workspace->containers()->exists()) {
            return response()->json(['message' => 'Delete the containers in this workspace first.'], 409);
        }

        AuditLog::record('workspace.deleted', $workspace, $workspace);
        $workspace->members()->detach();
        $workspace->delete();

        $user = $request->user();
        if ($user->current_workspace_id === $workspace->id) {
            $user->forceFill(['current_workspace_id' => $user->workspaces()->value('workspaces.id')])->save();
        }

        return response()->noContent();
    }

    public function switch(Request $request, Workspace $workspace)
    {
        $this->authorize('view', $workspace);
        $request->user()->forceFill(['current_workspace_id' => $workspace->id])->save();

        return new WorkspaceResource($workspace);
    }

    public function auditLogs(Workspace $workspace)
    {
        $this->authorize('manageMembers', $workspace);

        return AuditLogResource::collection(
            AuditLog::with('actor')->where('workspace_id', $workspace->id)->latest('created_at')->latest('id')->paginate(50)
        );
    }
}
