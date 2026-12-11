<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['domain_id', 'resolver', 'rrtype', 'answer', 'ok', 'error', 'checked_at'])]
class DomainCheck extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['answer' => 'array', 'ok' => 'boolean', 'checked_at' => 'datetime'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
