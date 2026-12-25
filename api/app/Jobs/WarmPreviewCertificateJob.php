<?php

namespace App\Jobs;

use App\Enums\ContainerStatus;
use App\Models\Container;
use App\Services\Gateway\GatewayCerts;
use App\Services\Gateway\TlsProbe;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Gets the certificate of a container's preview host before anyone opens GTM Preview.
 *
 * The tagging server proxies /gtm/debug to the preview host over HTTPS and gives up after
 * about 10 seconds. Without this, that first request is what makes the gateway order the
 * certificate, which can take longer, so the first Preview on a new container returned
 * HTTP 500 while /healthy was fine.
 */
class WarmPreviewCertificateJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** The gateway renews on a handshake, and a preview host can go months without one, so ask well before expiry. */
    private const RENEW_DAYS = 30;

    /** After the CA refused a preview host, leave it alone this long: failed orders count against the CA's limits. */
    private const FAILURE_PAUSE_MINUTES = 60;

    public int $tries = 6;

    /** @var int[] seconds between attempts */
    public array $backoff = [5, 10, 20, 30, 60];

    public int $uniqueFor = 600;

    public function __construct(public string $containerId)
    {
        $this->onQueue('dns');
    }

    public function uniqueId(): string
    {
        return $this->containerId;
    }

    /** Queue the warm-up if the gateway serves real certificates and this host's is missing or near expiry. */
    public static function dispatchIfNeeded(Container $container): bool
    {
        if (config('platform.cert_issuer') !== 'acme' || empty($container->runtime['preview_port'])) {
            return false;
        }
        try {
            $result = app(GatewayCerts::class)->get($container->previewHost());
        } catch (Throwable $e) {
            Log::warning('Cannot read certificate status for a preview host.', ['container' => $container->public_id, 'error' => $e->getMessage()]);

            return false;
        }
        $current = WarmUpCertificateJob::servedCertificate($result);
        if ($current && Carbon::parse($current['not_after'])->gt(now()->addDays(self::RENEW_DAYS))) {
            return false;
        }
        if (! $current && self::failedSince($result, now()->subMinutes(self::FAILURE_PAUSE_MINUTES))) {
            return false;
        }
        self::dispatch($container->id);

        return true;
    }

    public function handle(GatewayCerts $certs, TlsProbe $probe): void
    {
        $container = Container::with('region')->find($this->containerId);
        if (! $container || $container->status !== ContainerStatus::Running || empty($container->runtime['preview_port'])) {
            return;
        }

        $host = $container->previewHost();
        $startedAt = now()->startOfSecond(); // the gateway records whole seconds
        if ($probe->handshake($host)) {
            return;
        }

        $result = $certs->get($host);
        if (self::failedSince($result, $startedAt)) {
            Log::warning('No certificate for a GTM preview host; Preview will fail until one is issued.', [
                'container' => $container->public_id,
                'host' => $host,
                'error' => WarmUpCertificateJob::scrub((string) ($result['last_attempt']['error'] ?? 'unknown error')),
            ]);

            return; // containers:ensure-preview asks again later
        }

        throw new RuntimeException("No certificate for {$host} yet."); // still being issued: retried with backoff
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('Preview certificate warm-up did not finish; containers:ensure-preview will retry it.', [
            'container' => $this->containerId, 'error' => $e?->getMessage(),
        ]);
    }

    private static function failedSince(?array $result, Carbon|\DateTimeInterface $since): bool
    {
        $attempt = $result['last_attempt'] ?? [];

        return ($attempt['ok'] ?? true) === false && ! empty($attempt['at'])
            && Carbon::parse($attempt['at'])->gte($since);
    }
}
