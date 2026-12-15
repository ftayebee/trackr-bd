<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Resources\WorkspaceResource;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $workspaces = $user->workspaces()->withCount('containers')->orderBy('name')->get();

        return response()->json([
            'user' => new UserResource($user),
            'workspaces' => WorkspaceResource::collection($workspaces),
        ]);
    }

    /** "Stay on Free": drop the reminder to pay for the plan picked before sign-up. */
    public function forgetIntendedPlan(Request $request)
    {
        $request->user()->forceFill(['intended_plan' => null])->save();

        return response()->noContent();
    }
}
