<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\PlanResource;
use Illuminate\Http\Request;

class AdminPlanResource extends PlanResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'sort' => $this->sort,
            'public' => (bool) $this->public,
            'retired' => $this->retired_at !== null,
            'retired_at' => $this->retired_at,
            'paddle_product_id' => $this->paddle_product_id,
            'paddle_sync_error' => $this->paddle_sync_error,
            'containers_count' => $this->whenCounted('containers'),
        ];
    }
}
