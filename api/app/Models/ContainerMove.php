<?php

namespace App\Models;

use App\Enums\ContainerMoveStatus;
use Database\Factories\ContainerMoveFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change of a container's region. See ContainerMover for the steps. */
#[Fillable(['container_id', 'from_region_id', 'to_region_id', 'status', 'error', 'requested_by', 'closed_at'])]
class ContainerMove extends Model
{
    /** @use HasFactory<ContainerMoveFactory> */
    use HasFactory;

    /** A move the job left in a working status this long counts as failed. */
    public const STUCK_AFTER_MINUTES = 15;

    /** What a refused resume or move says. */
    public const IN_PROGRESS = 'This container is changing region. Wait until that finishes.';

    public const STUCK_REASON = 'The move took too long and was stopped. Nothing was changed. Try again.';

    protected function casts(): array
    {
        return ['status' => ContainerMoveStatus::class, 'closed_at' => 'datetime'];
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'from_region_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'to_region_id');
    }

    /** Being worked on: queued, checking or switching, and not stuck. */
    public function isInFlight(): bool
    {
        return $this->status->isWorking() && ! $this->isStuck();
    }

    public function isStuck(): bool
    {
        return $this->status->isWorking() && $this->updated_at->lte(now()->subMinutes(self::STUCK_AFTER_MINUTES));
    }

    /** The status to show: a stuck move reads as failed before anything has marked it so. */
    public function currentStatus(): ContainerMoveStatus
    {
        return $this->isStuck() ? ContainerMoveStatus::Failed : $this->status;
    }

    public function currentError(): ?string
    {
        return $this->isStuck() ? self::STUCK_REASON : $this->error;
    }
}
