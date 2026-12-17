<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContainerStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContainerResource;
use App\Jobs\DeprovisionContainerJob;
use App\Jobs\ProvisionContainerJob;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Region;
use App\Models\Workspace;
use App\Services\Billing\SubscriptionManager;
use App\Support\GtmConfig;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContainerController extends Controller
{
    public function index(Workspace $workspace)
    {
        $this->authorize('view', $workspace);

        return ContainerResource::collection(
            $workspace->containers()->with(['region', 'plan'])->withCount(['domains' => fn ($q) => $q->where('kind', 'custom')])->latest()->get()
        );
    }

    public function store(Request $request, Workspace $workspace)
    {
        $this->authorize('manageInfrastructure', $workspace);
        $user = $request->user();
        if ($user->needsVerification() && ! ($user->maySkipVerificationToPay() && ! $request->filled('gtm_config'))) {
            return response()->json(['message' => 'Verify your email address to create containers.', 'code' => 'email_unverified'], 403);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'region' => ['sometimes', 'required', Rule::exists('regions', 'code')->where('active', true)],
            'gtm_config' => ['nullable', 'string', 'max:2000', $this->configRule()],
        ]);

        $container = DB::transaction(function () use ($workspace, $data) {
            $region = Region::where('code', $data['region'] ?? Settings::get('defaults.region'))->firstOrFail();
            $container = $workspace->containers()->create([
                'name' => $data['name'],
                'region_id' => $region->id,
                'plan_id' => (Plan::where('code', Settings::get('defaults.plan'))->first() ?? Plan::default())->id,
                'status' => ContainerStatus::AwaitingConfig,
            ]);

            $container->domains()->create([
                'host' => $container->builtinHost(),
                'kind' => 'builtin',
                'expected_target' => $region->ingress_host,
                'status' => 'active',
                'verified_at' => now(),
            ]);

            return $container;
        });

        $apiKey = $container->rotateApiKey();

        AuditLog::record('container.created', $container, $workspace, ['name' => $container->name, 'region' => $container->region->code]);

        if (! empty($data['gtm_config'])) {
            $this->applyConfig($container, $data['gtm_config']);
            AuditLog::record('container.config_set', $container, $workspace, ['gtm_container_id' => $container->fresh()->gtm_container_id]);
        }

        return (new ContainerResource($container->fresh()->load(['region', 'plan', 'domains.container.region'])))
            ->additional(['api_key' => $apiKey])
            ->response()->setStatusCode(201);
    }

    public function show(Container $container)
    {
        $this->authorize('view', $container);

        return new ContainerResource($container->load(['region', 'plan', 'domains' => fn ($q) => $q->orderBy('kind')->orderBy('created_at'), 'domains.container.region']));
    }

    public function update(Request $request, Container $container)
    {
        $this->authorize('update', $container);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $container->update($data);
        AuditLog::record('container.renamed', $container, $container->workspace, $data);

        return new ContainerResource($container->load(['region', 'plan']));
    }

    /** Setup checklist steps the customer ticks themselves; the others tick from container state. */
    public const SETUP_MANUAL_STEPS = ['server_url', 'meta', 'test'];

    public function setup(Request $request, Container $container)
    {
        $this->authorize('update', $container);
        $data = $request->validate([
            'step' => ['required', 'string', Rule::in(self::SETUP_MANUAL_STEPS)],
            'done' => ['required', 'boolean'],
        ]);
        $container->forceFill(['setup_progress' => [...($container->setup_progress ?? []), $data['step'] => (bool) $data['done']]])->save();

        return new ContainerResource($container->load(['region', 'plan']));
    }

    public function updateConfig(Request $request, Container $container)
    {
        $this->authorize('update', $container);
        abort_if($container->status === ContainerStatus::Disabled, 409, 'This container has been disabled by the platform. Contact support to re-enable it.');
        // Created before verifying so it could be paid for: it goes live once paid, or once verified.
        if ($request->user()->needsVerification() && $container->plan?->code === 'free') {
            return response()->json(['message' => 'Pay for your plan, or verify your email address, to put this container live.', 'code' => 'email_unverified'], 403);
        }
        $data = $request->validate(['gtm_config' => ['required', 'string', 'max:2000', $this->configRule()]]);

        $this->applyConfig($container, $data['gtm_config']);
        AuditLog::record('container.config_updated', $container, $container->workspace, ['gtm_container_id' => $container->gtm_container_id]);

        return new ContainerResource($container->fresh()->load(['region', 'plan']));
    }

    public function rotateApiKey(Container $container)
    {
        $this->authorize('update', $container);
        $key = $container->rotateApiKey();
        AuditLog::record('container.api_key_rotated', $container, $container->workspace);

        return response()->json(['api_key' => $key, 'api_key_hint' => '••••'.$container->api_key_hint]);
    }

    public function destroy(Container $container)
    {
        $this->authorize('delete', $container);
        // Billing stops now; the rest of the period is not refunded.
        try {
            app(SubscriptionManager::class)->stopBillingForDeletion($container);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'paddle_error', 'message' => 'Could not stop billing for this container, so it was not deleted. Try again in a minute.'], 502);
        }

        $hosts = $container->routeHosts();
        AuditLog::record('container.deleted', $container, $container->workspace, ['name' => $container->name]);
        $container->domains()->delete();
        $container->delete();
        DeprovisionContainerJob::dispatch($container->public_id, $hosts);

        return response()->noContent();
    }

    private function applyConfig(Container $container, string $raw): void
    {
        $config = GtmConfig::parse($raw);
        $container->forceFill(['gtm_config' => $config->raw, 'gtm_container_id' => $config->containerId]);

        // A paused container keeps the new config and deploys it when resumed.
        if ($container->status === ContainerStatus::Paused) {
            $container->save();

            return;
        }

        $container->forceFill(['status' => ContainerStatus::Provisioning, 'status_reason' => null])->save();
        ProvisionContainerJob::dispatch($container);
    }

    private function configRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            try {
                GtmConfig::parse((string) $value);
            } catch (\InvalidArgumentException $e) {
                $fail($e->getMessage());
            }
        };
    }
}
