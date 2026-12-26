<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegionResource;
use App\Models\Region;

/** Every region, retired ones too: existing containers may still be in them. Customers see the active ones only. */
class RegionAdminController extends Controller
{
    public function __invoke()
    {
        return RegionResource::collection(Region::orderBy('sort')->orderBy('name')->get());
    }
}
