<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminCustomerResource;
use App\Http\Resources\AuditLogResource;
use App\Jobs\DeprovisionContainerJob;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Admin\WorkspaceSuspension;
use App\Services\Billing\WorkspacePlans;
use App\Services\Usage\LimitEvaluator;
use App\Support\AccountRemoval;
use App\Support\AdminAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerAdminController extends Controller
{
    /** Extra delete guards (billing adds "no active subscription"); each returns an error message or null. */
    public static array $deleteGuards = [];

    /** Extra comp guards (billing adds "no paid subscription"); each returns an error message or null. */
    public static array $compGuards = [];

    public function index(Request $request)
    {
        $customers = Workspace::query()
            ->with(['owner', 'containers', 'plan', 'compedPlan'])
            ->withCount('members')
            ->when($request->string('q')->trim()->value(), function ($query, string $q) {
                $query->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                        ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))
                        ->orWhereHas('containers', fn ($c) => $c->where('public_id', $q)
                            ->orWhereHas('domains', fn ($d) => $d->where('host', 'like', "%{$q}%")));
                });
            })
            ->when($request->boolean('suspended'), fn ($q) => $q->whereNotNull('suspended_at'))
            ->latest()
            ->paginate(25);

        return AdminCustomerResource::collection($customers);
    }

    public function show(Workspace $workspace)
    {
        return $this->detail($workspace);
    }

    public function update(Request $request, Workspace $workspace)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'owner_id' => ['sometimes', 'required', 'integer'],
            'billing_country' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
        ]);

        if (isset($data['owner_id']) && $data['owner_id'] !== $workspace->owner_id) {
            $newOwner = User::find($data['owner_id']);
            if (! $newOwner || ! $newOwner->belongsToWorkspace($workspace)) {
                throw ValidationException::withMessages(['owner_id' => 'The new owner must already be a member of this workspace.']);
            }
            DB::transaction(function () use ($workspace, $newOwner) {
                if ($workspace->owner_id) {
                    $workspace->members()->updateExistingPivot($workspace->owner_id, ['role' => WorkspaceRole::Admin->value]);
                }
                $workspace->members()->updateExistingPivot($newOwner->id, ['role' => WorkspaceRole::Owner->value]);
                $from = $workspace->owner_id;
                $workspace->forceFill(['owner_id' => $newOwner->id])->save();
                AdminAudit::record('workspace.owner_changed', $workspace, $workspace, ['from' => $from, 'to' => $newOwner->id]);
            });
        }

        $attrs = array_intersect_key($data, array_flip(['name', 'billing_country']));
        if (array_key_exists('billing_country', $attrs) && $attrs['billing_country'] !== null) {
            $attrs['billing_country'] = strtoupper($attrs['billing_country']);
        }
        $workspace->fill($attrs);
        if ($workspace->isDirty()) {
            $fields = array_keys($workspace->getDirty());
            $workspace->save();
            AdminAudit::record('workspace.updated', $workspace, $workspace, ['fields' => $fields]);
        }

        return $this->detail($workspace);
    }

    public function suspend(Request $request, Workspace $workspace, WorkspaceSuspension $suspension)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $suspension->suspend($workspace, $data['reason'], $request->user());

        return $this->detail($workspace->refresh());
    }

    public function unsuspend(Request $request, Workspace $workspace, WorkspaceSuspension $suspension)
    {
        $suspension->unsuspend($workspace, $request->user());

        return $this->detail($workspace->refresh());
    }

    public function destroy(Request $request, Workspace $workspace)
    {
        $removeOwner = $request->boolean('remove_owner');
        $owner = $workspace->owner;
        if ($removeOwner && (! $owner || ! AccountRemoval::removable($owner, $workspace, $request->user()))) {
            return response()->json(['message' => "This owner can't be removed: they have another workspace or are an admin."], 422);
        }
        foreach (self::$deleteGuards as $guard) {
            if ($message = $guard($workspace)) {
                return response()->json(['message' => $message], 422);
            }
        }

        AdminAudit::record('workspace.deleted', $workspace, $workspace, ['name' => $workspace->name]);
        foreach ($workspace->containers()->get() as $container) {
            $hosts = $container->routeHosts();
            $container->domains()->delete();
            $container->delete();
            DeprovisionContainerJob::dispatch($container->public_id, $hosts);
        }
        $memberIds = $workspace->members()->pluck('users.id');
        $workspace->delete();
        User::whereIn('id', $memberIds)->where('current_workspace_id', $workspace->id)->get()
            ->each(fn (User $u) => $u->forceFill([
                'current_workspace_id' => $u->workspaces()->where('workspaces.id', '!=', $workspace->id)->value('workspaces.id'),
            ])->save());
        if ($removeOwner) {
            AccountRemoval::remove($owner);
            AdminAudit::record('user.removed', $owner);
        }

        return response()->noContent();
    }

    /** Give the account a complimentary plan: every container is on it, nothing is charged, until the date (or for good). */
    public function comp(Request $request, Workspace $workspace, WorkspacePlans $plans)
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'code')],
            'until' => ['nullable', 'date', 'after:today'],
        ]);
        foreach (self::$compGuards as $guard) {
            if ($message = $guard($workspace)) {
                throw ValidationException::withMessages(['plan' => $message]);
            }
        }

        $plan = Plan::where('code', $data['plan'])->firstOrFail();
        $plans->assign($workspace, $plan, [
            'comped_plan_id' => $plan->id,
            'comped_until' => isset($data['until']) ? now()->parse($data['until'])->endOfDay() : null,
        ]);
        // The hooks run only when the plan changed; a new end date alone needs no re-check.
        AdminAudit::record('workspace.comped', $workspace, $workspace, ['plan' => $plan->code, 'until' => $data['until'] ?? null]);

        return $this->detail($workspace->refresh());
    }

    public function removeComp(Workspace $workspace, WorkspacePlans $plans)
    {
        if ($workspace->comped_plan_id) {
            $plans->assign($workspace, Plan::default(), ['comped_plan_id' => null, 'comped_until' => null]);
            AdminAudit::record('workspace.comp_removed', $workspace, $workspace);
        }

        return $this->detail($workspace->refresh());
    }

    /**
     * Custom limits for the account over its plan's: monthly requests (shared by all its containers) and how many
     * containers it may have. Only the ones sent change; null puts one back to the plan's. They stay through plan
     * changes until an admin clears them.
     */
    public function limits(Request $request, Workspace $workspace)
    {
        $data = $request->validate([
            'request_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'container_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        if (! $request->hasAny(['request_limit', 'container_limit'])) {
            throw ValidationException::withMessages(['request_limit' => 'Send a request limit or a container limit.']);
        }
        $columns = ['request_limit' => 'request_limit_override', 'container_limit' => 'container_limit_override'];
        $names = ['request_limit' => 'requests', 'container_limit' => 'containers'];
        $before = $after = [];
        foreach ($columns as $field => $column) {
            if ($request->has($field) && $workspace->{$column} !== $data[$field]) {
                $before[$names[$field]] = $workspace->{$column};
                $after[$names[$field]] = $data[$field];
                $workspace->forceFill([$column => $data[$field]]);
            }
        }
        $workspace->save();

        if (array_key_exists('requests', $after)) {
            app(LimitEvaluator::class)->evaluate($workspace->fresh());
        }
        if ($after !== []) {
            AdminAudit::record('workspace.limits_changed', $workspace, $workspace, ['before' => $before, 'after' => $after]);
        }

        return $this->detail($workspace->refresh());
    }

    public function activity(Workspace $workspace)
    {
        return AuditLogResource::collection(
            AuditLog::with('actor')
                ->where(fn ($q) => $q->where('workspace_id', $workspace->id)
                    // Admin actions on this customer's people are logged without a workspace, so members never see them.
                    ->orWhere(fn ($u) => $u->whereNull('workspace_id')
                        ->where('subject_type', (new User)->getMorphClass())
                        ->whereIn('subject_id', $workspace->members()->pluck('users.id')->push($workspace->owner_id))))
                ->latest('id')->paginate(25)
        );
    }

    private function detail(Workspace $workspace): AdminCustomerResource
    {
        return new AdminCustomerResource($workspace->load([
            'owner', 'members', 'plan', 'compedPlan', 'containers.region', 'containers.plan', 'containers.domains',
        ])->loadCount('members'));
    }
}
