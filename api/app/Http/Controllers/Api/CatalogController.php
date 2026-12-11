<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Http\Resources\RegionResource;
use App\Models\Plan;
use App\Models\Region;

class CatalogController extends Controller
{
    public function regions()
    {
        return RegionResource::collection(Region::where('active', true)->orderBy('name')->get());
    }

    public function plans()
    {
        return PlanResource::collection(Plan::where('public', true)->orderBy('sort')->get());
    }
}
