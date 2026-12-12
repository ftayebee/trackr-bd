<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One price of a plan for one interval. Changing a price makes a new row; old rows stay for existing subscribers. */
#[Fillable(['plan_id', 'interval', 'amount_cents', 'paddle_price_id', 'active'])]
class PlanPrice extends Model
{
    public const INTERVALS = ['month', 'year'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'active' => 'boolean'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** The monthly-equivalent amount, for comparing plans and summing MRR. */
    public function monthlyCents(): int
    {
        return $this->interval === 'year' ? (int) round($this->amount_cents / 12) : $this->amount_cents;
    }
}
