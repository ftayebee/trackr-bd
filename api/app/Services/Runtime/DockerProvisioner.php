<?php

namespace App\Services\Runtime;

use App\Enums\ContainerStatus;
use App\Jobs\WarmPreviewCertificateJob;
use App\Models\Container;
use App\Models\Region;
use App\Services\Gateway\GatewayRoutes;
use App\Services\Runtime\Docker\DockerCli;
use App\Services\Runtime\Docker\DockerUnavailable;
use App\Services\Runtime\Docker\PortAllocator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Runs one gtm-cloud-image container per customer container on this machine's
 * Docker. Local stand-in for the Nomad provisioner (docs/05 §3.4).
 *
 * Beside each tagging server runs a GTM preview server (`trackr-<id>-preview`, the same
 * config with RUN_AS_PREVIEW_SERVER=true), reached at https://<id>-preview.<region ingress>
 * through the gateway. A preview server that will not start never fails the container:
 * the reason is kept in runtime.preview_error and the tagging server keeps running.
 *
 * Every status change goes through transition(): a guarded UPDATE that refuses
 * when the container was paused, disabled or deleted meanwhile, so a deploy that
 * finishes late can never overwrite an operator's decision.
 */
class DockerProvisioner implements ContainerProvisioner
{
    private const DOCKER_RUN_TIMEOUT = 240; // seconds; covers a first-time image pull

    public function __construct(
        private readonly DockerCli $docker,
        private readonly GatewayRoutes $routes,
        private readonly PortAllocator $ports,
    ) {}

    public static function containerName(string $publicId): string
    {
        return "trackr-{$publicId}";
    }

    public static function previewName(string $publicId): string
    {
        return "trackr-{$publicId}-preview";
    }

    /** The short-lived runtime that tries a container's config in another region (checkDestination). */
    public static function checkName(string $publicId): string
    {
        return "trackr-{$publicId}-check";
    }

    public function provision(Container $container): void
    {
        $container->loadMissing(['region', 'plan']);
        $name = self::containerName($container->public_id);
        $image = config('platform.docker.image');

        if (! $this->transition($container, ContainerStatus::Provisioning, null, null)) {
            return; // paused, disabled or deleted before we started
        }

        try {
            $this->sweepStaleEnvFiles();
            $this->docker->ensureNetwork(config('platform.docker.network'));
            $this->docker->removeIfExists($name);
            $port = $this->startOnFreePort($container, $name, $image);
            $failure = $this->waitUntilHealthy($name, self::address($container->public_id, $port));
        } catch (DockerUnavailable $e) {
            Log::warning('Docker unavailable during provisioning', ['container' => $container->public_id, 'error' => $e->getMessage()]);
            $this->transition($container, ContainerStatus::Error, 'Docker is not reachable on this machine.', null);

            return;
        }

        if ($failure !== null) {
            $reason = $this->explainFailure($name, $failure, (string) $container->gtm_config);
            $this->safely(fn () => $this->docker->removeIfExists($name));
            // The previous deploy's preview server would otherwise keep running beside a dead tagging server.
            $this->safely(fn () => $this->docker->removeIfExists(self::previewName($container->public_id)));
            Log::info('sGTM container failed to start', ['container' => $container->public_id, 'reason' => $reason]);
            $this->transition($container, ContainerStatus::Error, $reason, null);

            return;
        }

        // Running (and routed) as soon as the tagging server is healthy: a slow or hanging preview server must not
        // hold the container in provisioning, or push the job past its timeout into error.
        $runtime = ['port' => $port, 'image' => $image];
        if (! $this->transition($container, ContainerStatus::Running, null, $runtime, provisionedNow: true)) {
            // Paused, disabled or deleted while we were starting it: do not leave it running.
            $this->safely(fn () => $this->docker->removeIfExists($name));
            $this->safely(fn () => $this->docker->removeIfExists(self::previewName($container->public_id)));

            return;
        }

        $this->mergePreviewRuntime($container, $runtime + $this->startPreview($container, $port, $image));
    }

