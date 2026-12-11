<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'request_limit', 'domain_limit', 'log_retention_days', 'replicas', 'price_monthly_cents', 'price_annual_cents', 'features', 'sort', 'public'])]
class Plan extends Model
{
    protected function casts(): array
    {
        return ['features' => 'array', 'public' => 'boolean'];
    }

    public static function default(): self
    {
        return self::where('code', 'free')->firstOrFail();
    }
}
