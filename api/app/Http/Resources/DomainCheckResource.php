<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DomainCheck */
class DomainCheckResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'resolver' => $this->resolver,
            'rrtype' => $this->rrtype,
            'answer' => $this->answer,
            'ok' => $this->ok,
            'error' => $this->error,
            'checked_at' => $this->checked_at,
        ];
    }
}
