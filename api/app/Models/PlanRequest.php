<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request for a custom plan, from the pricing page's form. */
#[Fillable(['name', 'email', 'phone', 'company', 'website', 'monthly_requests', 'domains', 'message', 'status', 'admin_note', 'user_id', 'workspace_id', 'plan_id', 'ip', 'handled_at'])]
class PlanRequest extends Model
{
    public const STATUSES = ['new', 'contacted', 'won', 'closed'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime', 'monthly_requests' => 'integer', 'domains' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
