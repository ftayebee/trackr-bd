<?php

namespace App\Models;

use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'sort', 'name', 'location', 'ingress_host', 'ipv4', 'ipv6', 'provider', 'active'])]
class Region extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** Where a container opens when no region is chosen: the default-region setting, or the first active region if that one is retired. */
    public static function forNewContainers(): self
    {
        return self::where('active', true)->where('code', Settings::get('defaults.region'))->first()
            ?? self::where('active', true)->orderBy('sort')->orderBy('id')->firstOrFail();
    }
}