    /**
     * Save the preview server's port or error with the runtime, only while the container is still running on the
     * same tagging port, and republish its routes. A container paused meanwhile gets its preview removed instead.
     */
    private function mergePreviewRuntime(Container $container, array $runtime): void
    {
        $updated = Container::query()->whereKey($container->id)
            ->where('status', ContainerStatus::Running->value)
            ->update(['runtime' => json_encode($runtime), 'updated_at' => now()]);
        $current = Container::query()->whereKey($container->id)->first(['id', 'status', 'runtime']);

        if (! $updated && ($current?->status !== ContainerStatus::Running || ($current->runtime['port'] ?? null) !== $runtime['port'])) {
            $this->safely(fn () => $this->docker->removeIfExists(self::previewName($container->public_id)));
        }

        $this->routes->publishContainer($container);

        // The route is published, so the gateway may order the preview host's certificate now:
        // the first GTM Preview must not be the request that waits for it.
        if ($current?->status === ContainerStatus::Running && $fresh = $container->fresh(['region'])) {
            $this->safely(fn () => WarmPreviewCertificateJob::dispatchIfNeeded($fresh));
        }
    }

    /**
     * Start (or restart) only the preview server of a running container, e.g. for
     * containers created before preview servers existed. Never touches the status.
     */
    public function ensurePreview(Container $container): void
    {
        $container->loadMissing(['region', 'plan']);
        $runtime = $container->runtime ?? [];
        $port = (int) ($runtime['port'] ?? $container->host_port ?? 0);
        if ($port === 0) {
            return;
        }
        unset($runtime['preview_port'], $runtime['preview_error']);
        $this->mergePreviewRuntime($container, $runtime + $this->startPreview($container, $port, $runtime['image'] ?? config('platform.docker.image')));
    }

    public function deprovision(string $publicId): void
    {
        $this->docker->removeIfExists(self::containerName($publicId));
        $this->docker->removeIfExists(self::previewName($publicId));
    }

    /**
     * Boots a temporary tagging server beside the container: its own name and role, a port Docker picks (only
     * where the API needs one), no route. The container's status, runtime and host_port are never touched.
     */
    public function checkDestination(Container $container, Region $destination): ?string
    {
        $container->loadMissing('plan');
        $trial = (clone $container)->setRelation('region', $destination);
        $name = self::checkName($container->public_id);
        try {
            $this->sweepStaleEnvFiles();
            $this->docker->ensureNetwork(config('platform.docker.network'));
            $this->docker->removeIfExists($name);
            $this->start($trial, $name, config('platform.docker.image'), null, role: 'check');
            $failure = $this->waitUntilHealthy($name, self::reach($name, (int) $this->docker->publishedPort($name)));

            return $failure === null ? null : $this->explainFailure($name, $failure, (string) $container->gtm_config);
        } catch (DockerUnavailable $e) {
            Log::warning('Docker unavailable during a region check', ['container' => $container->public_id, 'error' => $e->getMessage()]);

            return 'Docker is not reachable on this machine.';
        } catch (RuntimeException $e) {
            $reason = Str::limit(self::scrub($e->getMessage(), (string) $container->gtm_config), 300);
            Log::warning('A region check did not start', ['container' => $container->public_id, 'reason' => $reason]);

            return $reason ?: 'The tagging server did not start.';
        } finally {
            $this->safely(fn () => $this->removeCheck($container->public_id));
        }
    }

    /** Remove a container's temporary check runtime, if there is one. */
    public function removeCheck(string $publicId): void
    {
        $this->docker->removeIfExists(self::checkName($publicId));
    }

    public function isSimulated(): bool
    {
        return false;
    }

    /** host:port at which the API and the gateway reach this container's tagging server. */
    public static function address(string $publicId, int $port): string
    {
        return self::reach(self::containerName($publicId), $port);
    }

    /** host:port of the container's preview server ($port is its published preview port). */
    public static function previewAddress(string $publicId, int $port): string
    {
        return self::reach(self::previewName($publicId), $port);
    }

    /** The host port the preview server is published on: the tagging port plus a fixed offset. */
    public static function previewPort(int $taggingPort): int
    {
        return $taggingPort + (int) config('platform.docker.preview_port_offset', 10000);
    }

    /** True when the container answers /healthz. Used by the reconciler. */
    public function isHealthy(string $publicId, int $port): bool
    {
        return $this->answersHealth(self::address($publicId, $port));
    }

