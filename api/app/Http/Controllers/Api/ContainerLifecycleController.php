<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContainerStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ContainerResource;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Models\Domain;
use App\Models\Region;
use App\Services\ContainerMover;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pause, resume and change region, for customers. Every action works on the locked row, so of two
 * requests at the same moment the second one sees what the first one did.
 */
class ContainerLifecycleController extends Controller
{
    public function pause(Container $container)
    {
        $this->authorize('update', $container);

        DB::transaction(function () use ($container) {
            $locked = $container->lockFresh();
            if ($locked->status === ContainerStatus::Paused) {
                return;
            }
            $this->requireStatus($locked, [ContainerStatus::Running, ContainerStatus::Provisioning, ContainerStatus::Error]);
            $locked->forceFill(['status' => ContainerStatus::Paused, 'status_reason' => null])->save();
            AuditLog::record('container.paused', $locked, $locked->workspace, ['name' => $locked->name]);
        });

        return $this->resource($container);
    }

    public function resume(Request $request, Container $container, ContainerMover $mover)
    {
        $this->authorize('update', $container);

        DB::transaction(function () use ($request, $container, $mover) {
            $locked = $container->lockFresh();
            if (in_array($locked->status, [ContainerStatus::Provisioning, ContainerStatus::Running], true)) {
                return;
            }
            $this->requireStatus($locked, [ContainerStatus::Paused]);
            if ($locked->gtm_config && ! $request->user()->mayPutLive($locked)) {
                abort(ContainerController::unverified());
            }
            $mover->settle($locked->id);
            match ($locked->resumeBlocked()) {
                'move_in_progress' => $this->refuseWhileMoving(),
                'dns_pending' => $this->conflict('dns_pending', 'Update the DNS record of '.$locked->waitingDomains->pluck('host')->join(', ', ' and ')
                    .' first. You can resume once its DNS and HTTPS are verified.'),
                default => null,
            };
            // The observer closes a failed move and starts the deploy.
            $locked->forceFill([
                'status' => $locked->gtm_config ? ContainerStatus::Provisioning : ContainerStatus::AwaitingConfig,
                'status_reason' => null,
            ])->save();
            AuditLog::record('container.resumed', $locked, $locked->workspace, ['name' => $locked->name]);
        });

        return $this->resource($container);
    }

    public function regionOptions(Container $container)
    {
        $this->authorize('update', $container);
        $current = $container->region;
        $domains = $container->domains()->where('kind', 'custom')->orderBy('created_at')->orderBy('host')->get();

        return response()->json(['data' => ContainerMover::destinations($container)
            ->map(fn (Region $region) => [
                'code' => $region->code,
                'name' => $region->name,
                'location' => $region->location,
                'active' => $region->active,
                'builtin_host' => $container->builtinHost($region),
                'domains' => $domains->map(fn (Domain $domain) => [
                    'id' => $domain->id,
                    'host' => $domain->host,
                    'dns_change' => $domain->needsDnsChange($current, $region),
                    'record' => $domain->recordIn($region),
                ])->all(),
            ])->values()]);
    }

    public function changeRegion(Request $request, Container $container, ContainerMover $mover)
    {
        $this->authorize('update', $container);
        $regions = ContainerMover::destinations($container);
        $data = $request->validate(
            ['region' => ['bail', 'required', 'string', Rule::in($regions->pluck('code'))]],
            ['region.in' => 'Choose one of the available regions.'],
        );
        $destination = $regions->firstWhere('code', $data['region']);

        DB::transaction(function () use ($request, $container, $mover, $destination) {
            $locked = $container->lockFresh();
            if ($locked->status !== ContainerStatus::Paused) {
                $this->conflict('not_paused', 'Pause the container before changing its region.');
            }
            if ($locked->openMove?->isInFlight()) {
                $this->refuseWhileMoving();
            }
            if ($locked->region_id === $destination->id) {
                throw ValidationException::withMessages(['region' => "The container is already in {$destination->name}."]);
            }
            $mover->start($locked, $destination, $request->user());
        });

        return $this->resource($container)->response()->setStatusCode(202);
    }

    /** @param  ContainerStatus[]  $from */
    private function requireStatus(Container $container, array $from): void
    {
        if (! in_array($container->status, $from, true)) {
            $this->conflict('invalid_transition', "This can't be done while the container is ".str_replace('_', ' ', $container->status->value).'.');
        }
    }

    private function refuseWhileMoving(): never
    {
        $this->conflict('move_in_progress', ContainerMove::IN_PROGRESS);
    }

    private function conflict(string $error, string $message): never
    {
        abort(response()->json(['error' => $error, 'message' => $message], 409));
    }

    private function resource(Container $container): ContainerResource
    {
        return new ContainerResource($container->refresh()->load(ContainerResource::pageRelations()));
    }
}
