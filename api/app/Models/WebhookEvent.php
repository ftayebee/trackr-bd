<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['event_id', 'event_type', 'occurred_at', 'processed_at'])]
class WebhookEvent extends Model
{
    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'processed_at' => 'datetime'];
    }
}
