<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['channel_id', 'event', 'payload', 'status', 'response_code', 'error', 'attempts'])]
class NotificationDelivery extends Model
{
    protected function casts(): array
    {
        return ['payload' => 'array', 'response_code' => 'integer', 'attempts' => 'integer'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(NotificationChannel::class, 'channel_id');
    }
}
