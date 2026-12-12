<?php

namespace App\Models;

use App\Casts\PreciseDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_id', 'event_type', 'occurred_at', 'processed_at'])]
class WebhookEvent extends Model
{
    protected function casts(): array
    {
        return ['occurred_at' => PreciseDateTime::class, 'processed_at' => 'datetime'];
    }
}
