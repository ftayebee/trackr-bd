<?php

namespace App\Jobs;

use App\Models\ContainerMove;
use App\Services\ContainerMover;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Checks a paused container's new region, then switches its addresses to it. */
class MoveContainerRegionJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Never retried on its own: the customer starts the move again. */
    public int $tries = 1;

    /** docker run (up to 240 s with an image pull) + ready_timeout (120 s) + margin, like ProvisionContainerJob. */
    public int $timeout = 420;

    /** Seconds. Shorter than ContainerMove::STUCK_AFTER_MINUTES, so a killed job's lock is gone when a retry is allowed. */
    public int $uniqueFor = 840;

    public int $moveId;

    public string $containerId;

    public function __construct(ContainerMove $move)
    {
        $this->moveId = $move->id;
        $this->containerId = $move->container_id;
        $this->onQueue('provision');
    }

    public function uniqueId(): string
    {
        return $this->containerId;
    }

    public function handle(ContainerMover $mover): void
    {
        $move = ContainerMove::find($this->moveId);
        if ($move) {
            $mover->run($move);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('A region move did not finish', ['move' => $this->moveId, 'exception' => $e ? $e::class : null]);
        $move = ContainerMove::find($this->moveId);
        if ($move) {
            app(ContainerMover::class)->fail($move, 'Something went wrong during the move. Nothing was changed. Try again.');
        }
    }
}
