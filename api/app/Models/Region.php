<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'sort', 'name', 'location', 'ingress_host', 'ipv4', 'ipv6', 'provider', 'active'])]
class Region extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
