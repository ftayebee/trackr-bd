<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminPlanResource;
use App\Models\Container;
use App\Models\Plan;
use App\Models\PlanRequest;
use App\Models\Workspace;
use App\Notifications\CustomPlanOffered;
use App\Services\Billing\PlanSync;
use App\Services\PlanLimitsChanged;
use App\Support\AdminAudit;
use App\Support\PlanFeatures;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlanAdminController extends Controller
{
    /** Called with the containers on a plan whose limits changed (usage and domain limits re-check them). */
    public function __construct(private readonly PlanSync $sync) {}

    public function index()
    {
        return AdminPlanResource::collection(Plan::with('activePrices')->withCount('containers')->orderBy('sort')->get());
    }

    public function show(Plan $plan)
    {
        return $this->resource($plan);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[a-z0-9_]{2,32}$/', Rule::unique('plans', 'code')],
            ...$this->rules(required: true),
        ]);
        $plan = Plan::create([...$data, 'features' => $data['features'] ?? [], 'sort' => $data['sort'] ?? (Plan::max('sort') + 1)]);
        AdminAudit::record('plan.created', $plan, null, ['code' => $plan->code]);
        $this->sync->syncPlan($plan);

        return $this->resource($plan)->response()->setStatusCode(201);
    }

    public function update(Request $request, Plan $plan)
    {
        if ($request->has('code') && $request->input('code') !== $plan->code) {
            throw ValidationException::withMessages(['code' => 'A plan code cannot change: subscriptions and settings refer to it.']);
        }
        $data = $request->validate($this->rules(required: false));
        foreach (['price_bdt_month', 'price_bdt_year'] as $field) {
            if ($plan->isFree() && ($data[$field] ?? 0) > 0) {
                throw ValidationException::withMessages([$field => 'The Free plan cannot have a price.']);
            }
        }

        $plan->fill($data);
        $changed = array_keys($plan->getDirty());
        $plan->save();
        if ($changed) {
            AdminAudit::record('plan.updated', $plan, null, ['fields' => $changed]);
        }
        if ($plan->wasChanged('name')) {
            $this->sync->syncPlan($plan);
        }
        if ($plan->wasChanged(['request_limit', 'domain_limit'])) {
            app(PlanLimitsChanged::class)->apply($plan);
        }

        return $this->resource($plan);
    }

    public function setPrice(Request $request, Plan $plan, string $interval)
    {
        abort_unless(in_array($interval, ['month', 'year'], true), 404);
        $data = $request->validate(['amount_cents' => ['present', 'nullable', 'integer', 'min:0', 'max:100000000']]);
        if ($plan->isFree() && ($data['amount_cents'] ?? 0) > 0) {
            throw ValidationException::withMessages(['amount_cents' => 'The Free plan cannot have a price.']);
        }

        $before = $plan->activePrice($interval)?->amount_cents;
        $this->sync->changePrice($plan, $interval, $data['amount_cents']);
        AdminAudit::record('plan.price_changed', $plan, null, ['interval' => $interval, 'from' => $before, 'to' => $data['amount_cents']]);

        return $this->resource($plan);
    }

    public function retire(Plan $plan)
    {
        if ($plan->isFree() || Settings::get('defaults.plan') === $plan->code) {
            throw ValidationException::withMessages(['plan' => 'The Free plan and the default plan for new containers cannot be retired.']);
        }
        $plan->forceFill(['retired_at' => now()])->save();
        AdminAudit::record('plan.retired', $plan);

        return $this->resource($plan);
    }

    public function unretire(Plan $plan)
    {
        $plan->forceFill(['retired_at' => null])->save();
        AdminAudit::record('plan.unretired', $plan);

        return $this->resource($plan);
    }

    public function destroy(Plan $plan)
    {
        $inUse = Container::withTrashed()->where('plan_id', $plan->id)->exists()
            || Workspace::withTrashed()->where('plan_id', $plan->id)->orWhere('comped_plan_id', $plan->id)->exists();
        if ($plan->isFree() || $inUse) {
            throw ValidationException::withMessages(['plan' => 'This plan is in use. Retire it instead, so no one new can choose it.']);
        }
        AdminAudit::record('plan.deleted', $plan, null, ['code' => $plan->code]);
        foreach ($plan->activePrices()->whereNotNull('paddle_price_id')->get() as $price) {
            $this->sync->changePrice($plan, $price->interval, null);
        }
        $plan->delete();

        return response()->noContent();
    }

    /**
     * Offer a plan to one customer: it shows in their plan picker even while hidden from the pricing page. With a
     * plan request, that request is marked won. The customer's billing contacts get an email unless notify is false.
     */
    public function offer(Request $request, Plan $plan)
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'uuid', Rule::exists('workspaces', 'id')->whereNull('deleted_at')],
            'plan_request_id' => ['nullable', 'integer', Rule::exists('plan_requests', 'id')],
            'notify' => ['sometimes', 'boolean'],
        ]);
        if ($plan->isFree() || $plan->retired_at) {
            throw ValidationException::withMessages(['plan' => 'Offer a plan that is on sale: not Free and not retired.']);
        }
        $workspace = Workspace::findOrFail($data['workspace_id']);
        $new = ! $plan->workspaces()->whereKey($workspace->id)->exists();
        $plan->workspaces()->syncWithoutDetaching([$workspace->id]);
        if (! empty($data['plan_request_id'])) {
            PlanRequest::whereKey($data['plan_request_id'])->update([
                'status' => 'won', 'plan_id' => $plan->id, 'workspace_id' => $workspace->id, 'handled_at' => now(),
            ]);
        }
        if ($new) {
            AdminAudit::record('plan.offered', $plan, $workspace, ['code' => $plan->code]);
            if ($data['notify'] ?? true) {
                Notification::send($workspace->billingContacts(), new CustomPlanOffered($plan, $workspace));
            }
        }

        return $this->resource($plan);
    }

    public function withdraw(Plan $plan, Workspace $workspace)
    {
        if ($plan->workspaces()->detach($workspace->id)) {
            AdminAudit::record('plan.offer_withdrawn', $plan, $workspace, ['code' => $plan->code]);
        }

        return $this->resource($plan);
    }

    public function sync(Plan $plan)
    {
        $this->sync->syncPlan($plan);

        return $this->resource($plan);
    }

    public function syncAll()
    {
        Plan::whereNull('retired_at')->get()->each(fn (Plan $p) => $this->sync->syncPlan($p));

        return $this->index();
    }

    private function rules(bool $required): array
    {
        $req = $required ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:60'],
            'request_limit' => [$req, 'integer', 'min:1'],
            'domain_limit' => [$req, 'integer', 'min:0', 'max:1000'],
            'container_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'log_retention_days' => [$req, 'integer', 'min:0', 'max:365'],
            'replicas' => [$req, 'integer', 'min:1', 'max:20'],
            'features' => ['sometimes', 'array'],
            'features.*' => [Rule::in(array_keys(PlanFeatures::ALL))],
            'public' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'price_bdt_month' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'price_bdt_year' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    private function resource(Plan $plan): AdminPlanResource
    {
        return new AdminPlanResource($plan->refresh()->load(['activePrices', 'workspaces.owner'])->loadCount('containers'));
    }
}
