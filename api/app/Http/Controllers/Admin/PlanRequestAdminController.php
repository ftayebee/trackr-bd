<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminPlanRequestResource;
use App\Models\PlanRequest;
use App\Support\AdminAudit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The custom plan requests inbox. */
class PlanRequestAdminController extends Controller
{
    public function index(Request $request)
    {
        $list = PlanRequest::query()
            ->with(['user', 'workspace', 'plan'])
            ->when($request->string('status')->value(), fn ($q, $status) => $q->where('status', $status))
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")
                ->orWhere('company', 'like', "%{$term}%")->orWhere('website', 'like', "%{$term}%")))
            ->latest()
            ->paginate(25);

        $counts = PlanRequest::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return AdminPlanRequestResource::collection($list)->additional([
            'counts' => collect(PlanRequest::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
        ]);
    }

    public function update(Request $request, PlanRequest $planRequest)
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(PlanRequest::STATUSES)],
            'admin_note' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'workspace_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('workspaces', 'id')],
        ]);
        $planRequest->fill($data);
        if ($planRequest->isDirty('status') && $planRequest->status !== 'new') {
            $planRequest->handled_at ??= now();
        }
        $changed = array_keys($planRequest->getDirty());
        $planRequest->save();
        if ($changed) {
            AdminAudit::record('plan_request.updated', $planRequest, $planRequest->workspace, ['fields' => $changed, 'status' => $planRequest->status]);
        }

        return new AdminPlanRequestResource($planRequest->load(['user', 'workspace', 'plan']));
    }

    public function destroy(PlanRequest $planRequest)
    {
        AdminAudit::record('plan_request.deleted', $planRequest, null, ['email' => $planRequest->email]);
        $planRequest->delete();

        return response()->noContent();
    }
}