    private static function reach(string $name, int $port): string
    {
        return config('platform.docker.reach') === 'network'
            ? $name.':8080'
            : config('platform.docker.bind_host').':'.$port;
    }

    private function answersHealth(string $address): bool
    {
        try {
            return Http::timeout(2)->get('http://'.$address.'/healthz')->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    /**
     * Start the preview server. Returns ['preview_port' => n] once it is healthy, or
     * ['preview_error' => reason] (scrubbed); a failure is logged and never thrown.
     */
    private function startPreview(Container $container, int $taggingPort, string $image): array
    {
        $name = self::previewName($container->public_id);
        $port = self::previewPort($taggingPort);
        try {
            $this->docker->removeIfExists($name);
            $this->start($container, $name, $image, $port, role: 'preview');
            $failure = $this->waitUntilHealthy($name, self::previewAddress($container->public_id, $port));
        } catch (Throwable $e) {
            $failure = $e->getMessage();
        }
        if ($failure === null) {
            return ['preview_port' => $port];
        }

        $reason = Str::limit(self::scrub($failure, (string) $container->gtm_config), 300);
        $this->safely(fn () => $this->docker->removeIfExists($name));
        Log::warning('GTM preview server failed to start', ['container' => $container->public_id, 'reason' => $reason]);

        return ['preview_error' => $reason ?: 'The preview server did not start.'];
    }

    /**
     * Remove the GTM config from text that may reach users or logs: the raw base64
     * string and every decoded parameter value (auth, env / gtm_auth, gtm_preview).
     */
    public static function scrub(string $text, string $config): string
    {
        $secrets = [];
        if ($config !== '') {
            $secrets[] = $config;
            $decoded = base64_decode(strtr($config, '-_', '+/'), true); // configs may be URL-safe base64
            parse_str((string) $decoded, $params);
            foreach ($params as $key => $value) {
                if ($key !== 'id' && is_string($value) && strlen($value) >= 3) {
                    $secrets[] = $value;
                }
            }
        }
        foreach ($secrets as $secret) {
            $text = str_replace($secret, '[redacted]', $text);
        }

        return preg_replace('/\b(gtm_auth|gtm_preview|auth|env)=[^&\s"]+/i', '$1=[redacted]', $text);
    }

    /**
     * Guarded status change. Returns false (and changes nothing) when the container
     * is deleted, paused or disabled. Publishes the resulting state either way.
     */
    private function transition(Container $container, ContainerStatus $status, ?string $reason, ?array $runtime, bool $provisionedNow = false): bool
    {
        $values = [
            'status' => $status->value,
            'status_reason' => $reason,
            'runtime' => $runtime === null ? null : json_encode($runtime),
            'updated_at' => now(),
        ];
        if ($provisionedNow) {
            $values['provisioned_at'] = now();
        }

        Container::query()->whereKey($container->id)
            ->whereNotIn('status', [ContainerStatus::Paused->value, ContainerStatus::Disabled->value])
            ->update($values);
        // MySQL counts an update that writes identical values as 0 rows, so read back instead.
        // Soft-deleted rows are excluded by the model's scope, so a deleted container reads null.
        $changed = Container::query()->whereKey($container->id)->value('status') === $status;

        $this->routes->publishContainer($container);

        return $changed;
    }

    /** Start the container on its fixed port; if something else holds that port, move to the next one. */
    private function startOnFreePort(Container $container, string $name, string $image): int
    {
        $port = $this->ports->for($container);
        for ($attempt = 1; ; $attempt++) {
            try {
                $this->start($container, $name, $image, $port);

                return $port;
            } catch (DockerUnavailable $e) {
                throw $e;
            } catch (RuntimeException $e) {
                $portTaken = Str::contains($e->getMessage(), ['port is already allocated', 'address already in use', 'Only one usage of each socket address', 'access a socket in a way forbidden'], ignoreCase: true);
                if (! $portTaken || $attempt >= 3) {
                    throw $e;
                }
                $this->safely(fn () => $this->docker->removeIfExists($name));
                $port = $this->ports->for($container, after: $port);
            }
        }
    }

    /** @param  'tagging'|'preview'|'check'  $role */
    private function start(Container $container, string $name, string $image, ?int $port, string $role = 'tagging'): void
    {
        // Without a fixed port Docker picks one, and none is needed where containers are reached by name.
        $publish = $port === null && config('platform.docker.reach') === 'network'
            ? []
            : ['-p', config('platform.docker.bind_host').":{$port}:8080"];
        $limits = array_merge(
            config('platform.docker.limits.'.($container->plan?->code ?? 'free')) ?? config('platform.docker.limits.free'),
            config('platform.docker.resource_overrides', []),
        );

        $dir = config('platform.docker.env_dir');
        File::ensureDirectoryExists($dir, 0700);
        $envFile = $dir.DIRECTORY_SEPARATOR.Str::random(24).'.env';
        try {
            file_put_contents($envFile, 'CONTAINER_CONFIG='.$container->gtm_config."\n");
            @chmod($envFile, 0600);

            $this->docker->run([
                'run', '-d',
                '--name', $name,
                '--network', config('platform.docker.network'),
                '--env-file', $envFile,
                '-e', 'PORT=8080',
                ...($role === 'preview' ? ['-e', 'RUN_AS_PREVIEW_SERVER=true'] : ['-e', 'PREVIEW_SERVER_URL='.$this->previewUrl($container)]),
                '--memory', $limits['memory'],
                '--cpus', $limits['cpus'],
                '--restart', $role === 'check' ? 'no' : 'unless-stopped',
                '--label', "trackr.container={$container->public_id}",
                '--label', "trackr.role={$role}",
                ...$publish,
                $image,
            ], timeout: self::DOCKER_RUN_TIMEOUT);
        } catch (RuntimeException $e) {
            // Docker errors can quote env-file content; never let the config through.
            throw new RuntimeException(self::scrub($e->getMessage(), (string) $container->gtm_config), 0, $e);
        } finally {
            @unlink($envFile);
        }
    }

    /** Env files left behind by a worker that was killed mid-run. */
    private function sweepStaleEnvFiles(): void
    {
        foreach (File::glob(config('platform.docker.env_dir').DIRECTORY_SEPARATOR.'*.env') as $file) {
            if (@filemtime($file) < time() - 900) {
                @unlink($file);
            }
        }
    }

    /** The preview server's public URL, served by the gateway (see Container::previewHost). */
    private function previewUrl(Container $container): string
    {
        return 'https://'.$container->previewHost();
    }

    /** Null when healthy, otherwise a short technical reason. */
    private function waitUntilHealthy(string $name, string $address): ?string
    {
        $timeout = (int) config('platform.docker.ready_timeout');
        $deadline = now()->addSeconds($timeout);

        while (now()->lt($deadline)) {
            if ($this->answersHealth($address)) {
                return null;
            }
            $state = $this->docker->state($name);
            if ($state === null) {
                return 'The container disappeared while starting.';
            }
            if ($state['oom']) {
                return 'oom';
            }
            if ($state['restarts'] > 0 || $state['status'] === 'exited') {
                return 'crashed';
            }
            Sleep::for(1)->second();
        }

        return "The tagging server did not become healthy within {$timeout} seconds.";
    }

    private function explainFailure(string $name, string $failure, string $config): string
    {
        $logs = $this->safely(fn () => $this->docker->logs($name), '');

        if (preg_match('/Fetching container from .*? failed: Received HTTP status code (\d+)/', $logs, $m)) {
            return $m[1] === '404'
                ? "Google could not find this container config (HTTP 404). Copy it again from the server container's settings in GTM."
                : "Google returned HTTP {$m[1]} when the tagging server loaded this container config. Try again in a few minutes.";
        }
        if ($failure === 'oom') {
            return 'The tagging server ran out of memory at this plan\'s limit.';
        }
        if (str_contains($logs, 'Invalid preview server URL')) {
            return 'The tagging server rejected its preview server URL.';
        }

        $base = $failure === 'crashed' ? 'The tagging server exited while starting.' : $failure;
        $last = collect(preg_split('/\R/', $logs))->map(fn ($l) => trim($l))->filter()->last();

        return $last ? $base.' Last log line: '.Str::limit(self::scrub($last, $config), 200) : $base;
    }

    private function safely(callable $fn, mixed $default = null): mixed
    {
        try {
            return $fn();
        } catch (Throwable) {
            return $default;
        }
    }
}
