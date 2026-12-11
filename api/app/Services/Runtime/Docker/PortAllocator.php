<?php

namespace App\Services\Runtime\Docker;

use App\Models\Container;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/**
 * Gives each container a stable host port from platform.docker.port_range.
 * Ports are never reused, even after deletion (soft-deleted rows keep theirs).
 */
class PortAllocator
{
    /** The container's port, allocating one above $after if it has none. */
    public function for(Container $container, int $after = 0): int
    {
        if ($container->host_port && $container->host_port > $after) {
            return $container->host_port;
        }

        [$min, $max] = config('platform.docker.port_range');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $taken = Container::withTrashed()->whereBetween('host_port', [$min, $max])->pluck('host_port')->flip();
            $port = max($min, $after + 1);
            while (isset($taken[$port]) && $port <= $max) {
                $port++;
            }
            if ($port > $max) {
                throw new RuntimeException("No free host port left in {$min}-{$max}.");
            }
            try {
                Container::withTrashed()->whereKey($container->id)->update(['host_port' => $port]);
                $container->setAttribute('host_port', $port)->syncOriginalAttribute('host_port');

                return $port;
            } catch (UniqueConstraintViolationException) {
                // Another worker took it at the same moment; look again.
            }
        }

        throw new RuntimeException('Could not allocate a host port.');
    }
}
