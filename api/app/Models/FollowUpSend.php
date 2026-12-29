<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One follow-up email or SMS that went out (or, in test mode, went to the test address). */
class FollowUpSend extends Model
{
    public $timestamps = false;

    protected $table = 'followup_sends';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['test' => 'boolean', 'sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
