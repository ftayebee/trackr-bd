<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Services\Usage\RequestLogSource;
use Carbon\CarbonImmutable;

/** The container's recent requests, as far back as its plan's log retention allows. */
class RequestLogController extends Controller
{
    public function index(Container $container, RequestLogSource $source)
    {
        $this->authorize('view', $container);
        $days = (int) ($container->plan?->log_retention_days ?? 0);
        if ($days <= 0) {
            return response()->json(['retention_days' => 0, 'entries' => []]);
        }

        $cutoff = now()->subDays($days)->getTimestampMs();
        $entries = collect($source->latest($container->public_id))
            ->filter(fn (array $e) => (int) ($e['t'] ?? 0) >= $cutoff)
            ->map(fn (array $e) => [
                'at' => CarbonImmutable::createFromTimestampMs((int) $e['t'], 'UTC')->toIso8601ZuluString('millisecond'),
                'method' => (string) ($e['m'] ?? ''),
                'path' => (string) ($e['p'] ?? ''),
                'host' => (string) ($e['h'] ?? ''),
                'status' => (int) ($e['s'] ?? 0),
                'duration_ms' => (float) ($e['d'] ?? 0),
                'bytes' => (int) ($e['b'] ?? 0),
                'event' => ($e['e'] ?? '') !== '' ? (string) $e['e'] : null,
            ])
            ->values();

        return response()->json(['retention_days' => $days, 'entries' => $entries]);
    }
}
