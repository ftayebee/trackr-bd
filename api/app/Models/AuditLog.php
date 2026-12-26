<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['workspace_id', 'actor_id', 'action', 'subject_type', 'subject_id', 'properties', 'ip_hash', 'created_at'])]
class AuditLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** $actorId names who asked for it when a queued job records the action. */
    public static function record(string $action, ?Model $subject = null, ?Workspace $workspace = null, array $properties = [], ?int $actorId = null): self
    {
        $request = request();

        return self::create([
            'workspace_id' => $workspace?->id,
            'actor_id' => $actorId ?? $request?->user()?->id ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'properties' => $properties ?: null,
            'ip_hash' => $request?->ip() ? hash_hmac('sha256', $request->ip(), config('app.key')) : null,
            'created_at' => now(),
        ]);
    }
}
