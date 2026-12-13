<?php

namespace App\Services\Runtime;

use App\Enums\ContainerStatus;
use App\Models\Container;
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
 * No preview server here: the tagging server only accepts an https:// preview URL,
 * and there is no TLS before Phase 3 (see the Phase 2 design's spike results).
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
            $failure = $this->waitUntilHealthy($container->public_id, $port);
        } catch (DockerUnavailable $e) {
            Log::warning('Docker unavailable during provisioning', ['container' => $container->public_id, 'error' => $e->getMessage()]);
            $this->transition($container, ContainerStatus::Error, 'Docker is not reachable on this machine.', null);

            return;
        }

        if ($failure !== null) {
            $reason = $this->explainFailure($name, $failure, (string) $container->gtm_config);
            $this->safely(fn () => $this->docker->removeIfExists($name));
            Log::info('sGTM container failed to start', ['container' => $container->public_id, 'reason' => $reason]);
            $this->transition($container, ContainerStatus::Error, $reason, null);

            return;
        }

        $runtime = ['port' => $port, 'image' => $image];
        if (! $this->transition($container, ContainerStatus::Running, null, $runtime, provisionedNow: true)) {
            // Paused, disabled or deleted while we were starting it: do not leave it running.
            $this->safely(fn () => $this->docker->removeIfExists($name));
        }
    }

    public function deprovision(string $publicId): void
    {
        $this->docker->removeIfExists(self::containerName($publicId));
    }

    public function isSimulated(): bool
    {
        return false;
    }

    /** host:port at which the API and the gateway reach this container's tagging server. */
    public static function address(string $publicId, int $port): string
    {
        return config('platform.docker.reach') === 'network'
            ? self::containerName($publicId).':8080'
            : config('platform.docker.bind_host').':'.$port;
    }

    /** True when the container answers /healthz. Used by the reconciler. */
    public function isHealthy(string $publicId, int $port): bool
    {
        try {
            return Http::timeout(2)->get('http://'.self::address($publicId, $port).'/healthz')->successful();
        } catch (ConnectionException) {
            return false;
        }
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

    private function start(Container $container, string $name, string $image, int $port): void
    {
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
                '-e', 'PREVIEW_SERVER_URL='.$this->previewUrl($container),
                '--memory', $limits['memory'],
                '--cpus', $limits['cpus'],
                '--restart', 'unless-stopped',
                '--label', "trackr.container={$container->public_id}",
                '--label', 'trackr.role=tagging',
                '-p', config('platform.docker.bind_host').":{$port}:8080",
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

    /** The host-routed preview URL the gateway will serve once TLS exists (Phase 3). */
    private function previewUrl(Container $container): string
    {
        return "https://{$container->public_id}-preview.{$container->region->ingress_host}";
    }

    /** Null when healthy, otherwise a short technical reason. */
    private function waitUntilHealthy(string $publicId, int $port): ?string
    {
        $name = self::containerName($publicId);
        $timeout = (int) config('platform.docker.ready_timeout');
        $deadline = now()->addSeconds($timeout);

        while (now()->lt($deadline)) {
            if ($this->isHealthy($publicId, $port)) {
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
